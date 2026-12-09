<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ShowroomSection;
use App\Services\ShowroomService;
use App\Support\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ShowroomSectionController extends Controller
{
    public function index()
    {
        $svc = app(ShowroomService::class);
        $sections = ShowroomSection::withCount('products')->orderBy('position')->orderBy('id')->get()->each(function ($s) use ($svc) {
            $s->shown = $s->is_active ? $svc->productsFor(['kind' => $s->kind, 'rule' => $s->rule ?? [], 'pinned' => $s->products()->pluck('products.id')->all(), 'slots' => $s->slot_limit])->count() : 0;
        });

        return view('admin.showroom.sections', ['sections' => $sections]);
    }

    public function create()
    {
        return view('admin.showroom.section-form', ['section' => new ShowroomSection(['accent' => '#C9A24A', 'kind' => 'rules', 'slot_limit' => 13, 'is_active' => true, 'position' => (int) ShowroomSection::max('position') + 1, 'rule' => ['type' => 'newest', 'days' => 45]]), 'products' => $this->productChoices()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['key'] = $this->uniqueKey($request->input('key') ?: $data['title']);
        $s = ShowroomSection::create($data);
        $this->afterSave($s, 'created');

        return redirect()->route('admin.showroom.sections.edit', $s)->with('status', 'Department created. You can now pin products to it.');
    }

    public function edit(ShowroomSection $section)
    {
        $section->load('products');

        return view('admin.showroom.section-form', ['section' => $section, 'products' => $this->productChoices()]);
    }

    public function update(Request $request, ShowroomSection $section)
    {
        $data = $this->validated($request);
        $section->update($data);
        // pinned order: positions typed next to each pinned product
        foreach ((array) $request->input('pins', []) as $productId => $pos) $section->products()->updateExistingPivot((int) $productId, ['position' => max(0, (int) $pos)]);
        $this->afterSave($section, 'updated');

        return back()->with('status', 'Department saved.');
    }

    /** Save a drag-and-drop order of departments. */
    public function reorder(Request $request)
    {
        $ids = collect($request->validate(['ids' => ['required', 'array', 'min:2', 'max:100'], 'ids.*' => ['integer', 'distinct']])['ids'])->map(fn ($i) => (int) $i);
        $rows = ShowroomSection::whereIn('id', $ids)->get()->keyBy('id');
        abort_unless($rows->count() === $ids->count(), 422, 'Unknown department in the list.');
        foreach ($ids as $i => $id) $rows[$id]->forceFill(['position' => $i + 1])->save();
        Admin::log('showroom_sections_reordered', null, $ids->implode(','));
        ShowroomService::forget();

        return response()->json(['ok' => true]);
    }

    public function destroy(ShowroomSection $section)
    {
        Admin::log('showroom_section_deleted', $section, $section->title);
        $section->delete();
        ShowroomService::forget();

        return redirect()->route('admin.showroom.sections')->with('status', 'Department deleted. Products are not affected.');
    }

    public function pin(Request $request, ShowroomSection $section)
    {
        $d = $request->validate(['product_id' => ['required', 'integer', 'exists:products,id'], 'position' => ['nullable', 'integer', 'min:0', 'max:99']]);
        $section->products()->syncWithoutDetaching([(int) $d['product_id'] => ['position' => (int) ($d['position'] ?? ($section->products()->count() + 1))]]);
        $this->afterSave($section, 'pinned a product');

        return back()->with('status', 'Product pinned. It appears first in this department while it is in stock.');
    }

    public function unpin(ShowroomSection $section, Product $product)
    {
        $section->products()->detach($product->id);
        $this->afterSave($section, 'unpinned a product');

        return back()->with('status', 'Product removed from this department.');
    }

    protected function validated(Request $request): array
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:80'], 'tagline' => ['nullable', 'string', 'max:120'],
            'accent' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'link' => ['nullable', 'string', 'max:255', 'regex:/^\/(?!\/)[^\s<>"\'\\\\]*$/'],              // an ordinary page on this site, never an external or script address
            'kind' => ['required', Rule::in(['rules', 'manual', 'mixed'])],
            'rule_type' => ['nullable', Rule::in(['none', 'newest', 'premium', 'brand', 'keywords', 'sale'])],
            'rule_days' => ['nullable', 'integer', 'min:1', 'max:365'], 'rule_brand' => ['nullable', 'string', 'max:60'], 'rule_words' => ['nullable', 'string', 'max:200'],
            'layout' => ['sometimes', Rule::in(array_keys(ShowroomSection::LAYOUTS))],
            'slot_limit' => ['required', 'integer', 'min:1', 'max:13'], 'position' => ['required', 'integer', 'min:0', 'max:999'],
        ], ['link.regex' => 'Use a page on this site, starting with a slash, for example /shop?q=nike.']);

        $type = $d['rule_type'] ?? 'none';
        $rule = match ($type) {
            'newest' => ['type' => 'newest', 'days' => (int) ($d['rule_days'] ?? 45)],
            'brand' => ['type' => 'brand', 'brand' => trim((string) ($d['rule_brand'] ?? ''))],
            'keywords' => ['type' => 'keywords', 'words' => array_values(array_filter(array_map('trim', explode(',', (string) ($d['rule_words'] ?? '')))))],
            'premium', 'sale' => ['type' => $type],
            default => [],
        };
        if ($d['kind'] !== 'manual' && $type === 'brand' && ($rule['brand'] ?? '') === '') abort(back()->withErrors(['rule_brand' => 'Enter the brand this department shows.'])->withInput());
        if ($d['kind'] !== 'manual' && $type === 'keywords' && empty($rule['words'])) abort(back()->withErrors(['rule_words' => 'Enter at least one word, separated by commas.'])->withInput());

        return ['title' => $d['title'], 'tagline' => $d['tagline'] ?? null, 'accent' => strtoupper($d['accent']), 'link' => $d['link'] ?? null, 'kind' => $d['kind'], 'rule' => $rule, 'slot_limit' => (int) $d['slot_limit'],
            'position' => (int) $d['position'], 'is_active' => $request->boolean('is_active')] + (isset($d['layout']) ? ['layout' => $d['layout']] : []);
    }

    protected function uniqueKey(string $source): string
    {
        $base = Str::slug($source) ?: 'department'; $key = $base;
        for ($i = 2; ShowroomSection::where('key', $key)->exists(); $i++) $key = $base.'-'.$i;

        return $key;
    }

    protected function afterSave(ShowroomSection $s, string $what): void
    {
        ShowroomService::forget();
        Admin::log('showroom_section', $s, $s->title.': '.$what);
    }

    protected function productChoices()
    {
        return Product::query()->active()->orderBy('name')->limit(500)->get(['id', 'name', 'sku']);
    }
}
