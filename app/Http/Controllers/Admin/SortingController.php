<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pair;
use App\Models\Purchase;
use App\Services\PairService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The sorting and inspection work lists: filter, select pairs and move them along the workflow. */
class SortingController extends Controller
{
    public function __construct(protected PairService $pairs) {}

    protected const STAGES = [
        'sorting' => ['title' => 'Sorting', 'statuses' => ['received', 'awaiting_sorting'], 'help' => 'Pairs unpacked from bales that still need to be identified and sent to inspection.'],
        'inspection' => ['title' => 'Inspection', 'statuses' => ['awaiting_inspection', 'requires_cleaning', 'requires_repair'], 'help' => 'Pairs waiting for a grade, or being cleaned or repaired.'],
    ];

    public function sorting(Request $request) { return $this->list($request, 'sorting'); }

    public function inspection(Request $request) { return $this->list($request, 'inspection'); }

    protected function list(Request $request, string $stage)
    {
        $cfg = self::STAGES[$stage];
        $q = Pair::with(['purchase:id,lot_number', 'bale:id,code'])->whereIn('status', $request->filled('status') ? [$request->query('status')] : $cfg['statuses'])->orderBy('id');
        if ($request->filled('purchase_id')) $q->where('purchase_id', $request->query('purchase_id'));
        if ($request->filled('bale_id')) $q->where('bale_id', $request->query('bale_id'));
        if ($request->filled('grade')) $q->where('grade', $request->query('grade'));
        if (($s = trim((string) $request->query('q'))) !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%';
            $q->where(fn ($w) => $w->where('sku', 'like', $like)->orWhere('brand', 'like', $like)->orWhere('model', 'like', $like)->orWhere('colour', 'like', $like));
        }
        $pairs = $q->paginate(50)->withQueryString();
        $lots = Purchase::whereHas('pairs')->orderByDesc('id')->pluck('lot_number', 'id');
        $targets = $stage === 'sorting'
            ? ['awaiting_sorting', 'awaiting_inspection', 'unsellable', 'rejected']
            : ['sellable', 'requires_cleaning', 'requires_repair', 'awaiting_inspection', 'unsellable', 'rejected'];

        return view('admin.procurement.sorting.index', ['pairs' => $pairs, 'lots' => $lots, 'stage' => $stage, 'cfg' => $cfg, 'targets' => $targets]);
    }

    /** Move many pairs at once. Each pair is checked on its own; the ones that cannot move are reported, the rest still move. */
    public function bulk(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:500', 'ids.*' => 'integer',
            'to' => ['required', Rule::in(PairService::WORKFLOW)], 'note' => 'nullable|string|max:255',
        ]);
        $moved = 0; $skipped = [];
        foreach (Pair::whereIn('id', $data['ids'])->orderBy('id')->pluck('id') as $id) {
            try {
                $this->pairs->transition($id, $data['to'], $data['note'] ?? null, auth()->id());
                $moved++;
            } catch (ValidationException $e) {
                $skipped[] = collect($e->errors())->flatten()->first();
            }
        }
        $label = config('zaari.procurement.pair_statuses')[$data['to']][0] ?? $data['to'];
        $redirect = back()->with('status', "{$moved} pair(s) moved to {$label}.".($skipped ? ' '.count($skipped).' could not be moved.' : ''));

        return $skipped ? $redirect->withErrors(array_slice($skipped, 0, 8), 'default') : $redirect;
    }
}
