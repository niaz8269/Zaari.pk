<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Collection;
use App\Models\HomepageSection;
use App\Models\OptionType;
use App\Models\OptionValue;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\Testimonial;
use App\Services\ShippingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ShopController extends Controller
{
    public function __construct(protected \App\Services\SearchService $search) {}

    /** Eager loads everything a product card needs. */
    protected function cardQuery()
    {
        return Product::active()->with(['images', 'variants' => fn ($q) => $q->where('is_active', true), 'variants.optionValues.type', 'category']);
    }

    public function home()
    {
        $sections = HomepageSection::where('is_active', true)->orderBy('position')->get();
        $hero = Banner::where('placement', 'hero')->live()->get();
        $promos = Banner::where('placement', 'promo')->live()->get();
        $collections = Collection::where('is_active', true)->where('is_featured', true)->orderBy('position')->limit(4)->withCount(['products' => fn ($q) => $q->where('status', 'active')])->get();
        $megaCategories = Cache::get('home.cats') ?: Category::whereNull('parent_id')->where('is_active', true)->orderBy('position')->get();
        $testimonials = Testimonial::where('is_active', true)->latest()->limit(6)->get();

        $productSets = [];
        foreach ($sections->where('type', 'products') as $s) {
            $limit = (int) ($s->config['limit'] ?? 8);
            $q = $this->cardQuery();
            match ($s->config['source'] ?? 'new') {
                'best_sellers' => $q->where('is_best_seller', true)->orderByDesc('sold_count'),
                'featured' => $q->where('is_featured', true)->latest('published_at'),
                'trending' => $q->where('is_trending', true)->latest('published_at'),
                'sale' => $q->whereNotNull('sale_price')->whereColumn('sale_price', '<', 'price'),
                default => $q->latest('published_at'),
            };
            $productSets[$s->id] = $q->limit($limit)->get();
        }

        $showroomStats = \App\Support\Showroom::enabled() ? app(\App\Services\ShowroomService::class)->stats() : null;

        return view('shop.home', compact('sections', 'hero', 'promos', 'collections', 'megaCategories', 'testimonials', 'productSets', 'showroomStats'));
    }

    public function shop(Request $request)
    {
        return $this->listing($request, $this->cardQuery(), 'Shop all', null, 'All footwear');
    }

    public function category(Request $request, Category $category)
    {
        abort_unless($category->is_active, 404);
        $q = $this->cardQuery()->whereIn('category_id', $category->descendantIds());

        return $this->listing($request, $q, $category->name, $category, $category->description);
    }

    /** Brand landing page: real in-stock products only; thin brands (fewer than Brands::MIN_INDEXED) stay out of search results. */
    public function brand(Request $request, string $slug)
    {
        $brand = \App\Support\Brands::find($slug);
        abort_unless($brand, 404);
        if (\Illuminate\Support\Str::slug($slug) !== $slug) {
            return redirect()->route('brand.show', \Illuminate\Support\Str::slug($slug), 301);
        }
        $q = $this->cardQuery()->whereIn('brand', $brand['names']);

        return $this->listing($request, $q, $brand['name'], null, 'Footwear by '.$brand['name'].', available now at ZAARI.')
            ->with('seoNoindex', $brand['count'] < \App\Support\Brands::MIN_INDEXED);
    }

    public function collections()
    {
        $collections = Collection::where('is_active', true)->orderBy('position')->withCount(['products' => fn ($q) => $q->where('status', 'active')])->get();

        return view('shop.collections', compact('collections'));
    }

    public function collection(Request $request, Collection $collection)
    {
        abort_unless($collection->is_active, 404);
        $q = $this->cardQuery()->whereHas('collections', fn ($c) => $c->where('collections.id', $collection->id));

        return $this->listing($request, $q, $collection->name, null, $collection->description, $collection);
    }

    public function search(Request $request)
    {
        $term = trim((string) $request->query('q'));
        $q = $this->cardQuery();
        $corrected = null;
        $title = 'Search';
        if ($term !== '') {
            $this->search->applySearch($q, $term);
            // Nothing found: try the closest spelling of the words we know (typos), unless the customer insisted on their own.
            if (! $request->boolean('exact') && ! (clone $q)->exists() && ($fix = $this->search->correctTerm($term))) {
                $q = $this->cardQuery();
                $this->search->applySearch($q, $fix);
                $corrected = $fix;
            }
            if (! $request->query('sort')) $this->search->orderByRelevance($q, $corrected ?? $term);
            $title = 'Results for “'.($corrected ?? $term).'”';
        } else {
            $q->whereRaw('1=0');
        }
        view()->share('searchCorrected', $corrected);

        return $this->listing($request, $q, $title, null, null, null, $term);
    }

    public function suggest(Request $request)
    {
        $term = trim((string) $request->query('q'));
        if (mb_strlen($term) < 2) {
            return response()->json(['results' => [], 'popular' => Cache::remember('popular_searches', 600, fn () => Product::active()->where('is_best_seller', true)->orderByDesc('sold_count')->limit(5)->pluck('name')->all())]);
        }
        $q = $this->cardQuery();
        $this->search->applySearch($q, $term);
        $corrected = null;
        if (! (clone $q)->exists() && ($fix = $this->search->correctTerm($term))) {
            $q = $this->cardQuery();
            $this->search->applySearch($q, $fix);
            $corrected = $fix;
        }
        $this->search->orderByRelevance($q, $corrected ?? $term);
        $results = $q->limit(8)->get()->map(fn (Product $p) => [
            'name' => $p->name,
            'url' => route('product.show', $p->slug),
            'image' => $p->primary_image_url,
            'category' => $p->category?->name,
            'price' => pkr($p->current_price),
        ]);

        return response()->json(['results' => $results, 'corrected' => $corrected]);
    }

    protected function listing(Request $request, $q, string $title, ?Category $category = null, ?string $intro = null, ?Collection $collection = null, ?string $term = null)
    {
        $facetBase = clone $q;

        // ---- Filters ----
        if ($category === null && ($cid = (int) $request->query('category'))) {
            $catIds = Category::where('id', $cid)->orWhere('parent_id', $cid)->pluck('id');
            $q->whereIn('category_id', $catIds);
        }
        if ($g = $request->query('gender')) {
            $q->where('gender', $g);
        }
        if ($request->boolean('sale')) {
            $q->whereNotNull('sale_price')->whereColumn('sale_price', '<', 'price');
        }
        if ($min = (int) $request->query('min')) {
            $q->whereRaw('coalesce(sale_price, price) >= ?', [$min]);
        }
        if ($max = (int) $request->query('max')) {
            $q->whereRaw('coalesce(sale_price, price) <= ?', [$max]);
        }
        $sizes = array_filter((array) $request->query('size'));
        $colors = array_filter((array) $request->query('color'));
        $materials = array_filter((array) $request->query('material'));
        if ($sizes || $colors || $materials || $request->boolean('in_stock')) {
            $q->whereHas('variants', function ($v) use ($sizes, $colors, $materials, $request) {
                $v->where('is_active', true);
                if ($request->boolean('in_stock') || $sizes) $v->where('stock', '>', 0);
                foreach ([$sizes, $colors, $materials] as $set) {
                    if ($set) $v->whereHas('optionValues', fn ($o) => $o->whereIn('option_values.slug', $set)->whereIn('option_type_id', function ($sub) use ($set, $sizes, $colors) {
                        $sub->select('id')->from('option_types')->where('slug', $set === $sizes ? 'size' : ($set === $colors ? 'color' : 'material'));
                    }));
                }
            });
        }

        // ---- Sorting ----
        match ($request->query('sort', 'newest')) {
            'price_asc' => $q->orderByRaw('coalesce(sale_price, price) asc'),
            'price_desc' => $q->orderByRaw('coalesce(sale_price, price) desc'),
            'popular' => $q->orderByDesc('sold_count')->orderByDesc('id'),
            'name' => $q->orderBy('name'),
            default => $q->orderByDesc('published_at')->orderByDesc('id'),
        };

        $products = $q->paginate(12)->withQueryString();

        // ---- Facets (computed from the unfiltered scope) ----
        $ids = (clone $facetBase)->pluck('products.id');
        $facets = Cache::remember('facets2.'.md5($ids->implode(',')), 300, function () use ($ids) {
            $vals = OptionValue::query()
                ->join('option_value_product_variant as ov', 'ov.option_value_id', '=', 'option_values.id')
                ->join('product_variants as pv', 'pv.id', '=', 'ov.product_variant_id')
                ->join('option_types as ot', 'ot.id', '=', 'option_values.option_type_id')
                ->whereIn('pv.product_id', $ids)->where('pv.is_active', true)->whereIn('ot.slug', ['size', 'color', 'material'])
                ->select('option_values.slug', 'option_values.value', 'option_values.hex', 'option_values.position', 'ot.slug as type')
                ->distinct()->orderBy('option_values.position')->get()
                ->map(fn ($v) => ['slug' => $v->slug, 'value' => $v->value, 'hex' => $v->hex, 'type' => $v->type]); // plain arrays: safe to cache
            $range = DB::table('products')->whereIn('id', $ids)->selectRaw('min(coalesce(sale_price, price)) lo, max(coalesce(sale_price, price)) hi')->first();

            return [
                'sizes' => $vals->where('type', 'size')->values()->all(),
                'colors' => $vals->where('type', 'color')->values()->all(),
                'materials' => $vals->where('type', 'material')->values()->all(),
                'lo' => (int) ($range->lo ?? 0),
                'hi' => (int) ($range->hi ?? 0),
            ];
        });

        foreach (['sizes', 'colors', 'materials'] as $k) $facets[$k] = array_map(fn ($r) => (object) $r, $facets[$k]);

        $subcategories = $category ? $category->children : collect();
        $breadcrumbs = collect([['Home', route('home')]]);
        if ($category?->parent) $breadcrumbs->push([$category->parent->name, route('category.show', $category->parent->slug)]);
        if ($category) $breadcrumbs->push([$category->name, null]);
        elseif ($collection) { $breadcrumbs->push(['Collections', route('collections.index')]); $breadcrumbs->push([$collection->name, null]); }
        else $breadcrumbs->push([$title, null]);

        $categories = Cache::remember('filter.categories', 300, fn () => Category::with('parent')->where('is_active', true)->get()
            ->mapWithKeys(fn ($c) => [$c->id => ($c->parent ? $c->parent->name.' › ' : '').$c->name])->sort()->all());

        $view = view('shop.index', compact('categories', 'products', 'title', 'intro', 'category', 'collection', 'facets', 'subcategories', 'breadcrumbs', 'term'));

        return $view;
    }

    public function product(Product $product)
    {
        abort_unless($product->status === 'active', 404);
        $product->load(['images', 'category.parent', 'sizeGuide', 'variants' => fn ($v) => $v->where('is_active', true), 'variants.optionValues.type', 'approvedReviews']);
        $product->variants->each->setRelation('product', $product); // avoids one products query per variant
        $product->increment('view_count');

        // Recently viewed (session)
        $recent = collect(session('recent', []))->reject(fn ($id) => $id === $product->id)->prepend($product->id)->take(10)->values()->all();
        session(['recent' => $recent]);
        $recentProducts = $this->cardQuery()->whereIn('id', collect($recent)->slice(1))->limit(4)->get();

        $related = $this->cardQuery()->where('id', '!=', $product->id)
            ->where(fn ($w) => $w->where('category_id', $product->category_id)->orWhere('gender', $product->gender))
            ->orderByRaw('category_id = ? desc', [$product->category_id ?? 0])->orderByDesc('sold_count')->limit(4)->get();

        $shipping = app(ShippingService::class);
        $quote = $shipping->quote(null, null, $product->current_price);
        $sizeGuide = $product->sizeGuide ?? $product->category?->sizeGuide;
        $canReview = auth()->check() && \App\Models\OrderItem::where('product_id', $product->id)
            ->whereHas('order', fn ($o) => $o->where('user_id', auth()->id())->where('status', 'delivered'))->exists();

        $crumbs = collect([['Home', route('home')]]);
        if ($product->category?->parent) $crumbs->push([$product->category->parent->name, route('category.show', $product->category->parent->slug)]);
        if ($product->category) $crumbs->push([$product->category->name, route('category.show', $product->category->slug)]);
        $crumbs->push([$product->name, null]);

        $buy = $this->buyConfig($product);
        $retDays = (int) Setting::get('return_window_days', 7);

        return view('shop.product', compact('product', 'related', 'recentProducts', 'quote', 'sizeGuide', 'canReview', 'crumbs', 'buy', 'retDays'));
    }

    /** Everything the buy box and gallery need, built only from real variants and images. */
    protected function buyConfig(Product $product): array
    {
        $colors = collect();
        $variants = $product->variants->map(function ($v) use ($colors) {
            $color = $v->option('color');
            $size = $v->option('size');
            if ($color && ! $colors->has($color->id)) {
                $colors->put($color->id, ['id' => $color->id, 'name' => $color->value, 'hex' => $color->hex ?: '#cccccc', 'pos' => (int) $color->position]);
            }

            return [
                'id' => $v->id,
                'size' => $size?->value ?? 'One size',
                'size_pos' => (int) ($size?->position ?? 0),
                'color_id' => $color?->id,
                'stock' => (int) $v->stock,
                'low' => $v->isLow(),
                'price' => (int) $v->current_price,
                'original' => (int) $v->base_price,
            ];
        })->values();

        return [
            'item' => \App\Support\Analytics::item($product),
            'variants' => $variants,
            'colors' => $colors->sortBy('pos')->values(),
            'price' => (int) $product->current_price,
            'original' => (int) $product->price,
            'specs' => $product->specs ?? [],
            'images' => $product->images->map(fn ($i) => [
                'url' => \App\Support\Media::url($i->path),
                'srcset' => \App\Support\Media::srcset($i->path),
                'thumb' => \App\Support\Media::small($i->path, 160),
                'alt' => $i->alt ?: $product->name,
                'color_id' => $i->color_value_id,
            ])->values(),
        ];
    }

    public function quick(Product $product)
    {
        abort_unless($product->status === 'active', 404);
        $product->load(['images', 'variants' => fn ($v) => $v->where('is_active', true), 'variants.optionValues.type']);
        $product->variants->each->setRelation('product', $product); // avoids one products query per variant
        $sizeGuide = $product->sizeGuide ?? $product->category?->sizeGuide;

        return view('shop.quick', ['product' => $product, 'buy' => $this->buyConfig($product), 'sizeGuide' => $sizeGuide]);
    }
}
