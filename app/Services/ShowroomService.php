<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ShowroomSection;
use App\Models\Wishlist;
use App\Support\Media;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Turns department definitions (managed in the admin) into real products, and describes them for the virtual store.
 * A department is filled by hand-picked products first, then by its rule. Nothing here is hard-coded stock.
 */
class ShowroomService
{
    public const CACHE_KEY = 'showroom.data.v2';

    /** Call after any admin change so visitors see it straight away. */
    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** Products that can be shown: active, not deleted, with at least one active variant in stock. */
    protected function base(): Builder
    {
        return Product::query()->active()->whereHas('variants', fn ($v) => $v->where('is_active', true)->where('stock', '>', 0));
    }

    protected function like(string $s): string
    {
        return '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtolower($s)).'%';
    }

    protected function eager(Builder $q): Builder
    {
        return $q->with(['images', 'category', 'showroomModel', 'variants' => fn ($v) => $v->where('is_active', true), 'variants.optionValues.type']);
    }

    /** Active departments in display order: from the admin, or the defaults in config when none have been created. */
    public function sections(bool $preview = false): Collection
    {
        $rows = ShowroomSection::query()->when(! $preview, fn ($q) => $q->where('is_active', true))->orderBy('position')->orderBy('id')->with('products:id')->get();
        if ($rows->isNotEmpty() || ShowroomSection::query()->exists()) {
            return $rows->map(fn ($s) => ['key' => $s->key, 'title' => $s->title, 'tagline' => (string) $s->tagline, 'accent' => $s->accent ?: '#C9A24A', 'link' => $s->link ?: '/shop', 'layout' => array_key_exists((string) $s->layout, ShowroomSection::LAYOUTS) ? $s->layout : 'standard', 'draft' => ! $s->is_active, 'kind' => $s->kind, 'rule' => $s->rule ?? [],
                'slots' => max(1, min(13, (int) $s->slot_limit)), 'pinned' => $s->products->pluck('id')->all()]);
        }

        return collect(config('showroom.departments'))->map(fn ($d) => ['key' => $d['key'], 'title' => $d['title'], 'tagline' => $d['tagline'] ?? '', 'accent' => $d['accent'] ?? '#C9A24A', 'link' => $d['link'] ?? '/shop', 'kind' => 'rules', 'layout' => 'standard', 'draft' => false, 'rule' => $d['rule'] ?? [], 'slots' => (int) config('showroom.slots_per_department'), 'pinned' => []]);
    }

