<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bale;
use App\Models\Pair;
use App\Models\Purchase;
use App\Services\ProcurementReportService;
use Illuminate\Http\Request;

/** Procurement analytics. Money: needs the procurement permission (the Bales list needs only the sorting permission). */
class ProcurementReportController extends Controller
{
    public function __construct(protected ProcurementReportService $reports) {}

    public function index(Request $request)
    {
        [$from, $to] = $this->reports->range($request->query('from'), $request->query('to'));

        return view('admin.procurement.reports.index', [
            'from' => $from, 'to' => $to,
            'o' => $this->reports->overview($from, $to), 'period' => $this->reports->salesInPeriod($from, $to),
            'suppliers' => $this->reports->suppliers($from, $to), 'lots' => collect($this->reports->lots($from, $to))->take(8),
            'inventory' => $this->reports->inventory(),
        ]);
    }

    public function lots(Request $request)
    {
        [$from, $to] = $this->reports->range($request->query('from') ?? '2000-01-01', $request->query('to'));
        $rows = $this->reports->lots($from, $to, $request->filled('supplier_id') ? (int) $request->query('supplier_id') : null);
        $search = trim((string) $request->query('q'));
        if ($search !== '') $rows = array_values(array_filter($rows, fn ($r) => stripos($r['lot'].' '.$r['supplier'], $search) !== false));

        return view('admin.procurement.reports.lots', ['rows' => $rows, 'from' => $from, 'to' => $to, 'suppliers' => $this->reports->supplierOptions()]);
    }

    public function lot(Purchase $purchase)
    {
        [$from, $to] = $this->reports->range('2000-01-01', null);
        $row = collect($this->reports->lots($from, now()->addYears(5), null))->firstWhere('lot', $purchase->lot_number);
        abort_unless($row, 404);

        return view('admin.procurement.reports.lot', ['purchase' => $purchase->load('supplier'), 'row' => $row, 'pairs' => $this->reports->lotPairs($purchase), 'allocation' => $purchase->currentAllocation]);
    }

    public function inventory(Request $request)
    {
        $lotId = $request->filled('purchase_id') ? (int) $request->query('purchase_id') : null;
        $byLot = Pair::selectRaw('purchase_id, count(*) n, sum(cost_basis) basis, sum(selling_price) price')->whereIn('status', array_merge(ProcurementReportService::STOCK, ProcurementReportService::IN_PROCESS))
            ->groupBy('purchase_id')->get()->map(fn ($r) => ['lot' => Purchase::find($r->purchase_id)?->lot_number, 'id' => $r->purchase_id, 'pairs' => (int) $r->n, 'cost' => \App\Support\Money::round($r->basis), 'selling_value' => \App\Support\Money::round($r->price)])->sortBy('lot')->values();

        return view('admin.procurement.reports.inventory', ['inv' => $this->reports->inventory($lotId), 'byLot' => $byLot, 'lots' => Purchase::whereHas('pairs')->orderByDesc('id')->pluck('lot_number', 'id'), 'lotId' => $lotId]);
    }

    public function export(Request $request, string $key)
    {
        [$from, $to] = $this->reports->range($request->query('from') ?? ($key === 'lots' ? '2000-01-01' : null), $request->query('to'));
        [$headers, $rows] = match ($key) {
            'lots' => [['Lot', 'Supplier', 'Date', 'Landed cost', 'Processing costs', 'Pairs expected', 'Pairs received', 'Pairs registered', 'Sold', 'Unsellable', 'Rejected', 'Revenue', 'Cost of sold pairs', 'Gross profit', 'Selling expenses', 'Contribution profit', 'Unsold stock at cost', 'Written off', 'Potential revenue', 'Cost recovered %', 'Net position'],
                array_map(fn ($r) => [$r['lot'], $r['supplier'], $r['date'], $r['landed'], $r['processing'], $r['expected'], $r['received'], $r['registered'], $r['sold'], $r['unsellable'], $r['rejected'], $r['revenue'], $r['cost_of_sold'], $r['gross_profit'], $r['selling_expenses'], $r['contribution_profit'], $r['unsold_cost'], $r['written_off'], $r['potential_revenue'], $r['recovered_pct'], $r['net_position']], $this->reports->lots($from, $to))],
            'suppliers' => [['Supplier', 'Lots', 'Landed cost', 'Pairs expected', 'Pairs received', 'Fill rate %', 'Pairs registered', 'Sellable %', 'Unsellable %', 'Rejected %', 'Sold', 'Sell-through %', 'Revenue', 'Gross profit', 'Contribution profit', 'Margin %', 'Cost per pair', 'Net position'],
                array_map(fn ($r) => [$r['supplier'], $r['lots'], $r['landed'], $r['expected'], $r['received'], $r['fill_pct'], $r['registered'], $r['sellable_pct'], $r['unsellable_pct'], $r['rejected_pct'], $r['sold'], $r['sell_through_pct'], $r['revenue'], $r['gross_profit'], $r['contribution_profit'], $r['margin_pct'], $r['cost_per_pair'], $r['net_position']], $this->reports->suppliers($from, $to))],
            'sales' => [['Sold at', 'SKU', 'Pair', 'Lot', 'Order', 'Price paid', 'Discount share', 'Net revenue', 'Cost basis (frozen)', 'Gross profit', 'Packaging', 'Payment fee', 'Other expense', 'Contribution profit', 'Status'], array_map('array_values', $this->reports->salesLedger($from, $to))],
            'inventory' => [['Status', 'Pairs', 'Acquisition cost', 'Processing cost', 'Cost basis', 'Selling value'], collect($this->reports->inventory()['by_status'])->map(fn ($v, $s) => [config('zaari.procurement.pair_statuses')[$s][0] ?? $s, $v['pairs'], $v['acquisition'], $v['processing'], $v['cost'], $v['selling_value']])->values()->all()],
            default => abort(404),
        };

        return response()->streamDownload(function () use ($headers, $rows) {
            $o = fopen('php://output', 'w');
            fwrite($o, "\xEF\xBB\xBF");
            fputcsv($o, $headers);
            foreach ($rows as $row) fputcsv($o, array_map(fn ($c) => is_string($c) && preg_match('/^[=+\-@]/', $c) && ! is_numeric($c) ? "'".$c : $c, $row));
            fclose($o);
        }, 'zaari-procurement-'.$key.'-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    /** All bales across all lots: counts, differences and sorting progress. Quantities only (sorting permission). */
    public function bales(Request $request)
    {
        $q = Bale::with('purchase.supplier')->withCount('pairs')->orderByDesc('id');
        if ($request->filled('status')) $q->where('status', $request->query('status'));
        if ($request->filled('purchase_id')) $q->where('purchase_id', $request->query('purchase_id'));
        if ($request->query('differences')) $q->whereNotNull('pairs_received')->whereColumn('pairs_received', '!=', 'pairs_expected');
        if (($s = trim((string) $request->query('q'))) !== '') $q->where('code', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%');

        return view('admin.procurement.reports.bales', ['bales' => $q->paginate(40)->withQueryString(), 'lots' => Purchase::orderByDesc('id')->pluck('lot_number', 'id')]);
    }
}
