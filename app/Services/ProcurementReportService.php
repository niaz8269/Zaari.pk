<?php

namespace App\Services;

use App\Models\Bale;
use App\Models\Pair;
use App\Models\PairSale;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Every procurement figure, computed from the cost ledger and the frozen sale records. All money is exact decimal strings.
 *
 * Definitions (also printed on the report pages):
 *  - "Lots bought in the period" are purchases with a purchase date in the range, excluding cancelled ones. Quantities,
 *    inventory and profit in that section describe those lots as they stand today (including sales made after the period).
 *  - Revenue = net revenue of sales that were not reversed by a return (shipping and COD fees are not revenue).
 *  - Gross profit = net revenue - the pair's cost basis frozen at the time of sale.
 *  - Contribution profit = gross profit - packaging - payment fees - other selling expenses.
 *  - Inventory value = cost basis (allocated acquisition + processing) of pairs not yet sold.
 */
class ProcurementReportService
{
    public const STOCK = ['sellable', 'listed', 'reserved'];                                              // ready or on sale
    public const IN_PROCESS = ['received', 'awaiting_sorting', 'awaiting_inspection', 'requires_cleaning', 'requires_repair'];

    public function range(?string $from, ?string $to): array
    {
        $end = $to ? Carbon::parse($to)->endOfDay() : now()->endOfDay();
        $start = $from ? Carbon::parse($from)->startOfDay() : now()->subDays(89)->startOfDay();
        if ($start->gt($end)) [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];

        return [$start, $end];
    }

    protected function lotQuery(Carbon $from, Carbon $to)
    {
        return Purchase::whereBetween('purchase_date', [$from->toDateString(), $to->toDateString()])->where('status', '!=', 'cancelled');
    }

    /** a as a percentage of b, rounded (half up) to one decimal. Null when b is zero. */
    public function pct(mixed $a, mixed $b): ?string
    {
        if (Money::isZero($b)) return null;

        return Money::round(bcmul(bcdiv(Money::dec($a), Money::dec($b), 8), '100', 6), 1);
    }

    protected function sum(iterable $rows, string $key): string
    {
        $t = '0';
        foreach ($rows as $r) $t = Money::add($t, is_array($r) ? ($r[$key] ?? 0) : ($r->{$key} ?? 0));

        return Money::round($t);
    }

    /** Headline figures for the report page. */
    public function overview(Carbon $from, Carbon $to): array
    {
        $lots = $this->lotQuery($from, $to);
        $ids = (clone $lots)->pluck('id');
        $spend = (clone $lots)->selectRaw('count(*) n, sum(purchase_price_pkr) price, sum(transport_cost) transport, sum(customs_cost) customs, sum(other_cost) other, sum(landed_cost_pkr) landed, sum(amount_paid_pkr) paid')->first();

        $received = (int) Bale::whereIn('purchase_id', $ids)->whereNotNull('pairs_received')->sum('pairs_received');
        $expected = (int) Bale::whereIn('purchase_id', $ids)->sum('pairs_expected');
        $byStatus = Pair::whereIn('purchase_id', $ids)->selectRaw('status, count(*) n, sum(cost_basis) cost')->groupBy('status')->get()->keyBy('status');
        $n = fn (array $statuses) => (int) collect($statuses)->sum(fn ($s) => $byStatus[$s]->n ?? 0);
        $cost = fn (array $statuses) => Money::round(collect($statuses)->reduce(fn ($c, $s) => Money::add($c, $byStatus[$s]->cost ?? 0), '0'));

        $sales = PairSale::active()->whereHas('pair', fn ($p) => $p->whereIn('purchase_id', $ids))
            ->selectRaw('count(*) n, sum(net_revenue) revenue, sum(cost_basis) cost, sum(gross_profit) gross, sum(contribution_profit) contribution, sum(packaging_cost + payment_fee + other_expense) expenses')->first();
        $potential = Pair::whereIn('purchase_id', $ids)->whereIn('status', self::STOCK)->sum('selling_price');

        return [
            'lots' => (int) ($spend->n ?? 0),
            'spend' => ['landed' => Money::round($spend->landed ?? 0), 'price' => Money::round($spend->price ?? 0), 'transport' => Money::round($spend->transport ?? 0), 'customs' => Money::round($spend->customs ?? 0), 'other' => Money::round($spend->other ?? 0), 'paid' => Money::round($spend->paid ?? 0), 'outstanding' => Money::sub($spend->landed ?? 0, $spend->paid ?? 0)],
            'pairs' => ['expected' => $expected, 'received' => $received, 'difference' => $received - $expected, 'registered' => (int) $byStatus->sum('n')],
            'quantities' => ['sellable' => $n(self::STOCK), 'unsellable' => $n(['unsellable']), 'rejected' => $n(['rejected']), 'in_process' => $n(self::IN_PROCESS), 'listed' => $n(['listed']), 'reserved' => $n(['reserved']), 'sold' => $n(['sold'])],
            'inventory' => ['pairs' => $n(array_merge(self::STOCK, self::IN_PROCESS)), 'cost_value' => Money::add($cost(self::STOCK), $cost(self::IN_PROCESS)), 'ready_cost' => $cost(self::STOCK), 'in_process_cost' => $cost(self::IN_PROCESS), 'written_off_cost' => $cost(['unsellable']), 'potential_revenue' => Money::round($potential)],
            'sales' => ['pairs' => (int) ($sales->n ?? 0), 'revenue' => Money::round($sales->revenue ?? 0), 'cost' => Money::round($sales->cost ?? 0), 'gross_profit' => Money::round($sales->gross ?? 0), 'contribution_profit' => Money::round($sales->contribution ?? 0), 'expenses' => Money::round($sales->expenses ?? 0)],
        ];
    }

