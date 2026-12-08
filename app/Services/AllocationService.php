<?php

namespace App\Services;

use App\Models\AllocationRun;
use App\Models\Pair;
use App\Models\PairCostEntry;
use App\Models\Purchase;
use App\Support\Admin;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Splits a lot's landed cost over its pairs, to the paisa, as ledger entries.
 *
 *  equal     every accepted pair gets the same share (remainder paisa go to the earliest pairs)
 *  weighted  shares are proportional to each pair's estimated resale value
 *  manual    the administrator types each amount; they must add up to the landed cost exactly
 *
 * Accepted pairs = every pair except "rejected" ones. Unsellable pairs keep their own share, which then shows up as a
 * write-off. They are only left out (and their share spread over the other pairs) when the administrator explicitly asks,
 * and the run records exactly how much was moved.
 */
class AllocationService
{
    public function __construct(protected CostService $costs) {}

    /** After the first reservation or sale in a lot its costs are frozen. */
    public function isLocked(Purchase $purchase): bool
    {
        return $purchase->pairs()->where(fn ($q) => $q->whereNotNull('cost_locked_at')->orWhereIn('status', ['reserved', 'sold']))->exists();
    }

    /** @return Collection<int,Pair> */
    public function eligible(Purchase $purchase, bool $excludeUnsellable = false): Collection
    {
        return Pair::where('purchase_id', $purchase->id)->where('status', '!=', 'rejected')
            ->when($excludeUnsellable, fn ($q) => $q->where('status', '!=', 'unsellable'))->orderBy('id')->get();
    }

    /** Pairs that were counted into the bales but have no pair record yet (they cannot share the cost). */
    public function unregistered(Purchase $purchase): int
    {
        $counted = (int) $purchase->bales()->whereNotNull('pairs_received')->sum('pairs_received');

        return max(0, $counted - $purchase->pairs()->count());
    }

    /**
     * Work out the split without saving anything.
     *
     * @param  array{exclude_unsellable?:bool,amounts?:array,confirm_partial?:bool}  $opts
     * @return array{method:string,landed:string,rows:array<int,array{pair:Pair,amount:string}>,total:string,moved_writeoff:string,excluded:Collection,exclude_unsellable:bool}
     */
    public function plan(Purchase $purchase, string $method, array $opts = []): array
    {
        if (! in_array($method, ['equal', 'weighted', 'manual'], true)) throw ValidationException::withMessages(['method' => 'Choose equal, weighted or manual allocation.']);
        if (in_array($purchase->status, ['cancelled'], true)) throw ValidationException::withMessages(['method' => 'A cancelled lot cannot be allocated.']);
        $exclude = (bool) ($opts['exclude_unsellable'] ?? false) && $method !== 'manual';
        $landed = Money::round($purchase->landed_cost_pkr);
        $pairs = $this->eligible($purchase, $exclude);
        if ($pairs->isEmpty()) throw ValidationException::withMessages(['method' => 'This lot has no accepted pairs to allocate the cost to. Register the pairs first (Receiving).']);
        if ($this->unregistered($purchase) > 0 && empty($opts['confirm_partial'])) {
            throw ValidationException::withMessages(['partial' => $this->unregistered($purchase).' counted pair(s) have no record yet and would not share the cost. Register them first, or tick "allocate anyway".']);
        }

        $moved = '0.00';
        if ($method === 'manual') {
            $amounts = (array) ($opts['amounts'] ?? []);
            $shares = []; $sum = '0';
            foreach ($pairs as $pair) {
                $raw = isset($amounts[$pair->id]) ? str_replace([',', ' '], '', (string) $amounts[$pair->id]) : '';
                if (! preg_match('/^\d{1,10}(\.\d{1,2})?$/', $raw)) throw ValidationException::withMessages(['amounts' => "Enter an amount for {$pair->sku} (use 0 if it carries no cost)."]);
                $shares[$pair->id] = Money::round($raw);
                $sum = Money::add($sum, $shares[$pair->id]);
            }
            $extra = array_diff(array_map('intval', array_keys($amounts)), $pairs->pluck('id')->all());
            if ($extra) throw ValidationException::withMessages(['amounts' => 'Amounts were given for pairs that are not part of this allocation.']);
            if (Money::cmp($sum, $landed) !== 0) {
                $diff = Money::sub($landed, $sum);
                throw ValidationException::withMessages(['amounts' => sprintf('The amounts add up to %s but the lot cost is %s (%s %s). They must match exactly.', Money::format($sum), Money::format($landed), Money::cmp($diff, 0) > 0 ? 'short by' : 'over by', Money::format(ltrim($diff, '-')))]);
            }
        } else {
            $weights = $this->weights($pairs, $method);
            $shares = Money::allocate($landed, $weights);
            if ($exclude) { // how much the unsellable pairs would have carried had they been included
                $all = $this->eligible($purchase, false);
                $full = Money::allocate($landed, $this->weights($all, $method));
                foreach ($all->where('status', 'unsellable') as $u) $moved = Money::add($moved, $full[$u->id] ?? 0);
            }
        }

        $rows = [];
        $total = '0';
        foreach ($pairs as $pair) { $rows[] = ['pair' => $pair, 'amount' => $shares[$pair->id]]; $total = Money::add($total, $shares[$pair->id]); }

        return ['method' => $method, 'landed' => $landed, 'rows' => $rows, 'total' => Money::round($total), 'moved_writeoff' => $moved, 'excluded' => Pair::where('purchase_id', $purchase->id)->whereNotIn('id', $pairs->pluck('id'))->get(), 'exclude_unsellable' => $exclude];
    }

