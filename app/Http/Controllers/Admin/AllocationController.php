<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pair;
use App\Models\PairCostEntry;
use App\Models\Purchase;
use App\Services\AllocationService;
use App\Services\CostService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Cost allocation and the per-pair cost ledger. Money: needs the procurement permission. */
class AllocationController extends Controller
{
    public function __construct(protected AllocationService $allocation, protected CostService $costs) {}

    public function index(Request $request)
    {
        $q = Purchase::with('supplier', 'currentAllocation')->withCount(['pairs', 'pairs as accepted_pairs_count' => fn ($p) => $p->where('status', '!=', 'rejected')])->whereHas('pairs')->latest('id');
        $filter = $request->query('show', 'all');
        if ($filter === 'needs') $q->whereNull('current_allocation_run_id');
        if ($filter === 'stale') $q->where('allocation_stale', true);
        if ($filter === 'done') $q->whereNotNull('current_allocation_run_id')->where('allocation_stale', false);
        $purchases = $q->paginate(25)->withQueryString();
        $purchases->getCollection()->each(fn ($p) => $p->setAttribute('locked', $this->allocation->isLocked($p)));

        return view('admin.procurement.allocation.index', compact('purchases', 'filter'));
    }

    public function show(Purchase $purchase, ?array $plan = null)
    {
        return view('admin.procurement.allocation.show', $this->data($purchase) + ['plan' => $plan]);
    }

    protected function data(Purchase $purchase): array
    {
        $purchase->load('supplier', 'currentAllocation');

        return [
            'purchase' => $purchase,
            'summary' => $this->costs->lotSummary($purchase),
            'locked' => $this->allocation->isLocked($purchase),
            'unregistered' => $this->allocation->unregistered($purchase),
            'withoutAllocation' => $this->allocation->pairsWithoutAllocation($purchase),
            'runs' => $purchase->allocationRuns()->with('creator')->get(),
            'pairs' => Pair::where('purchase_id', $purchase->id)->orderBy('id')->get(),
        ];
    }

    protected function options(Request $request): array
    {
        $request->validate([
            'method' => ['required', Rule::in(['equal', 'weighted', 'manual'])],
            'exclude_unsellable' => 'nullable|boolean', 'confirm_partial' => 'nullable|boolean',
            'amounts' => 'nullable|array', 'amounts.*' => 'nullable|string|max:20', 'note' => 'nullable|string|max:255',
        ]);

        return ['exclude_unsellable' => $request->boolean('exclude_unsellable'), 'confirm_partial' => $request->boolean('confirm_partial'), 'amounts' => $request->input('amounts', []), 'note' => $request->input('note')];
    }

    /** Show what a run would do, without saving anything. */
    public function preview(Request $request, Purchase $purchase)
    {
        $opts = $this->options($request);
        $plan = $this->allocation->plan($purchase, $request->input('method'), $opts);

        return view('admin.procurement.allocation.show', $this->data($purchase) + ['plan' => $plan, 'input' => $request->all()]);
    }

    public function store(Request $request, Purchase $purchase)
    {
        $opts = $this->options($request);
        $run = $this->allocation->apply($purchase, $request->input('method'), $opts, auth()->id());

        return redirect()->route('admin.allocation.show', $purchase)->with('status', 'Allocation run #'.$run->id.' saved: '.\App\Support\Money::format($run->total_allocated).' spread over '.$run->pairs_count.' pair(s).');
    }

    public function storeCost(Request $request, Pair $pair)
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['cleaning', 'repair', 'other', 'acquisition'])],
            'amount' => ['required', 'regex:/^-?[\d,]{1,13}(\.\d{1,2})?$/'],
            'reason' => 'nullable|string|max:255',
        ], ['amount.regex' => 'Enter a valid amount with at most two decimals.']);
        $this->costs->addCost($pair, $data['kind'], str_replace(',', '', $data['amount']), $data['reason'] ?? null, auth()->id());

        return back()->with('status', 'Cost recorded.');
    }

    public function voidCost(Request $request, Pair $pair, PairCostEntry $entry)
    {
        abort_unless($entry->pair_id === $pair->id, 404);
        $data = $request->validate(['reason' => 'required|string|max:255']);
        $this->costs->voidEntry($entry, $data['reason'], auth()->id());

        return back()->with('status', 'Line voided. It stays visible in the ledger.');
    }
}