    /** Sales made in a period (by sale date), whichever lot they came from. */
    public function salesInPeriod(Carbon $from, Carbon $to): array
    {
        $s = PairSale::active()->whereBetween('sold_at', [$from, $to])->selectRaw('count(*) n, sum(net_revenue) revenue, sum(cost_basis) cost, sum(gross_profit) gross, sum(contribution_profit) contribution')->first();

        return ['pairs' => (int) ($s->n ?? 0), 'revenue' => Money::round($s->revenue ?? 0), 'cost' => Money::round($s->cost ?? 0), 'gross_profit' => Money::round($s->gross ?? 0), 'contribution_profit' => Money::round($s->contribution ?? 0)];
    }

    /**
     * One row per lot: what was paid, where the cost sits and how the lot is doing.
     *
     * @return array<int,array<string,mixed>>
     */
    public function lots(Carbon $from, Carbon $to, ?int $supplierId = null): array
    {
        $lots = $this->lotQuery($from, $to)->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))->with('supplier')->orderByDesc('purchase_date')->orderByDesc('id')->get();
        if ($lots->isEmpty()) return [];
        $ids = $lots->pluck('id');

        $pairs = Pair::whereIn('purchase_id', $ids)->selectRaw('purchase_id, status, count(*) n, sum(allocated_cost) alloc, sum(processing_cost) proc, sum(cost_basis) basis, sum(selling_price) price')->groupBy('purchase_id', 'status')->get()->groupBy('purchase_id');
        $sales = PairSale::active()->join('pairs', 'pairs.id', '=', 'pair_sales.pair_id')->whereIn('pairs.purchase_id', $ids)
            ->selectRaw('pairs.purchase_id pid, count(*) n, sum(pair_sales.net_revenue) revenue, sum(pair_sales.cost_basis) cost, sum(pair_sales.gross_profit) gross, sum(pair_sales.contribution_profit) contribution, sum(pair_sales.packaging_cost + pair_sales.payment_fee + pair_sales.other_expense) expenses')->groupBy('pairs.purchase_id')->get()->keyBy('pid');
        $counted = Bale::whereIn('purchase_id', $ids)->selectRaw('purchase_id, sum(pairs_expected) expected, sum(pairs_received) received')->groupBy('purchase_id')->get()->keyBy('purchase_id');

        $rows = [];
        foreach ($lots as $lot) {
            $g = $pairs[$lot->id] ?? collect();
            $by = $g->keyBy('status');
            $count = fn (array $st) => (int) collect($st)->sum(fn ($s) => $by[$s]->n ?? 0);
            $amt = fn (array $st, string $col) => Money::round(collect($st)->reduce(fn ($c, $s) => Money::add($c, $by[$s]->{$col} ?? 0), '0'));
            $unsold = array_merge(self::STOCK, self::IN_PROCESS);
            $s = $sales[$lot->id] ?? null;
            $revenue = Money::round($s->revenue ?? 0);
            $processing = Money::round($g->reduce(fn ($c, $r) => Money::add($c, $r->proc), '0'));
            $investment = Money::add($lot->landed_cost_pkr, $processing);
            $accepted = (int) $g->where('status', '!=', 'rejected')->sum('n');
            $sold = (int) ($s->n ?? 0);
            $expenses = Money::round($s->expenses ?? 0);
            $rows[] = [
                'purchase' => $lot, 'lot' => $lot->lot_number, 'supplier' => $lot->supplier->name, 'date' => $lot->purchase_date->toDateString(),
                'landed' => Money::round($lot->landed_cost_pkr), 'processing' => $processing, 'investment' => $investment,
                'expected' => (int) ($counted[$lot->id]->expected ?? 0), 'received' => (int) ($counted[$lot->id]->received ?? 0), 'registered' => (int) $g->sum('n'), 'accepted' => $accepted,
                'sold' => $sold, 'listed' => $count(['listed']), 'sellable_stock' => $count(self::STOCK), 'in_process' => $count(self::IN_PROCESS), 'unsellable' => $count(['unsellable']), 'rejected' => $count(['rejected']),
                'revenue' => $revenue, 'cost_of_sold' => Money::round($s->cost ?? 0), 'gross_profit' => Money::round($s->gross ?? 0), 'selling_expenses' => $expenses, 'contribution_profit' => Money::round($s->contribution ?? 0),
                'unsold_cost' => $amt($unsold, 'basis'), 'written_off' => $amt(['unsellable'], 'basis'), 'potential_revenue' => Money::round(collect(self::STOCK)->sum(fn ($st) => (float) ($by[$st]->price ?? 0))),
                'recovered_pct' => $this->pct($revenue, $investment),
                'margin_pct' => $this->pct(Money::round($s->gross ?? 0), $revenue),
                'net_position' => Money::sub(Money::sub($revenue, $investment), $expenses),   // cash view: revenue - everything spent on the lot - selling expenses
                'sell_through_pct' => $this->pct($sold, $accepted),
                'allocated' => Money::round($g->reduce(fn ($c, $r) => Money::add($c, $r->alloc), '0')),
            ];
        }

        return $rows;
    }

    /** One row per supplier across the lots bought in the period. */
    public function suppliers(Carbon $from, Carbon $to): array
    {
        $lots = collect($this->lots($from, $to));
        $out = [];
        foreach ($lots->groupBy(fn ($r) => $r['purchase']->supplier_id) as $supplierId => $rows) {
            $accepted = (int) $rows->sum('accepted'); $registered = (int) $rows->sum('registered');
            $sold = (int) $rows->sum('sold');
            $landed = $this->sum($rows, 'landed'); $revenue = $this->sum($rows, 'revenue'); $gross = $this->sum($rows, 'gross_profit');
            $expected = (int) $rows->sum('expected'); $received = (int) $rows->sum('received');
            $pct = fn ($a, $b) => $this->pct($a, $b);
            $out[] = [
                'supplier' => $rows->first()['supplier'], 'lots' => $rows->count(), 'landed' => $landed,
                'expected' => $expected, 'received' => $received, 'fill_pct' => $pct($received, $expected),
                'registered' => $registered, 'sellable_pct' => $pct((int) $rows->sum('sellable_stock') + $sold, $registered), 'unsellable_pct' => $pct((int) $rows->sum('unsellable'), $registered), 'rejected_pct' => $pct((int) $rows->sum('rejected'), $registered),
                'sold' => $sold, 'sell_through_pct' => $pct($sold, $accepted), 'revenue' => $revenue, 'gross_profit' => $gross, 'contribution_profit' => $this->sum($rows, 'contribution_profit'),
                'margin_pct' => $this->pct($gross, $revenue),
                'cost_per_pair' => $accepted ? bcdiv($landed, (string) $accepted, 2) : null,
                'net_position' => $this->sum($rows, 'net_position'),
            ];
        }
        usort($out, fn ($a, $b) => bccomp($b['net_position'], $a['net_position'], 2));

        return $out;
    }

    /** Pair-level stock and its value at cost, by status. Sold, unsellable and rejected pairs are shown separately from stock. */
    public function inventory(?int $purchaseId = null): array
    {
        $base = Pair::query()->when($purchaseId, fn ($q) => $q->where('purchase_id', $purchaseId));
        $rows = (clone $base)->selectRaw('status, count(*) n, sum(allocated_cost) alloc, sum(processing_cost) proc, sum(cost_basis) basis, sum(selling_price) price')->groupBy('status')->get()->keyBy('status');
        $statuses = array_keys(config('zaari.procurement.pair_statuses'));
        $by = [];
        foreach ($statuses as $s) {
            $r = $rows[$s] ?? null;
            $by[$s] = ['pairs' => (int) ($r->n ?? 0), 'acquisition' => Money::round($r->alloc ?? 0), 'processing' => Money::round($r->proc ?? 0), 'cost' => Money::round($r->basis ?? 0), 'selling_value' => Money::round($r->price ?? 0)];
        }
        $sum = fn (array $st, string $k) => collect($st)->reduce(fn ($c, $s) => $k === 'pairs' ? $c + $by[$s]['pairs'] : Money::add($c, $by[$s][$k]), $k === 'pairs' ? 0 : '0');

        return [
            'by_status' => $by,
            'stock' => ['pairs' => $sum(self::STOCK, 'pairs'), 'cost' => Money::round($sum(self::STOCK, 'cost')), 'selling_value' => Money::round($sum(self::STOCK, 'selling_value'))],
            'in_process' => ['pairs' => $sum(self::IN_PROCESS, 'pairs'), 'cost' => Money::round($sum(self::IN_PROCESS, 'cost'))],
            'remaining' => ['pairs' => $sum(array_merge(self::STOCK, self::IN_PROCESS), 'pairs'), 'cost' => Money::round(Money::add($sum(self::STOCK, 'cost'), $sum(self::IN_PROCESS, 'cost')))],
            'written_off' => ['pairs' => $by['unsellable']['pairs'], 'cost' => $by['unsellable']['cost']],
            'sold' => ['pairs' => $by['sold']['pairs']],
        ];
    }

    /** The sales ledger: one row per sale in the period (reversed sales are included and marked). */
    public function salesLedger(Carbon $from, Carbon $to): array
    {
        return PairSale::with(['pair.purchase', 'order'])->whereBetween('sold_at', [$from, $to])->orderByDesc('sold_at')->get()->map(fn ($s) => [
            'sold_at' => $s->sold_at->toDateTimeString(), 'sku' => $s->pair->sku, 'pair' => $s->pair->display_name, 'lot' => $s->pair->purchase->lot_number, 'order' => $s->order?->number,
            'price_paid' => $s->gross_price, 'discount_share' => $s->discount_share, 'net_revenue' => $s->net_revenue, 'cost_basis' => $s->cost_basis, 'gross_profit' => $s->gross_profit,
            'packaging' => $s->packaging_cost, 'payment_fee' => $s->payment_fee, 'other_expense' => $s->other_expense, 'contribution_profit' => $s->contribution_profit,
            'status' => $s->reversed_at ? 'reversed' : 'sold',
        ])->all();
    }

    /** Every pair of one lot with its own profit figures, for the lot profitability page. */
    public function lotPairs(Purchase $purchase): array
    {
        return Pair::with(['currentSale'])->where('purchase_id', $purchase->id)->orderBy('id')->get()->map(function (Pair $p) {
            $sale = $p->currentSale;

            return [
                'pair' => $p, 'sku' => $p->sku, 'name' => $p->display_name, 'status' => $p->status, 'grade' => $p->grade, 'allocated' => $p->allocated_cost, 'processing' => $p->processing_cost, 'cost' => $p->cost_basis,
                'price' => $p->selling_price, 'revenue' => $sale?->net_revenue, 'gross_profit' => $sale?->gross_profit, 'contribution' => $sale?->contribution_profit,
            ];
        })->all();
    }

    public function supplierOptions(): array
    {
        return Supplier::orderBy('name')->pluck('name', 'id')->all();
    }
}
