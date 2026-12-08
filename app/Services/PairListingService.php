<?php

namespace App\Services;

use App\Models\OptionType;
use App\Models\OptionValue;
use App\Models\Pair;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Support\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Publishes an approved pair to the storefront as a one-of-one product (one variant, stock 1), so the existing cart,
 * checkout, search and locked stock handling do the selling. The pair stays the source of truth.
 */
class PairListingService
{
    public function __construct(protected InventoryService $inventory, protected PairService $pairs) {}

    /** What still stands between this pair and the shop. Empty = it can be published. @return string[] */
    public function blockers(Pair $pair): array
    {
        $b = [];
        if ($pair->status !== 'sellable') $b[] = 'Only a sellable pair can be published (this one is '.str_replace('_', ' ', $pair->status).').';
        if (! $pair->selling_price) $b[] = 'Set a selling price.';
        if (blank($pair->grade)) $b[] = 'Set the condition grade.';
        if (blank($pair->size)) $b[] = 'Set the size.';
        if (! $pair->photos()->exists()) $b[] = 'Add at least one real photograph.';
        if (! $pair->costEntries()->where('kind', 'acquisition')->whereNull('voided_at')->exists()) $b[] = 'Allocate the lot cost first, so the pair has a known cost.';
        if ($pair->purchase && in_array($pair->purchase->status, ['cancelled'], true)) $b[] = 'The lot is cancelled.';

        return $b;
    }

    public function publish(Pair $pair, ?int $userId): Pair
    {
        return DB::transaction(function () use ($pair, $userId) {
            $pair = Pair::whereKey($pair->id)->lockForUpdate()->with(['purchase', 'photos'])->firstOrFail();
            if ($b = $this->blockers($pair)) throw ValidationException::withMessages(['publish' => $pair->sku.': '.implode(' ', $b)]);

            $product = $pair->product_id ? Product::withTrashed()->find($pair->product_id) : null;
            $product ??= new Product();
            if ($product->trashed()) $product->restore();
            $this->fill($product, $pair);
            $product->status = 'active';
            $product->published_at = now();
            $product->save();

            $variant = $pair->product_variant_id ? ProductVariant::whereKey($pair->product_variant_id)->lockForUpdate()->first() : null;
            $variant ??= new ProductVariant(['product_id' => $product->id, 'sku' => $pair->sku, 'stock' => 0, 'low_stock_threshold' => 0]);
            $variant->fill(['product_id' => $product->id, 'is_active' => true])->save();
            $this->options($variant, $pair);
            $this->images($product, $pair);

            if ($variant->stock < 1) $this->inventory->adjust($variant->id, 1 - $variant->stock, 'listing', $pair->sku, $userId, 'Published to the storefront');
            $pair->update(['product_id' => $product->id, 'product_variant_id' => $variant->id, 'listed_at' => now()]);
            $this->pairs->transition($pair, 'listed', 'Published to the storefront', $userId, true);
            Admin::log('pair_published', $pair, $pair->sku.' at Rs. '.number_format($pair->selling_price));
            $this->forgetCaches();

            return $pair->fresh();
        });
    }

    /** Take a listed pair off sale. Refused if a customer has just ordered it (its single unit is gone). */
    public function unpublish(Pair $pair, ?int $userId): Pair
    {
        return DB::transaction(function () use ($pair, $userId) {
            $pair = Pair::whereKey($pair->id)->lockForUpdate()->firstOrFail();
            if ($pair->status !== 'listed') throw ValidationException::withMessages(['publish' => $pair->sku.': only a listed pair can be taken off sale (it is '.str_replace('_', ' ', $pair->status).').']);
            $variant = ProductVariant::whereKey($pair->product_variant_id)->lockForUpdate()->firstOrFail();
            if ($variant->stock < 1) throw ValidationException::withMessages(['publish' => $pair->sku.': a customer is ordering this pair right now, so it cannot be taken off sale.']);

            $this->inventory->adjust($variant->id, -$variant->stock, 'unlisting', $pair->sku, $userId, 'Taken off the storefront');
            $variant->update(['is_active' => false]);
            Product::whereKey($pair->product_id)->update(['status' => 'draft']);
            $this->pairs->transition($pair, 'sellable', 'Taken off the storefront', $userId, true);
            Admin::log('pair_unpublished', $pair, $pair->sku);
            $this->forgetCaches();

            return $pair->fresh();
        });
    }

