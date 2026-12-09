<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Collection;
use App\Models\OptionType;
use App\Models\OptionValue;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\SizeGuide;
use App\Services\InventoryService;
use App\Support\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function __construct(protected InventoryService $inventory) {}

    public function index(Request $request)
    {
        $q = Product::withTrashed()->with(['category', 'images', 'variants']);
        $status = $request->query('status', 'all');
        if ($status === 'archived') $q->onlyTrashed(); else $q->withoutTrashed();
        if (in_array($status, ['active', 'draft'], true)) $q->where('status', $status);
        if ($s = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('sku', 'like', "%{$s}%")->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', "%{$s}%")));
        }
        if ($c = $request->query('category')) $q->whereIn('category_id', Category::find($c)?->descendantIds() ?? [0]);
        if ($request->query('stock') === 'out') $q->whereDoesntHave('variants', fn ($v) => $v->where('stock', '>', 0));
        if ($request->query('stock') === 'low') $q->whereHas('variants', fn ($v) => $v->whereColumn('stock', '<=', 'low_stock_threshold')->where('stock', '>', 0));
        $products = $q->latest('id')->paginate(25)->withQueryString();
        $categories = Category::orderBy('name')->pluck('name', 'id');

        return view('admin.products.index', compact('products', 'categories', 'status'));
    }

    public function bulk(Request $request)
    {
        $data = $request->validate(['ids' => 'required|array|min:1', 'ids.*' => 'integer', 'action' => ['required', Rule::in(['activate', 'draft', 'feature', 'unfeature', 'bestseller', 'unbestseller', 'archive', 'restore', 'sale_percent', 'clear_sale'])], 'percent' => 'nullable|integer|min:1|max:90']);
        $q = Product::withTrashed()->whereIn('id', $data['ids']);
        switch ($data['action']) {
            case 'activate': $q->update(['status' => 'active', 'published_at' => now()]); break;
            case 'draft': $q->update(['status' => 'draft']); break;
            case 'feature': $q->update(['is_featured' => true]); break;
            case 'unfeature': $q->update(['is_featured' => false]); break;
            case 'bestseller': $q->update(['is_best_seller' => true]); break;
            case 'unbestseller': $q->update(['is_best_seller' => false]); break;
            case 'archive': $q->get()->each->delete(); break;
            case 'restore': $q->restore(); break;
            case 'clear_sale': $q->update(['sale_price' => null]); break;
            case 'sale_percent':
                abort_unless($data['percent'] ?? null, 422, 'Enter a discount percentage.');
                $q->get()->each(fn ($p) => $p->update(['sale_price' => (int) round($p->price * (100 - $data['percent']) / 100)]));
                break;
        }
        Admin::log('bulk_'.$data['action'], null, count($data['ids']).' products');

        return back()->with('status', 'Bulk action applied to '.count($data['ids']).' products.');
    }

    protected function formData(?Product $product): array
    {
        $size = OptionType::where('slug', 'size')->first();
        $color = OptionType::where('slug', 'color')->first();

        return [
            'product' => $product,
            'categories' => Category::orderBy('name')->get(),
            'collections' => Collection::orderBy('name')->pluck('name', 'id'),
            'guides' => SizeGuide::orderBy('name')->pluck('name', 'id'),
            'sizes' => $size ? $size->values : collect(),
            'colors' => $color ? $color->values : collect(),
        ];
    }

    public function create()
    {
        return view('admin.products.form', $this->formData(null));
    }

    public function edit(int $id)
    {
        $product = Product::withTrashed()->with(['images', 'variants.optionValues.type', 'collections', 'categories'])->findOrFail($id);

        $data = $this->formData($product);
        // Customer-interest count: only for staff allowed to see leads, and only for products that can be sold.
        if (request()->user()->allows('leads') && ! $product->trashed()) $data['matchCounts'] = app(\App\Services\LeadMatchingService::class)->counts($product);

        return view('admin.products.form', $data);
    }

    public function store(Request $request)
    {
        return $this->save($request, new Product);
    }

    public function update(Request $request, int $id)
    {
        return $this->save($request, Product::withTrashed()->findOrFail($id));
    }

    protected function save(Request $request, Product $product)
    {
        $data = $request->validate([
            'name' => 'required|string|max:200',
            'slug' => ['nullable', 'alpha_dash', 'max:220', Rule::unique('products', 'slug')->ignore($product->id)],
            'sku' => ['required', 'string', 'max:60', Rule::unique('products', 'sku')->ignore($product->id)],
            'brand' => 'nullable|string|max:100',
            'gender' => 'nullable|in:men,women,unisex,kids',
            'category_id' => 'nullable|exists:categories,id',
            'size_guide_id' => 'nullable|exists:size_guides,id',
            'short_description' => 'nullable|string|max:500',
            'description' => 'nullable|string',
            'price' => 'required|integer|min:0|max:10000000',
            'sale_price' => 'nullable|integer|min:0|lt:price',
            'sale_starts_at' => 'nullable|date',
            'sale_ends_at' => 'nullable|date|after_or_equal:sale_starts_at',
            'status' => 'required|in:draft,active',
            'badges' => 'nullable|string|max:200',
            'specs' => 'nullable|string|max:2000',
            'fit_note' => 'nullable|string|max:255',
            'video_url' => 'nullable|url|max:255',
            'meta_title' => 'nullable|string|max:160',
            'canonical_url' => 'nullable|url|max:500|starts_with:http://,https://',
            'meta_description' => 'nullable|string|max:320',
            'collections' => 'nullable|array', 'collections.*' => 'exists:collections,id',
            'new_images' => 'nullable|array|max:12', 'new_images.*' => 'image|mimes:jpg,jpeg,png,webp|max:6144',
            'new_image_color' => 'nullable|exists:option_values,id',
            'gen_sizes' => 'nullable|array', 'gen_colors' => 'nullable|array', 'gen_stock' => 'nullable|integer|min:0|max:100000',
            'variants' => 'nullable|array',
            'variants.*.sku' => 'required|string|max:80',
            'variants.*.price' => 'nullable|integer|min:0', 'variants.*.sale_price' => 'nullable|integer|min:0',
            'variants.*.stock' => 'required|integer|min:0|max:100000', 'variants.*.threshold' => 'nullable|integer|min:0|max:1000',
            'images' => 'nullable|array',
        ]);

        DB::transaction(function () use ($request, $data, $product) {
            $isNew = ! $product->exists;
            $slug = ($data['slug'] ?? null) ?: Str::slug($data['name']);
            $base = $slug; $n = 1;
            while (Product::withTrashed()->where('slug', $slug)->where('id', '!=', $product->id ?? 0)->exists()) $slug = $base.'-'.(++$n);

            $specs = collect(preg_split('/\r?\n/', (string) ($data['specs'] ?? '')))->filter()->mapWithKeys(function ($l) {
                [$k, $v] = array_pad(explode(':', $l, 2), 2, '');

                return trim($k) !== '' ? [trim($k) => trim($v)] : [];
            })->all();

            $product->fill([
                'name' => $data['name'], 'slug' => $slug, 'sku' => $data['sku'], 'brand' => $data['brand'] ?? null, 'gender' => $data['gender'] ?? null,
                'category_id' => $data['category_id'] ?? null, 'size_guide_id' => $data['size_guide_id'] ?? null,
                'short_description' => $data['short_description'] ?? null, 'description' => isset($data['description']) ? \App\Support\Html::clean($data['description']) : null,
                'price' => $data['price'], 'sale_price' => $data['sale_price'] ?? null,
                'sale_starts_at' => $data['sale_starts_at'] ?? null, 'sale_ends_at' => $data['sale_ends_at'] ?? null,
                'status' => $data['status'],
                'is_featured' => $request->boolean('is_featured'), 'is_best_seller' => $request->boolean('is_best_seller'), 'is_trending' => $request->boolean('is_trending'),
                'badges' => array_values(array_filter(array_map('trim', explode(',', (string) ($data['badges'] ?? ''))))),
                'specs' => $specs, 'fit_note' => $data['fit_note'] ?? null, 'video_url' => $data['video_url'] ?? null,
                'meta_title' => $data['meta_title'] ?? null, 'meta_description' => $data['meta_description'] ?? null,
                'seo_noindex' => $request->boolean('seo_noindex'), 'canonical_url' => $data['canonical_url'] ?? null,
            ]);
            if ($data['status'] === 'active' && ! $product->published_at) $product->published_at = now();
            $product->save();
            $product->collections()->sync($data['collections'] ?? []);

            // ---- Images ----
            foreach ((array) $request->input('images', []) as $id => $row) {
                $img = $product->images()->find($id);
                if (! $img) continue;
                if (! empty($row['delete'])) {
                    if (! str_starts_with($img->path, 'placeholder:')) Storage::disk('public')->delete($img->path);
                    $img->delete();
                } else {
                    $img->update(['alt' => $row['alt'] ?? null, 'position' => (int) ($row['position'] ?? 0), 'color_value_id' => $row['color'] ?: null]);
                }
            }
            $pos = (int) $product->images()->max('position');
            foreach ($request->file('new_images', []) as $file) {
                ProductImage::create([
                    'product_id' => $product->id,
                    'color_value_id' => $data['new_image_color'] ?? null,
                    'path' => Admin::storeImage($file, 'products/'.$product->id),
                    'alt' => $product->name,
                    'position' => ++$pos,
                ]);
            }

            // ---- Existing variants ----
            foreach ((array) ($data['variants'] ?? []) as $id => $row) {
                $v = $product->variants()->find($id);
                if (! $v) continue;
                if (! empty($request->input("variants.$id.delete"))) {
                    $v->delete();
                    continue;
                }
                $v->update([
                    'sku' => $row['sku'], 'price' => $row['price'] === '' ? null : $row['price'], 'sale_price' => $row['sale_price'] === '' ? null : $row['sale_price'],
                    'low_stock_threshold' => $row['threshold'] ?? 3, 'is_active' => ! empty($request->input("variants.$id.active")),
                ]);
                $this->inventory->setStock($v->id, (int) $row['stock'], 'adjustment', auth()->id(), 'Edited on product form');
            }

            // ---- Generate variants from size x colour ----
            $sizes = OptionValue::whereIn('id', $data['gen_sizes'] ?? [])->get();
            $colors = OptionValue::whereIn('id', $data['gen_colors'] ?? [])->get();
            if ($sizes->isNotEmpty()) {
                $existing = $product->variants()->with('optionValues')->get();
                foreach ($colors->isNotEmpty() ? $colors : collect([null]) as $c) {
                    foreach ($sizes as $s) {
                        $has = $existing->contains(fn ($v) => $v->optionValues->contains('id', $s->id) && ($c === null || $v->optionValues->contains('id', $c->id)));
                        if ($has) continue;
                        $sku = $product->sku.($c ? '-'.strtoupper(substr(Str::slug($c->value), 0, 3)) : '').'-'.strtoupper(Str::slug($s->value));
                        $base = $sku; $k = 1;
                        while (ProductVariant::where('sku', $sku)->exists()) $sku = $base.'-'.(++$k);
                        $v = $product->variants()->create(['sku' => $sku, 'stock' => 0, 'low_stock_threshold' => (int) setting('low_stock_threshold', 3), 'is_active' => true]);
                        $v->optionValues()->sync(array_filter([$s->id, $c?->id]));
                        if (($stock = (int) ($data['gen_stock'] ?? 0)) > 0) $this->inventory->adjust($v->id, $stock, 'initial', null, auth()->id(), 'Created with product');
                    }
                }
            }

            Admin::log($isNew ? 'created' : 'updated', $product, 'Product: '.$product->name);
        });

        return redirect()->route('admin.products.edit', $product->id)->with('status', 'Product saved.');
    }

    public function destroy(int $id)
    {
        $p = Product::withTrashed()->findOrFail($id);
        $p->trashed() ? $p->restore() : $p->delete();
        Admin::log($p->trashed() ? 'archived' : 'restored', $p, $p->name);

        return redirect()->route('admin.products.index')->with('status', $p->trashed() ? 'Product archived.' : 'Product restored.');
    }

    // ---------- CSV ----------
    public function export()
    {
        $rows = ProductVariant::with('product.category', 'optionValues.type')->orderBy('product_id')->get();

        return response()->streamDownload(function () use ($rows) {
            $o = fopen('php://output', 'w');
            fputcsv($o, ['product_sku', 'name', 'category', 'gender', 'status', 'price', 'sale_price', 'variant_sku', 'size', 'color', 'stock']);
            foreach ($rows as $v) {
                fputcsv($o, [$v->product->sku, $v->product->name, $v->product->category?->name, $v->product->gender, $v->product->status, $v->product->price, $v->product->sale_price, $v->sku, $v->size, $v->color, $v->stock]);
            }
            fclose($o);
        }, 'zaari-products-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function importForm()
    {
        return view('admin.products.import');
    }

    public function import(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:csv,txt|max:5120']);
        $h = fopen($request->file('file')->getRealPath(), 'r');
        $head = array_map(fn ($x) => strtolower(trim($x, " \t\n\r\0\x0B\xEF\xBB\xBF")), fgetcsv($h) ?: []);
        foreach (['product_sku', 'name', 'price'] as $need) {
            if (! in_array($need, $head, true)) return back()->withErrors(['file' => "Missing required column: {$need}"]);
        }
        $sizeType = OptionType::where('slug', 'size')->first();
        $colorType = OptionType::where('slug', 'color')->first();
        $created = $updated = $skipped = 0;
        $line = 1;

        DB::transaction(function () use ($h, $head, $sizeType, $colorType, &$created, &$updated, &$skipped, &$line) {
            while (($r = fgetcsv($h)) !== false) {
                $line++;
                if (count($r) < count($head)) { $skipped++; continue; }
                $row = array_combine($head, array_slice($r, 0, count($head)));
                if (trim($row['product_sku'] ?? '') === '' || trim($row['name'] ?? '') === '') { $skipped++; continue; }
                $cat = ! empty($row['category']) ? Category::firstOrCreate(['slug' => Str::slug($row['category'])], ['name' => $row['category'], 'is_active' => true]) : null;
                $product = Product::withTrashed()->firstOrNew(['sku' => trim($row['product_sku'])]);
                $new = ! $product->exists;
                $product->fill([
                    'name' => $row['name'], 'price' => (int) $row['price'], 'sale_price' => ($row['sale_price'] ?? '') !== '' ? (int) $row['sale_price'] : null,
                    'gender' => $row['gender'] ?? $product->gender, 'category_id' => $cat?->id ?? $product->category_id,
                    'status' => in_array($row['status'] ?? '', ['active', 'draft'], true) ? $row['status'] : ($product->status ?: 'draft'),
                ]);
                if ($new) $product->slug = Str::slug($row['name']).'-'.Str::lower(Str::random(4));
                $product->save();
                $new ? $created++ : $updated++;

                if (! empty($row['variant_sku'])) {
                    $v = ProductVariant::firstOrNew(['sku' => trim($row['variant_sku'])]);
                    $v->product_id = $product->id;
                    $v->is_active = true;
                    $isNewV = ! $v->exists;
                    if ($isNewV) { $v->stock = 0; $v->save(); }
                    $ids = [];
                    if (! empty($row['size']) && $sizeType) $ids[] = OptionValue::firstOrCreate(['option_type_id' => $sizeType->id, 'slug' => Str::slug($row['size'])], ['value' => $row['size']])->id;
                    if (! empty($row['color']) && $colorType) $ids[] = OptionValue::firstOrCreate(['option_type_id' => $colorType->id, 'slug' => Str::slug($row['color'])], ['value' => $row['color']])->id;
                    $v->save();
                    if ($ids) $v->optionValues()->sync($ids);
                    if (($row['stock'] ?? '') !== '') $this->inventory->setStock($v->id, max(0, (int) $row['stock']), 'import', auth()->id(), 'CSV import');
                }
            }
        });
        Admin::log('import', null, "Products CSV: {$created} created, {$updated} updated, {$skipped} skipped");

        return redirect()->route('admin.products.index')->with('status', "Import complete: {$created} created, {$updated} updated, {$skipped} skipped.");
    }

    public function template()
    {
        return response()->streamDownload(function () {
            $o = fopen('php://output', 'w');
            fputcsv($o, ['product_sku', 'name', 'category', 'gender', 'status', 'price', 'sale_price', 'variant_sku', 'size', 'color', 'stock']);
            fputcsv($o, ['ZR-SNK-100', 'ZAARI Example Sneaker', 'Sneakers', 'men', 'draft', 8900, '', 'ZR-SNK-100-BLK-41', '41', 'Black', 5]);
            fputcsv($o, ['ZR-SNK-100', 'ZAARI Example Sneaker', 'Sneakers', 'men', 'draft', 8900, '', 'ZR-SNK-100-BLK-42', '42', 'Black', 8]);
            fclose($o);
        }, 'zaari-import-template.csv', ['Content-Type' => 'text/csv']);
    }
}
