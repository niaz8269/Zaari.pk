<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\Pair;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Which leads would want this product? A lead matches when:
 *  - their UK size is one of the in-stock sizes (converted through the UK/EU table),
 *  - and nothing they stated contradicts the product: gender, budget band, brand, category.
 * A preference they did not state (or "no preference" / "any") never blocks a match.
 * Interest only: a match is not a sale, and marketing still needs consent (see reach()).
 */
class LeadMatchingService
{
    /** What the product looks like to the matcher. */
    public function profile(Product $product): array
    {
        $product->loadMissing(['category.parent.parent', 'categories.parent', 'variants.optionValues.type']);
        $pair = Pair::where('product_id', $product->id)->first();
        $inStock = $product->variants->where('is_active', true)->filter(fn ($v) => $v->stock > 0);

        // Sizes (UK) of in-stock variants
        $eu = array_flip(config('leads.uk_to_eu'));   // EU => UK
        $uk = [];
        foreach ($inStock as $v) {
            $size = $v->optionValues->first(fn ($o) => $o->type?->slug === 'size')?->value;
            if ($pair && $pair->size_system === 'UK' && $size && in_array($size, config('leads.uk_sizes'), true)) { $uk[] = $size; continue; }
            if ($pair && $pair->size_system === 'US') continue;                       // US sizing is ambiguous between men and women: never guess
            if ($size !== null && ctype_digit((string) $size) && isset($eu[(int) $size])) $uk[] = (string) $eu[(int) $size];
        }

        // Brand
        $slug = Str::slug((string) $product->brand);
        $brand = array_key_exists($slug, config('leads.brands')) && $slug !== 'other' ? $slug : null;

        // Categories
        // The admin form stores one main category (category_id); older data may also use the many-to-many list. Parents count too ("Men" > "Sneakers").
        $cats = [];
        $nodes = collect([$product->category])->merge($product->categories)->filter();
        foreach ($nodes as $c) {
            for ($depth = 0; $c && $depth < 4; $depth++, $c = $c->parent) {
                $hay = Str::lower($c->name.' '.$c->slug);
                foreach (config('leads.category_keywords') as $key => $words) foreach ($words as $w) if (str_contains($hay, $w)) { $cats[] = $key; break; }
            }
        }
        if ($pair?->shoe_type) $cats = array_merge($cats, config("leads.shoe_type_categories.{$pair->shoe_type}", []));

        $gender = in_array($product->gender, ['men', 'women'], true) ? $product->gender : null;
        $price = (int) ($product->sale_price ?: $product->price);
        $bands = collect(config('leads.budgets'))->filter(fn ($b) => $b['min'] === null || ($price >= $b['min'] && ($b['max'] === null || $price <= $b['max'])))->keys()->all();

        return ['sizes_uk' => array_values(array_unique($uk)), 'brand' => $brand, 'brand_text' => $product->brand, 'categories' => array_values(array_unique($cats)), 'gender' => $gender, 'price' => $price, 'bands' => $bands];
    }

    /** Leads that match the product. */
    public function query(Product $product, ?array $profile = null): Builder
    {
        $p = $profile ?? $this->profile($product);
        $q = Lead::query()->whereNotIn('status', config('leads.match_excluded_statuses'));

        $q->whereIn('size_uk', $p['sizes_uk'] ?: ['-']);
        if ($p['gender']) $q->where(fn ($w) => $w->whereNull('gender')->orWhereIn('gender', [$p['gender'], 'both']));
        $q->where(fn ($w) => $w->whereNull('budget_band')->orWhereIn('budget_band', $p['bands'] ?: ['-']));
        $q->where(function ($w) use ($p) {
            $w->whereDoesntHave('brands', fn ($b) => $b->where('key', '!=', 'other'));        // no brand preference
            if ($p['brand']) $w->orWhereHas('brands', fn ($b) => $b->where('key', $p['brand']));
        });
        $q->where(fn ($w) => $w->whereDoesntHave('categories')->orWhereHas('categories', fn ($c) => $c->whereIn('key', array_merge(['any'], $p['categories']))));

        return $q;
    }

    /** Only these may be sent promotional messages. Everyone else can only be contacted manually about their own enquiry. */
    public function reach(Builder $matches): Builder
    {
        return (clone $matches)->where('marketing_consent', true)->whereNull('opted_out_at');
    }

    public function counts(Product $product): array
    {
        $p = $this->profile($product);
        $matches = $this->query($product, $p);
        $total = (clone $matches)->count();

        return [
            'profile' => $p, 'total' => $total, 'marketing' => $this->reach($matches)->count(),
            'same_size' => Lead::whereNotIn('status', config('leads.match_excluded_statuses'))->whereIn('size_uk', $p['sizes_uk'] ?: ['-'])->count(),
            'no_sizes' => $p['sizes_uk'] === [],
        ];
    }
}
