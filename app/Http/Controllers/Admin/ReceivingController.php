<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bale;
use App\Models\Purchase;
use App\Services\PairService;
use App\Services\ReceivingService;
use Illuminate\Http\Request;

/** Quantities only: no costs are shown here, so floor staff can use it. */
class ReceivingController extends Controller
{
    public function __construct(protected ReceivingService $receiving, protected PairService $pairs) {}

    public function index(Request $request)
    {
        $show = $request->query('show', 'open');
        $q = Purchase::with('supplier')->withCount(['bales', 'bales as counted_bales_count' => fn ($b) => $b->whereNotNull('pairs_received')])
            ->whereIn('status', ['ordered', 'in_transit', 'received'])->latest('purchase_date');
        if ($show === 'open') $q->where(fn ($w) => $w->whereIn('status', ['ordered', 'in_transit'])->orWhereHas('bales', fn ($b) => $b->whereNull('pairs_received')));
        if ($show === 'discrepancies') $q->whereHas('bales', fn ($b) => $b->whereNotNull('pairs_received')->whereColumn('pairs_received', '!=', 'pairs_expected'));
        $purchases = $q->paginate(25)->withQueryString();

        return view('admin.procurement.receiving.index', compact('purchases', 'show'));
    }

    public function show(Purchase $purchase)
    {
        $purchase->load('supplier', 'bales');
        $purchase->bales->each(fn ($b) => $b->setAttribute('registered', $b->pairs()->count()));
        $summary = $this->receiving->summary($purchase);
        $counts = $this->pairs->statusCounts($purchase);

        return view('admin.procurement.receiving.show', compact('purchase', 'summary', 'counts'));
    }

    public function store(Request $request, Purchase $purchase)
    {
        $data = $request->validate([
            'received_at' => 'required|date|before_or_equal:today',
            'rows' => 'required|array',
            'rows.*.received' => 'nullable',
            'rows.*.note' => 'nullable|string|max:1000',
            'rows.*.weight_kg' => 'nullable|numeric|min:0|max:9999',
        ]);
        $summary = $this->receiving->record($purchase, $data['rows'], $data['received_at'], auth()->id());

        $msg = "Recorded: {$summary['received']} pairs counted against {$summary['expected']} expected";
        $msg .= $summary['difference'] === 0 ? ' (no difference).' : sprintf(' (%+d).', $summary['difference']);
        if ($summary['complete']) $msg .= ' Every bale is counted, so the lot is now received.';

        return back()->with('status', $msg);
    }

    public function register(Request $request, Purchase $purchase, Bale $bale)
    {
        abort_unless($bale->purchase_id === $purchase->id, 404);
        $data = $request->validate(['count' => 'required|integer|min:1|max:500']);
        $pairs = $this->pairs->register($bale, (int) $data['count'], auth()->id());

        return back()->with('status', $pairs->count().' pair record(s) created for '.$bale->code.': '.$pairs->first()->sku.($pairs->count() > 1 ? ' to '.$pairs->last()->sku : '').'.');
    }
}