    /** Push the pair's current description, price and photographs to its (live) product. */
    public function sync(Pair $pair): void
    {
        if (! $pair->product_id || ! in_array($pair->status, ['listed'], true)) return;
        $pair->loadMissing('photos');
        DB::transaction(function () use ($pair) {
            $product = Product::find($pair->product_id);
            if (! $product) return;
            $this->fill($product, $pair);
            $product->save();
            if ($variant = ProductVariant::find($pair->product_variant_id)) $this->options($variant, $pair);
            $this->images($product, $pair);
        });
        $this->forgetCaches();
    }

    protected function fill(Product $product, Pair $pair): void
    {
        $grades = config('zaari.procurement.grades');
        $grade = $grades[$pair->grade] ?? $pair->grade;
        $name = $pair->display_name;
        $specs = array_filter(['Condition' => $grade, 'Size' => trim($pair->size.' '.$pair->size_system), 'Brand' => $pair->brand, 'Colour' => $pair->colour, 'Type' => config('zaari.procurement.shoe_types')[$pair->shoe_type] ?? null, 'SKU' => $pair->sku]);
        $html = '<p>Pre-owned, condition grade '.e($pair->grade).' ('.e(Str::after($grade, ': ')).'). This is the exact pair in the photographs.</p>';
        if (filled($pair->defects)) $html .= '<p><strong>Condition notes:</strong> '.e($pair->defects).'</p>';
        if (filled($pair->inspection_notes)) $html .= '<p>'.e($pair->inspection_notes).'</p>';
        $html .= '<p>Every pair is inspected and photographed individually. One pair, one buyer.</p>';

        if (! $product->exists) {
            $base = Str::slug($name.' '.$pair->sku) ?: Str::slug($pair->sku);
            $slug = $base;
            for ($i = 2; Product::withTrashed()->where('slug', $slug)->exists(); $i++) $slug = $base.'-'.$i;
            $product->slug = $slug;
            $product->sku = $pair->sku;
        }
        $product->fill([
            'name' => $name, 'brand' => $pair->brand, 'price' => (int) $pair->selling_price, 'sale_price' => null,
            'short_description' => mb_substr('Pre-owned, grade '.$pair->grade.'. '.(filled($pair->defects) ? $pair->defects : 'No major defects noted.'), 0, 480),
            'description' => $html, 'specs' => $specs, 'badges' => ['Pre-owned', 'Grade '.$pair->grade],
        ]);
    }

    protected function options(ProductVariant $variant, Pair $pair): void
    {
        $ids = [];
        $sizeType = OptionType::firstOrCreate(['slug' => 'size'], ['name' => 'Size', 'display' => 'button']);
        $ids[] = OptionValue::firstOrCreate(['option_type_id' => $sizeType->id, 'slug' => Str::slug($pair->size)], ['value' => $pair->size])->id;
        if (filled($pair->colour)) {
            $colourType = OptionType::firstOrCreate(['slug' => 'color'], ['name' => 'Colour', 'display' => 'swatch']);
            $ids[] = OptionValue::firstOrCreate(['option_type_id' => $colourType->id, 'slug' => Str::slug($pair->colour)], ['value' => $pair->colour])->id;
        }
        $variant->optionValues()->sync($ids);
    }

    protected function images(Product $product, Pair $pair): void
    {
        $colourId = filled($pair->colour) ? OptionValue::where('slug', Str::slug($pair->colour))->whereHas('type', fn ($t) => $t->where('slug', 'color'))->value('id') : null;
        ProductImage::where('product_id', $product->id)->delete();
        foreach ($pair->photos()->get() as $i => $photo) {
            ProductImage::create(['product_id' => $product->id, 'path' => $photo->path, 'alt' => $pair->display_name.' (photo '.($i + 1).')', 'position' => $i, 'color_value_id' => $colourId]);
        }
    }

    protected function forgetCaches(): void
    {
        \Illuminate\Support\Facades\Cache::forget('home.cats');
        \Illuminate\Support\Facades\Cache::forget('popular_searches');
        \Illuminate\Support\Facades\Cache::forget('search.vocab');
    }
}