    protected function applyRule(Builder $q, array $rule): ?Builder
    {
        switch ($rule['type'] ?? '') {
            case 'newest':
                return $q->where('published_at', '>=', now()->subDays((int) ($rule['days'] ?? 45)))->orderByDesc('published_at')->orderByDesc('id');
            case 'premium':
                return $q->where(fn ($w) => $w->where('is_featured', true)->orWhereJsonContains('badges', 'Grade A'))->orderByDesc('price')->orderByDesc('id');
            case 'brand':
                return $q->whereRaw('lower(brand) = ?', [mb_strtolower((string) ($rule['brand'] ?? ''))])->orderByDesc('published_at')->orderByDesc('id');
            case 'keywords':
                $words = array_filter((array) ($rule['words'] ?? []));
                if (! $words) return null;

                return $q->where(function ($w) use ($words) {
                    foreach ($words as $word) {
                        $like = $this->like($word);
                        $w->orWhereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(specs) like ?', [$like])
                          ->orWhereHas('category', fn ($c) => $c->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(slug) like ?', [$like]))
                          ->orWhereHas('categories', fn ($c) => $c->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(slug) like ?', [$like]));
                    }
                })->orderByDesc('published_at')->orderByDesc('id');
            case 'sale':
                return $q->whereNotNull('sale_price')->whereColumn('sale_price', '<', 'price')
                    ->where(fn ($w) => $w->whereNull('sale_starts_at')->orWhere('sale_starts_at', '<=', now()))
                    ->where(fn ($w) => $w->whereNull('sale_ends_at')->orWhere('sale_ends_at', '>=', now()))
                    ->orderByRaw('(price - sale_price) desc')->orderByDesc('id');
        }

        return null;
    }

    /** Products for one department: hand-picked first (in the order set in the admin), then the rule fills the rest. */
    public function productsFor(array $dept, ?int $limit = null): Collection
    {
        $limit ??= (int) ($dept['slots'] ?? config('showroom.slots_per_department'));
        $kind = $dept['kind'] ?? 'rules';
        $picked = collect();
        if ($kind !== 'rules' && ! empty($dept['pinned'])) {
            $found = $this->eager($this->base())->whereIn('id', $dept['pinned'])->get()->keyBy('id');
            $picked = collect($dept['pinned'])->map(fn ($id) => $found->get($id))->filter()->values();           // unavailable picks are skipped, order kept
        }
        $out = $picked->take($limit);
        if ($kind !== 'manual' && $out->count() < $limit) {
            $q = $this->applyRule($this->eager($this->base()), $dept['rule'] ?? []);
            if ($q) {
                if ($out->isNotEmpty()) $q->whereNotIn('id', $out->pluck('id'));
                $out = $out->concat($q->limit($limit - $out->count())->get());
            }
        }

        return $out->values();
    }

    /** How one product is described to the 3D store. Public information only: no costs, no internal notes. */
    public function describe(Product $p): array
    {
        $grade = null; $preowned = false;
        foreach ((array) $p->badges as $b) {
            if (preg_match('/^Grade ([A-D])$/', (string) $b, $m)) $grade = $m[1];
            if ($b === 'Pre-owned') $preowned = true;
        }
        $p->variants->each(fn ($v) => $v->setRelation('product', $p));     // price lookups must not query again
        $sizes = $p->variants->where('is_active', true)->map(function ($v) {
            $s = $v->option('size'); $c = $v->option('color');

            return ['variant' => $v->id, 'size' => $s?->value ?? 'One size', 'pos' => (int) ($s?->position ?? 0), 'color' => $c?->value, 'color_hex' => $c?->hex, 'stock' => (int) $v->stock, 'price' => (int) $v->current_price];
        })->sortBy('pos')->values()->all();
        $m = $p->relationLoaded('showroomModel') ? $p->showroomModel : $p->showroomModel()->first();

        return [
            'id' => $p->id, 'slug' => $p->slug, 'sku' => $p->sku, 'name' => $p->name, 'brand' => $p->brand,
            'price' => (int) $p->current_price, 'original' => $p->onSale() ? (int) $p->price : null, 'on_sale' => $p->onSale(),
            'grade' => $grade, 'grade_label' => $grade ? (config('zaari.procurement.grades')[$grade] ?? null) : null, 'preowned' => $preowned,
            'sizes' => $sizes, 'in_stock' => collect($sizes)->sum('stock') > 0, 'units' => (int) collect($sizes)->sum('stock'),
            'images' => $p->images->take(6)->map(fn ($i) => ['url' => Media::url($i->path), 'alt' => $i->alt ?: $p->name])->values()->all(),
            'model' => ($m && $m->is_active) ? ['url' => $m->url, 'hotspots' => collect($m->hotspots ?? [])->map(fn ($h) => ['label' => (string) ($h['label'] ?? ''), 'x' => (float) ($h['x'] ?? 0), 'y' => (float) ($h['y'] ?? 0), 'z' => (float) ($h['z'] ?? 0)])->values()->all()] : null,
            'url' => route('product.show', $p->slug),
        ];
    }

    /** Real totals for the landing pages: departments, distinct styles on display and pairs in stock. */
    public function stats(): array
    {
        $depts = collect($this->payload()['departments']);
        $products = $depts->pluck('products')->flatten(1)->unique('id');

        return ['departments' => $depts->count(), 'styles' => $products->count(), 'pairs' => (int) $products->sum('units')];
    }

    /** Departments with their products. Empty departments are left out. Cached briefly; live stock comes from availability(). */
    public function payload(bool $preview = false): array
    {
        $build = function () use ($preview) {
            $out = [];
            foreach ($this->sections($preview) as $dept) {
                $products = $this->productsFor($dept);
                if ($products->isEmpty()) continue;
                $out[] = ['key' => $dept['key'], 'title' => $dept['title'], 'tagline' => $dept['tagline'], 'accent' => $dept['accent'], 'link' => $dept['link'], 'layout' => $dept['layout'] ?? 'standard', 'draft' => (bool) ($dept['draft'] ?? false), 'products' => $products->map(fn ($p) => $this->describe($p))->all()];
            }

            return ['departments' => $out, 'generated_at' => now()->toIso8601String()];
        };

        // A staff preview (which also shows departments that are switched off) is built fresh and never enters the public cache.
        return $preview ? $build() : Cache::remember(self::CACHE_KEY, (int) config('showroom.cache_seconds'), $build);
    }

    /** Live state for the products on screen. Never cached. A product that is hidden, deleted or sold out reports as unavailable. */
    public function availability(array $ids, ?int $userId = null): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $found = Product::query()->active()->whereIn('id', $ids)->with(['variants' => fn ($v) => $v->where('is_active', true), 'variants.optionValues.type'])->get()->keyBy('id');
        $wished = $userId ? Wishlist::where('user_id', $userId)->whereIn('product_id', $ids)->pluck('product_id')->all() : [];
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
