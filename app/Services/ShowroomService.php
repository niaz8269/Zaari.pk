<?php

namespace App\Services;

use App\Models\Product;
use App\Support\Media;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/** Turns department rules into real products, and describes them for the virtual store. Nothing here is hard-coded stock. */
class ShowroomService
{
    public const CACHE_KEY = 'showroom.data.v1';

    /** Products that can be shown: active, not deleted, with at least one active variant in stock. */
    protected function base(): Builder
    {
        return Product::query()->active()->whereHas('variants', fn ($v) => $v->where('is_active', true)->where('stock', '>', 0));
    }

    protected function like(string $s): string
    {
        return '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtolower($s)).'%';
    }

    /** Products for one department, best first. */
    public function productsFor(array $dept, ?int $limit = null): \Illuminate\Support\Collection
    {
        $limit ??= (int) config('showroom.slots_per_department');
        $rule = $dept['rule'] ?? [];
        $q = $this->base()->with(['images', 'category', 'variants' => fn ($v) => $v->where('is_active', true), 'variants.optionValues.type']);

        switch ($rule['type'] ?? '') {
            case 'newest':
                $q->where('published_at', '>=', now()->subDays((int) ($rule['days'] ?? 45)))->orderByDesc('published_at')->orderByDesc('id');
                break;
            case 'premium':
                $q->where(fn ($w) => $w->where('is_featured', true)->orWhereJsonContains('badges', 'Grade A'))->orderByDesc('price')->orderByDesc('id');
                break;
            case 'brand':
                $q->whereRaw('lower(brand) = ?', [mb_strtolower((string) ($rule['brand'] ?? ''))])->orderByDesc('published_at')->orderByDesc('id');
                break;
            case 'keywords':
                $words = array_filter((array) ($rule['words'] ?? []));
                if (! $words) return collect();
                $q->where(function ($w) use ($words) {
                    foreach ($words as $word) {
                        $like = $this->like($word);
                        $w->orWhereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(specs) like ?', [$like])
                          ->orWhereHas('category', fn ($c) => $c->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(slug) like ?', [$like]))
                          ->orWhereHas('categories', fn ($c) => $c->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(slug) like ?', [$like]));
                    }
                })->orderByDesc('published_at')->orderByDesc('id');
                break;
            case 'sale':
                $q->whereNotNull('sale_price')->whereColumn('sale_price', '<', 'price')
                  ->where(fn ($w) => $w->whereNull('sale_starts_at')->orWhere('sale_starts_at', '<=', now()))
                  ->where(fn ($w) => $w->whereNull('sale_ends_at')->orWhere('sale_ends_at', '>=', now()))
                  ->orderByRaw('(price - sale_price) desc')->orderByDesc('id');
                break;
            default:
                return collect();
        }

        return $q->limit($limit)->get();
    }

    /** How one product is described to the 3D store. Public information only: no costs, no internal notes. */
    public function describe(Product $p): array
    {
        $grade = null; $preowned = false;
        foreach ((array) $p->badges as $b) {
            if (preg_match('/^Grade ([A-D])$/', (string) $b, $m)) $grade = $m[1];
            if ($b === 'Pre-owned') $preowned = true;
        }
        $sizes = $p->variants->where('is_active', true)->map(function ($v) {
            $s = $v->option('size'); $c = $v->option('color');

            return ['variant' => $v->id, 'size' => $s?->value ?? 'One size', 'pos' => (int) ($s?->position ?? 0), 'color' => $c?->value, 'color_hex' => $c?->hex, 'stock' => (int) $v->stock, 'price' => (int) $v->current_price];
        })->sortBy('pos')->values()->all();

        return [
            'id' => $p->id, 'slug' => $p->slug, 'sku' => $p->sku, 'name' => $p->name, 'brand' => $p->brand,
            'price' => (int) $p->current_price, 'original' => $p->onSale() ? (int) $p->price : null, 'on_sale' => $p->onSale(),
            'grade' => $grade, 'grade_label' => $grade ? (config('zaari.procurement.grades')[$grade] ?? null) : null, 'preowned' => $preowned,
            'sizes' => $sizes, 'in_stock' => collect($sizes)->sum('stock') > 0, 'units' => (int) collect($sizes)->sum('stock'),
            'images' => $p->images->take(6)->map(fn ($i) => ['url' => Media::url($i->path), 'alt' => $i->alt ?: $p->name])->values()->all(),
            'url' => route('product.show', $p->slug),
        ];
    }

    /** Departments with their products. Empty departments are left out. Cached briefly; live stock comes from availability(). */
    public function payload(): array
    {
        return Cache::remember(self::CACHE_KEY, (int) config('showroom.cache_seconds'), function () {
            $out = [];
            foreach (config('showroom.departments') as $dept) {
                $products = $this->productsFor($dept);
                if ($products->isEmpty()) continue;
                $out[] = ['key' => $dept['key'], 'title' => $dept['title'], 'tagline' => $dept['tagline'], 'accent' => $dept['accent'], 'link' => $dept['link'], 'products' => $products->map(fn ($p) => $this->describe($p))->all()];
            }

            return ['departments' => $out, 'generated_at' => now()->toIso8601String()];
        });
    }

    /** Live state for the products on screen. Never cached. A product that is hidden, deleted or sold out reports as unavailable. */
    public function availability(array $ids, ?int $userId = null): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $found = Product::query()->active()->whereIn('id', $ids)->with(['variants' => fn ($v) => $v->where('is_active', true), 'variants.optionValues.type'])->get()->keyBy('id');
        $wished = $userId ? \App\Models\Wishlist::where('user_id', $userId)->whereIn('product_id', $ids)->pluck('product_id')->all() : [];
        $out = [];
        foreach ($ids as $id) {
            $p = $found->get($id);
            if (! $p) { $out[] = ['id' => $id, 'available' => false, 'units' => 0, 'sizes' => [], 'wishlisted' => in_array($id, $wished, true)]; continue; }
            $d = $this->describe($p);
            $out[] = ['id' => $id, 'available' => $d['in_stock'], 'units' => $d['units'], 'price' => $d['price'], 'original' => $d['original'], 'sizes' => $d['sizes'], 'wishlisted' => in_array($id, $wished, true)];
        }

        return $out;
    }
}