    /** @return array<int,string> */
    protected function weights(Collection $pairs, string $method): array
    {
        if ($method === 'equal') return $pairs->mapWithKeys(fn ($p) => [$p->id => '1'])->all();
        $missing = $pairs->filter(fn ($p) => $p->estimated_value === null || Money::cmp($p->estimated_value, 0) <= 0);
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages(['method' => 'Weighted allocation needs an estimated resale value on every pair. Missing on '.$missing->count().': '.$missing->take(8)->pluck('sku')->implode(', ').($missing->count() > 8 ? ' …' : '').'.']);
        }

        return $pairs->mapWithKeys(fn ($p) => [$p->id => (string) $p->estimated_value])->all();
    }

    /** Save a run: supersede the previous one (its lines are voided, never deleted) and write the new ledger lines. */
    public function apply(Purchase $purchase, string $method, array $opts, ?int $userId): AllocationRun
    {
        return DB::transaction(function () use ($purchase, $method, $opts, $userId) {
            $purchase = Purchase::whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            if ($this->isLocked($purchase)) throw ValidationException::withMessages(['method' => 'A pair from this lot is reserved or sold, so its costs are frozen. Use a cost correction on the individual pair instead.']);
            $plan = $this->plan($purchase, $method, $opts);
            if (Money::cmp($plan['total'], $plan['landed']) !== 0) throw new \RuntimeException('Allocation does not add up to the landed cost.');

            $touched = [];
            $previous = $purchase->current_allocation_run_id ? AllocationRun::find($purchase->current_allocation_run_id) : null;
            $run = AllocationRun::create([
                'purchase_id' => $purchase->id, 'method' => $method, 'landed_cost' => $plan['landed'], 'total_allocated' => $plan['total'], 'pairs_count' => count($plan['rows']),
                'excluded_unsellable' => $plan['exclude_unsellable'], 'moved_writeoff' => $plan['moved_writeoff'], 'note' => isset($opts['note']) ? mb_substr((string) $opts['note'], 0, 255) : null,
                'created_by' => $userId, 'created_at' => now(),
            ]);
            if ($previous) {
                $old = PairCostEntry::where('allocation_run_id', $previous->id)->whereNull('voided_at')->get();
                foreach ($old as $e) { $e->update(['voided_at' => now(), 'voided_reason' => 'Superseded by allocation run #'.$run->id, 'voided_by' => $userId]); $touched[$e->pair_id] = true; }
                $previous->update(['superseded_at' => now(), 'superseded_by' => $run->id]);
            }
            foreach ($plan['rows'] as $row) {
                PairCostEntry::create(['pair_id' => $row['pair']->id, 'kind' => 'acquisition', 'amount' => $row['amount'], 'reason' => ucfirst($method).' allocation, run #'.$run->id, 'allocation_run_id' => $run->id, 'user_id' => $userId]);
                $touched[$row['pair']->id] = true;
            }
            foreach (array_keys($touched) as $pairId) $this->costs->refreshPair($pairId);
            $purchase->update(['current_allocation_run_id' => $run->id, 'allocation_stale' => false]);
            Admin::log('allocation_run', $purchase, sprintf('%s run #%d (%s): %s over %d pair(s)%s', $purchase->lot_number, $run->id, $method, Money::format($plan['total']), count($plan['rows']), $plan['exclude_unsellable'] ? '; unsellable pairs left out, '.Money::format($plan['moved_writeoff']).' moved onto the others' : ''));

            return $run;
        });
    }

    /** Pairs that have no active acquisition line: they were registered after the last run and carry no acquisition cost yet. */
    public function pairsWithoutAllocation(Purchase $purchase): Collection
    {
        return Pair::where('purchase_id', $purchase->id)->where('status', '!=', 'rejected')
            ->whereDoesntHave('costEntries', fn ($q) => $q->where('kind', 'acquisition')->whereNull('voided_at'))->orderBy('id')->get();
    }
}
