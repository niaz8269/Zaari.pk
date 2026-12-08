<?php

namespace App\Services;

use App\Models\Pair;
use App\Models\PairCostEntry;
use App\Models\Purchase;
use App\Support\Admin;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The cost ledger. Pair Cost Basis = allocated acquisition cost + pair-specific processing costs (cleaning, repair, other).
 * The totals on the pair row are caches of the ledger and are recomputed from it every time; nothing writes them directly.
 */
class CostService
{
    public const PROCESSING = ['cleaning', 'repair', 'other'];

    public const KINDS = ['acquisition', 'cleaning', 'repair', 'other'];

    /** Recompute the cached cost totals of a pair from its non-voided ledger entries. */
    public function refreshPair(Pair|int $pair): Pair
    {
        $pair = $pair instanceof Pair ? $pair : Pair::findOrFail($pair);
        $rows = PairCostEntry::where('pair_id', $pair->id)->whereNull('voided_at')->selectRaw('kind, sum(amount) total')->groupBy('kind')->pluck('total', 'kind');
        $allocated = Money::round($rows['acquisition'] ?? 0);
        $processing = '0';
        foreach (self::PROCESSING as $k) $processing = Money::add($processing, $rows[$k] ?? 0);
        $pair->update(['allocated_cost' => $allocated, 'processing_cost' => Money::round($processing), 'cost_basis' => Money::add($allocated, $processing)]);

        return $pair;
    }

    /**
     * Record a pair-specific cost (cleaning, repair, other) or a manual acquisition amount.
     * On a pair whose cost is already locked by a sale this is a flagged post-sale adjustment and needs a reason.
     */
    public function addCost(Pair $pair, string $kind, mixed $amount, ?string $reason, ?int $userId): PairCostEntry
    {
        if (! in_array($kind, self::KINDS, true)) throw ValidationException::withMessages(['kind' => 'Choose cleaning, repair, other or acquisition.']);
        try { $amount = Money::round($amount); } catch (\InvalidArgumentException) { throw ValidationException::withMessages(['amount' => 'Enter a valid amount.']); }
        if (bccomp($amount, '9999999999.99', 2) > 0 || bccomp($amount, '-9999999999.99', 2) < 0) throw ValidationException::withMessages(['amount' => 'That amount is too large.']);
        $reason = trim((string) $reason);

        return DB::transaction(function () use ($pair, $kind, $amount, $reason, $userId) {
            $pair = Pair::whereKey($pair->id)->lockForUpdate()->firstOrFail();
            $locked = $pair->cost_locked_at !== null;
            if (Money::isZero($amount)) throw ValidationException::withMessages(['amount' => 'The amount cannot be zero.']);
            if ((Money::cmp($amount, 0) < 0 || $locked) && mb_strlen($reason) < 5) {
                throw ValidationException::withMessages(['reason' => $locked ? 'This pair has been sold, so its cost is locked. A correction needs a reason of at least 5 characters.' : 'A negative amount is a correction; give a reason of at least 5 characters.']);
            }
            $entry = PairCostEntry::create(['pair_id' => $pair->id, 'kind' => $kind, 'amount' => $amount, 'reason' => $reason !== '' ? mb_substr($reason, 0, 255) : null, 'post_sale' => $locked, 'user_id' => $userId]);
            $pair = $this->refreshPair($pair);
            if (Money::cmp($pair->cost_basis, 0) < 0 || Money::cmp($pair->allocated_cost, 0) < 0 || Money::cmp($pair->processing_cost, 0) < 0) {
                throw ValidationException::withMessages(['amount' => 'That correction would make the cost of this pair negative.']);
            }
            Admin::log($locked ? 'pair_cost_post_sale' : 'pair_cost', $pair, sprintf('%s %s %s%s', $pair->sku, $kind, Money::format($amount), $reason !== '' ? ' ('.$reason.')' : ''));

            return $entry;
        });
    }

    /**
     * Remove a processing-cost line by voiding it (the line stays visible). Allocation lines are replaced only by re-running the
     * allocation, and nothing can be voided once the pair's cost is locked: a negative correction is added instead.
     */
    public function voidEntry(PairCostEntry $entry, string $reason, ?int $userId): void
    {
        if (mb_strlen(trim($reason)) < 5) throw ValidationException::withMessages(['reason' => 'Give a reason of at least 5 characters.']);

        DB::transaction(function () use ($entry, $reason, $userId) {
            $entry = PairCostEntry::whereKey($entry->id)->lockForUpdate()->firstOrFail();
            $pair = Pair::whereKey($entry->pair_id)->lockForUpdate()->firstOrFail();
            if ($entry->voided_at) throw ValidationException::withMessages(['entry' => 'That line is already voided.']);
            if ($entry->allocation_run_id) throw ValidationException::withMessages(['entry' => 'This line comes from a cost allocation. Re-run the allocation for the lot instead.']);
            if ($pair->cost_locked_at) throw ValidationException::withMessages(['entry' => 'This pair has been sold, so its cost is locked. Add a correcting entry with a reason instead.']);
            $entry->update(['voided_at' => now(), 'voided_reason' => mb_substr(trim($reason), 0, 255), 'voided_by' => $userId]);
            $this->refreshPair($pair);
            Admin::log('pair_cost_void', $pair, sprintf('%s %s %s voided (%s)', $pair->sku, $entry->kind, Money::format($entry->amount), trim($reason)));
        });
    }

    /** Where a lot's landed cost sits right now. Every rupee of landed cost appears in exactly one place. */
    public function lotSummary(Purchase $purchase): array
    {
        $groups = ['sold' => ['sold'], 'on_sale' => ['listed', 'reserved', 'sellable'], 'in_process' => ['received', 'awaiting_sorting', 'awaiting_inspection', 'requires_cleaning', 'requires_repair'], 'written_off' => ['unsellable'], 'rejected' => ['rejected']];
        $out = ['landed' => $purchase->landed_cost_pkr, 'groups' => []];
        $allocatedTotal = '0';
        foreach ($groups as $name => $statuses) {
            $q = Pair::where('purchase_id', $purchase->id)->whereIn('status', $statuses);
            $out['groups'][$name] = ['pairs' => (int) $q->count(), 'allocated' => Money::round($q->sum('allocated_cost')), 'processing' => Money::round($q->sum('processing_cost')), 'basis' => Money::round($q->sum('cost_basis'))];
            $allocatedTotal = Money::add($allocatedTotal, $out['groups'][$name]['allocated']);
        }
        $out['allocated_total'] = Money::round($allocatedTotal);
        $out['unallocated'] = Money::sub($purchase->landed_cost_pkr, $allocatedTotal);

        return $out;
    }
}
