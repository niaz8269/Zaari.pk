<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PairRequest;
use App\Models\Pair;
use App\Models\PairPhoto;
use App\Models\Purchase;
use App\Services\PairService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Individual pairs. Floor staff (sorting permission) describe, photograph and inspect; money needs the procurement permission. */
class PairController extends Controller
{
    public function __construct(protected PairService $pairs) {}

    protected function canSeeMoney(): bool
    {
        return auth()->user()->allows('procurement');
    }

    protected function filtered(Request $r)
    {
        $q = Pair::with(['purchase:id,lot_number', 'bale:id,code', 'photos'])->withCount('photos');
        foreach (['status', 'purchase_id', 'bale_id', 'grade', 'shoe_type', 'size'] as $f) if ($r->filled($f)) $q->where($f, $r->query($f));
        foreach (['brand', 'colour'] as $f) if ($r->filled($f)) $q->where($f, 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $r->query($f)).'%');
        if (($s = trim((string) $r->query('q'))) !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%';
            $q->where(fn ($w) => $w->where('sku', 'like', $like)->orWhere('brand', 'like', $like)->orWhere('model', 'like', $like)->orWhere('colour', 'like', $like)->orWhere('defects', 'like', $like));
        }
        if ($r->query('photos') === 'none') $q->doesntHave('photos');
        if ($r->query('photos') === 'some') $q->has('photos');
        if ($r->query('unidentified')) $q->whereNull('brand')->whereNull('model');
        match ($r->query('sort', 'newest')) {
            'sku' => $q->orderBy('sku'),
            'size' => $q->orderByRaw('cast(size as decimal(5,1))')->orderBy('id'),
            'grade' => $q->orderBy('grade')->orderBy('id'),
            'oldest' => $q->orderBy('id'),
            'updated' => $q->orderByDesc('updated_at'),
            default => $q->orderByDesc('id'),
        };

        return $q;
    }

    public function index(Request $request)
    {
        $pairs = $this->filtered($request)->paginate(50)->withQueryString();
        $lots = Purchase::whereHas('pairs')->orderByDesc('id')->pluck('lot_number', 'id');
        $brands = Pair::whereNotNull('brand')->distinct()->orderBy('brand')->pluck('brand');
        $sizes = Pair::whereNotNull('size')->distinct()->pluck('size')->sortBy(fn ($s) => (float) $s)->values();
        $counts = Pair::selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');

        return view('admin.procurement.pairs.index', ['pairs' => $pairs, 'lots' => $lots, 'brands' => $brands, 'sizes' => $sizes, 'counts' => $counts, 'money' => $this->canSeeMoney()]);
    }

    public function export(Request $request)
    {
        $money = $this->canSeeMoney();
        $rows = $this->filtered($request)->get();

        return response()->streamDownload(function () use ($rows, $money) {
            $o = fopen('php://output', 'w');
            fwrite($o, "\xEF\xBB\xBF");
            fputcsv($o, array_merge(['SKU', 'Lot', 'Bale', 'Brand', 'Model', 'Type', 'Size', 'Size system', 'Colour', 'Grade', 'Defects', 'Status', 'Photos'], $money ? ['Estimated value', 'Selling price', 'Allocated cost', 'Processing cost', 'Cost basis'] : []));
            foreach ($rows as $p) {
                $line = [$p->sku, $p->purchase->lot_number, $p->bale?->code, $p->brand, $p->model, $p->shoe_type, $p->size, $p->size_system, $p->colour, $p->grade, $p->defects, $p->status, $p->photos_count];
                if ($money) $line = array_merge($line, [$p->estimated_value, $p->selling_price, $p->allocated_cost, $p->processing_cost, $p->cost_basis]);
                // spreadsheet formula guard for free text
                fputcsv($o, array_map(fn ($c) => is_string($c) && preg_match('/^[=+\-@]/', $c) ? "'".$c : $c, $line));
            }
            fclose($o);
        }, 'zaari-pairs-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    public function show(Pair $pair)
    {
        $pair->load('purchase.supplier', 'bale', 'photos', 'histories.user', 'inspector');

        return view('admin.procurement.pairs.show', ['pair' => $pair, 'money' => $this->canSeeMoney(), 'frozen' => $this->pairs->isFrozen($pair)]);
    }

    public function update(PairRequest $request, Pair $pair)
    {
        $this->pairs->update($pair, $request->validated(), $this->canSeeMoney(), auth()->id());

        return back()->with('status', $this->pairs->isFrozen($pair) ? 'Saved (only the notes can change while a pair is part of an order).' : 'Pair saved.');
    }

    /** Record the inspection result and move the pair to its outcome in one step. */
    public function inspect(PairRequest $request, Pair $pair)
    {
        $data = $request->validated();
        $request->validate(['outcome' => 'required', 'grade' => 'required_unless:outcome,unsellable']);
        $pair = $this->pairs->inspect($pair, $data, $data['outcome'], auth()->id());

        return back()->with('status', $pair->sku.' is now '.(config('zaari.procurement.pair_statuses')[$pair->status][0] ?? $pair->status).'.');
    }

    public function status(Request $request, Pair $pair)
    {
        $data = $request->validate(['to' => ['required', Rule::in(PairService::WORKFLOW)], 'note' => 'nullable|string|max:255']);
        $this->pairs->transition($pair, $data['to'], $data['note'] ?? null, auth()->id());

        return back()->with('status', 'Status updated.');
    }

    public function bulkEdit(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:500', 'ids.*' => 'integer',
            'grade' => ['nullable', Rule::in(array_keys(config('zaari.procurement.grades')))],
            'shoe_type' => ['nullable', Rule::in(array_keys(config('zaari.procurement.shoe_types')))],
            'size_system' => ['nullable', Rule::in(['EU', 'UK', 'US'])],
            'colour' => 'nullable|string|max:60',
            'selling_price' => 'nullable|integer|min:0|max:10000000',
            'estimated_value' => ['nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
        ]);
        [$updated, $skipped] = $this->pairs->bulkEdit($data['ids'], $data, $this->canSeeMoney(), auth()->id());

        return back()->with('status', "{$updated} pair(s) updated".($skipped ? ", {$skipped} skipped (reserved, sold or nothing to change)." : '.'));
    }

    public function storePhotos(Request $request, Pair $pair)
    {
        $request->validate(['photos' => 'required|array|min:1|max:12', 'photos.*' => 'image|mimes:jpg,jpeg,png,webp|max:8192']);
        $n = $this->pairs->addPhotos($pair, $request->file('photos'), auth()->id());

        return back()->with('status', $n.' photograph(s) added.');
    }

    public function primaryPhoto(Pair $pair, PairPhoto $photo)
    {
        abort_unless($photo->pair_id === $pair->id, 404);
        $this->pairs->setPrimaryPhoto($pair, $photo);

        return back()->with('status', 'Main photograph set.');
    }

    public function destroyPhoto(Pair $pair, PairPhoto $photo)
    {
        abort_unless($photo->pair_id === $pair->id, 404);
        $this->pairs->deletePhoto($pair, $photo);

        return back()->with('status', 'Photograph removed.');
    }
}
