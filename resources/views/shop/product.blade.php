@extends('layouts.app')
@section('title', $product->meta_title ?: $product->name)
@section('description', $product->meta_description ?: \Illuminate\Support\Str::limit(strip_tags($product->short_description ?: $product->description), 155))
@section('og_type', 'product')
@section('og_image', $product->primary_image_url)
@include('partials.seo-model', ['m' => $product])
{{-- A sold pair keeps its page (so old links and customers still work) but leaves search results until it is back in stock. --}}
@unless($product->in_stock)@section('noindex', '1')@section('robots', 'noindex, follow')@endunless

@push('schema')
<script type="application/ld+json">{!! json_encode(array_filter([
    '@context' => 'https://schema.org', '@type' => 'Product',
    'name' => $product->name, 'sku' => $product->sku, 'description' => strip_tags($product->short_description ?: $product->description),
    'image' => $product->images->map(fn ($i) => \App\Support\Media::url($i->path))->all(),
    'brand' => ['@type' => 'Brand', 'name' => $product->brand ?: 'ZAARI'],
    'category' => $product->category?->name,
    'material' => $buy['specs']['Material'] ?? null,
    'offers' => ['@type' => 'AggregateOffer', 'url' => url()->current(), 'priceCurrency' => 'PKR',
        'lowPrice' => $product->variants->min(fn ($v) => $v->current_price) ?? $product->current_price,
        'highPrice' => $product->variants->max(fn ($v) => $v->current_price) ?? $product->current_price,
        'offerCount' => $product->variants->count(),
        'availability' => $product->in_stock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock', 'itemCondition' => \App\Models\Pair::where('product_id', $product->id)->exists() ? 'https://schema.org/UsedCondition' : 'https://schema.org/NewCondition'],
    'aggregateRating' => $product->rating_count > 0 ? ['@type' => 'AggregateRating', 'ratingValue' => $product->rating_avg, 'reviewCount' => $product->rating_count] : null,
]), JSON_UNESCAPED_SLASHES) !!}</script>
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $crumbs->values()->map(fn ($b, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $b[0], 'item' => $b[1] ?: url()->current()])->all()], JSON_UNESCAPED_SLASHES) !!}</script>
@endpush

@section('content')
@include('partials.zx', ['zx' => [['view_item', ['value' => (int) $product->current_price, 'items' => [\App\Support\Analytics::item($product)]]]]])
<div x-data="gallery(@js($buy['images']))" data-product @color-change="setColor($event.detail.id)" @keydown.escape.window="lightbox = false" @keydown.arrow-right.window="lightbox && next()" @keydown.arrow-left.window="lightbox && prev()">
<div class="container-z pt-6">
    @include('partials.breadcrumbs', ['crumbs' => $crumbs])

    <div class="mt-6 grid gap-8 lg:grid-cols-[1.15fr_1fr] lg:gap-14">
        {{-- Gallery --}}
        <div class="grid gap-3 md:grid-cols-[84px_1fr]">
            <div class="order-2 flex gap-2 overflow-x-auto md:order-1 md:flex-col md:overflow-visible" role="tablist" aria-label="Product images">
                <template x-for="(img, n) in list" :key="img.url + n">
                    <button type="button" role="tab" :aria-selected="i === n" @click="i = n" class="thumb h-20 w-16 shrink-0 border bg-white md:h-24 md:w-full" :class="i === n ? 'border-ink' : 'border-transparent opacity-70 hover:opacity-100'" :aria-label="'Image ' + (n + 1)">
                        <img :src="img.thumb || img.url" :alt="img.alt" width="64" height="80" class="h-full w-full object-cover" loading="lazy">
                    </button>
                </template>
            </div>
            <div class="order-1 md:order-2">
                <div class="relative aspect-[4/5] cursor-zoom-in overflow-hidden bg-white" @click="openLightbox()" @touchstart.passive="ts($event)" @touchend.passive="te($event)"
                     @mousemove="zx = ($event.offsetX / $el.offsetWidth) * 100; zy = ($event.offsetY / $el.offsetHeight) * 100" @mouseenter="zoom = true" @mouseleave="zoom = false">
                    <img x-ref="main" data-gallery-main src="{{ $product->primary_image_url }}" {!! \App\Support\Media::set($product->images->first()?->path, '(min-width:1024px) 52vw, 100vw') !!} :srcset="list[i]?.srcset || null" sizes="(min-width:1024px) 52vw, 100vw" :src="list[i]?.url" :alt="list[i]?.alt" alt="{{ $product->name }}" width="900" height="1125" fetchpriority="high"
                         class="h-full w-full object-cover transition-transform duration-200 [view-transition-name:product-hero]" :style="zoom ? `transform: scale(1.9); transform-origin: ${zx}% ${zy}%` : ''">
                    @if($product->onSale())<span class="absolute left-3 top-3 bg-sale px-2.5 py-1 text-[11px] font-semibold uppercase tracking-wider text-white">−{{ $product->discount_percent }}%</span>@endif
                </div>
                <div class="mt-3 flex items-center justify-center gap-1.5 lg:hidden" x-show="list.length > 1" aria-hidden="true"><template x-for="(img, n) in list" :key="n"><span class="hero-dot h-0.5" :class="i === n ? 'w-8 bg-ink' : 'w-5 bg-line'"></span></template></div>
            </div>
        </div>

        {{-- Purchase column --}}
        <div class="lg:sticky lg:top-28 lg:self-start">
            <p class="eyebrow">@if($product->brand && \App\Support\Brands::find($product->brand))<a href="{{ route('brand.show', \Illuminate\Support\Str::slug($product->brand)) }}" class="hover:underline">{{ $product->brand }}</a>@else{{ $product->brand ?: 'ZAARI' }}@endif @if($product->category) · <a href="{{ route('category.show', $product->category->slug) }}" class="hover:underline">{{ $product->category->name }}</a>@endif</p>
            <h1 class="mt-2 text-4xl leading-tight lg:text-5xl">{{ $product->name }}</h1>
            <div class="mt-2 flex flex-wrap items-center gap-3 text-xs text-mute">
                <span>SKU {{ $product->sku }}</span>
                @if($product->rating_count > 0)<a href="#reviews" class="flex items-center gap-1 text-ink"><span class="text-gold">★</span> {{ number_format($product->rating_avg, 1) }} ({{ $product->rating_count }})</a>@endif
                @foreach(($product->badges ?? []) as $b)<span class="bg-ink px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-ivory">{{ $b }}</span>@endforeach
            </div>
            @if($product->short_description)<p class="mt-4 text-[15px] leading-7 text-charcoal">{{ $product->short_description }}</p>@endif

            <div class="mt-6">@include('shop._buybox')</div>

            <ul class="mt-6 space-y-2 border-y border-line py-5 text-sm">
                <li class="flex gap-3"><svg class="mt-0.5 h-5 w-5 shrink-0 text-gold-deep" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7"/><circle cx="7.5" cy="17.5" r="1.5"/><circle cx="17.5" cy="17.5" r="1.5"/></svg><span>{{ app(\App\Services\ShippingService::class)->etaText($quote) }} · {{ $quote['free'] ? 'Free delivery' : 'Delivery from '.pkr($quote['rate']) }}@if($quote['free_over'])<span class="text-mute"> (free over {{ pkr($quote['free_over']) }})</span>@endif</span></li>
                @if(setting('cod_enabled'))<li class="flex gap-3"><svg class="mt-0.5 h-5 w-5 shrink-0 text-gold-deep" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="6" width="18" height="12" rx="1"/><circle cx="12" cy="12" r="2.5"/></svg><span>Cash on Delivery available</span></li>@endif
                @if(setting('returns_enabled'))<li class="flex gap-3"><svg class="mt-0.5 h-5 w-5 shrink-0 text-gold-deep" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12a8 8 0 1 0 2.5-5.8"/><path d="M4 5v4h4"/></svg><span>Size exchange or return within {{ $retDays }} days of delivery. <a class="underline" href="{{ route('page.show', 'return-exchange-policy') }}">Policy</a></span></li>@endif
                <li class="flex gap-3"><svg class="mt-0.5 h-5 w-5 shrink-0 text-gold-deep" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z"/></svg><a class="underline" target="_blank" rel="noopener" href="{{ wa_link('Hi ZAARI, I have a question about '.$product->name.' ('.$product->sku.')') }}">Ask us about this product on WhatsApp</a></li>
            </ul>

            <div class="divide-y divide-line border-b border-line text-sm">
                @if($product->description)
                <details class="group py-4" open><summary class="flex cursor-pointer list-none items-center justify-between font-medium uppercase tracking-[.14em] text-xs">Description <span class="inline-block text-base leading-none transition-transform duration-300 group-open:rotate-45" aria-hidden="true">+</span></summary><div class="prose-z mt-3">{!! clean_html($product->description) !!}</div></details>
                @endif
                @if($product->specs || $product->fit_note)
                <details class="group py-4"><summary class="flex cursor-pointer list-none items-center justify-between font-medium uppercase tracking-[.14em] text-xs">Details & fit <span class="inline-block text-base leading-none transition-transform duration-300 group-open:rotate-45" aria-hidden="true">+</span></summary>
                    <dl class="mt-3 space-y-1.5">@foreach(($product->specs ?? []) as $k => $v)<div class="flex gap-3"><dt class="w-28 text-mute">{{ $k }}</dt><dd>{{ $v }}</dd></div>@endforeach</dl>
                    @if($product->fit_note)<p class="mt-3 text-charcoal">{{ $product->fit_note }}</p>@endif
                </details>
                @endif
            </div>
        </div>
    </div>

    {{-- Reviews --}}
    <section id="reviews" class="mt-20 scroll-mt-28 border-t border-line pt-12" data-reveal="up">
        <div class="grid gap-10 lg:grid-cols-[1fr_2fr]">
            <div>
                <h2 class="text-3xl">Customer reviews</h2>
                @if($product->rating_count > 0)
                    <p class="mt-3 text-4xl">{{ number_format($product->rating_avg, 1) }}<span class="text-lg text-mute"> / 5</span></p>
                    <p class="text-sm text-mute">{{ $product->rating_count }} {{ Str::plural('review', $product->rating_count) }}</p>
                @else
                    <p class="mt-3 text-sm text-mute">No reviews yet.</p>
                @endif
                @auth
                    @if($canReview)
                    <form method="post" action="{{ route('account.reviews.store', $product->slug) }}" class="mt-6 space-y-3">
                        @csrf
                        <div><label class="label" for="rating">Your rating</label><select id="rating" name="rating" class="field" required>@foreach([5,4,3,2,1] as $r)<option value="{{ $r }}">{{ $r }} ★</option>@endforeach</select></div>
                        <input name="title" class="field" placeholder="Headline (optional)" maxlength="120">
                        <textarea name="body" class="field" rows="4" required minlength="10" placeholder="Tell others about fit and quality"></textarea>
                        <button class="btn-dark w-full">Submit review</button>
                    </form>
                    @else
                    <p class="mt-6 text-xs text-mute">Reviews can be left by customers who have received this product.</p>
                    @endif
                @else
                    <p class="mt-6 text-xs text-mute"><a class="underline" href="{{ route('login') }}">Sign in</a> to review products you have purchased.</p>
                @endauth
            </div>
            <div class="space-y-6">
                @foreach($product->approvedReviews as $r)
                <article class="border-b border-line pb-6">
                    <div class="flex items-center gap-3"><span class="text-gold" aria-label="{{ $r->rating }} out of 5">{{ str_repeat('★', $r->rating) }}{{ str_repeat('☆', 5 - $r->rating) }}</span>@if($r->is_verified_purchase)<span class="bg-beige px-2 py-0.5 text-[10px] uppercase tracking-wider">Verified purchase</span>@endif</div>
                    @if($r->title)<h3 class="mt-2 !font-sans text-[15px] font-semibold">{{ $r->title }}</h3>@endif
                    <p class="mt-1 text-sm leading-6 text-charcoal">{{ $r->body }}</p>
                    <p class="mt-2 text-xs text-mute">{{ $r->author_name }} · {{ $r->created_at->format('d M Y') }}</p>
                    @if($r->reply)<div class="mt-3 border-l-2 border-gold bg-white/5 py-2 pl-4 text-sm"><p class="text-[11px] font-semibold uppercase tracking-wider text-gold">Reply from ZAARI</p><p class="mt-1 leading-6">{{ $r->reply }}</p></div>@endif
                    <details class="mt-2 text-xs text-mute"><summary class="cursor-pointer underline-offset-4 hover:underline">Report this review</summary>
                        <form method="post" action="{{ route('reviews.report', $r) }}" class="mt-2 grid max-w-sm gap-2">@csrf
                            <label class="sr-only" for="rr{{ $r->id }}">Reason</label><select id="rr{{ $r->id }}" name="reason" class="field !py-1.5 text-xs" required>@foreach(\App\Models\ReviewReport::REASONS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                            <label class="sr-only" for="rn{{ $r->id }}">Note (optional)</label><input id="rn{{ $r->id }}" name="note" maxlength="300" class="field !py-1.5 text-xs" placeholder="Note (optional)">
                            <button class="btn-line !px-4 !py-1.5 !text-[11px]">Send report</button></form></details>
                </article>
                @endforeach
            </div>
        </div>
    </section>

    @if($related->isNotEmpty())
    <section class="mt-20"><div data-reveal="up"><h2 class="rule mb-8 text-3xl">You may also like</h2></div>
        <div class="grid grid-cols-2 gap-x-4 gap-y-10 lg:grid-cols-4" data-stagger>@foreach($related as $p)@include('partials.product-card', ['p' => $p])@endforeach</div></section>
    @endif
    @if($recentProducts->isNotEmpty())
    <section class="mt-20"><div data-reveal="up"><h2 class="rule mb-8 text-3xl">Recently viewed</h2></div>
        <div class="grid grid-cols-2 gap-x-4 gap-y-10 lg:grid-cols-4" data-stagger>@foreach($recentProducts as $p)@include('partials.product-card', ['p' => $p])@endforeach</div></section>
    @endif
</div>

<div id="buybox-anchor"></div>

{{-- Sticky mobile buy bar --}}
<div x-data="stickyBar()" data-sticky-buy x-show="show" x-cloak x-transition:enter="sticky-t" x-transition:enter-start="sticky-closed" x-transition:leave="sticky-t" x-transition:leave-end="sticky-closed" class="fixed inset-x-0 bottom-0 z-40 flex items-center gap-3 border-t border-line bg-ivory/95 px-4 py-3 backdrop-blur lg:hidden">
    <div class="flex-1"><p class="truncate text-sm font-medium">{{ $product->name }}</p><p class="text-sm {{ $product->onSale() ? 'text-sale font-medium' : '' }}">{{ pkr($product->current_price) }}</p></div>
    @if($product->in_stock)<button class="btn-dark !px-5 !py-3" @click="document.querySelector('[data-buy-anchor]')?.scrollIntoView({ block: 'center', behavior: 'smooth' })">Choose size</button>@else<span class="text-xs uppercase tracking-widest text-sale">Sold out</span>@endif
</div>

{{-- Size guide --}}
@if($sizeGuide ?? null)
<div x-data="{ open: false }" @size-guide.window="open = true" @keydown.escape.window="open = false" x-show="open" x-cloak class="fixed inset-0 z-[60] flex items-end justify-center sm:items-center sm:p-4" role="dialog" aria-modal="true" aria-label="Size guide"
     x-transition:enter="ov-t" x-transition:enter-start="ov-closed" x-transition:leave="ov-t" x-transition:leave-end="ov-closed">
    <div class="ov-backdrop absolute inset-0 bg-ink/60" @click="open = false"></div>
    <div class="ov-panel ov-sheet relative max-h-[88dvh] w-full max-w-2xl overflow-y-auto bg-ivory p-5 sm:p-8">
        <div class="flex items-start justify-between gap-4"><h2 class="text-2xl">Size guide</h2><button type="button" class="-mr-2 -mt-2 flex h-11 w-11 items-center justify-center text-xl" @click="open = false" aria-label="Close size guide">✕</button></div>
        @php($guide = $sizeGuide)
        @include('partials.size-table')
        <a href="{{ route('size-guide') }}" class="link-u mt-5 inline-block py-2 text-xs">Open the full size guide</a>
    </div>
</div>
@endif

{{-- Lightbox --}}
<div x-show="lightbox" x-cloak class="fixed inset-0 z-[60] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Image viewer"
     x-transition:enter="ov-t" x-transition:enter-start="ov-closed" x-transition:leave="ov-t" x-transition:leave-end="ov-closed"
     @touchstart.passive="ts($event)" @touchend.passive="te($event)">
    <div class="ov-backdrop absolute inset-0 bg-ink/90" @click="lightbox = false"></div>
    <img :src="list[i]?.url" :alt="list[i]?.alt" class="ov-panel ov-pop relative max-h-[90dvh] max-w-full object-contain" :key="i">
    <button type="button" class="absolute right-3 top-3 flex h-12 w-12 items-center justify-center text-xl text-ivory" @click="lightbox = false" aria-label="Close image viewer">✕</button>
    <template x-if="list.length > 1">
        <div>
            <button type="button" class="absolute left-2 top-1/2 flex h-12 w-12 -translate-y-1/2 items-center justify-center rounded-full bg-ivory/10 text-2xl text-ivory hover:bg-ivory/20" @click="prev()" aria-label="Previous image">‹</button>
            <button type="button" class="absolute right-2 top-1/2 flex h-12 w-12 -translate-y-1/2 items-center justify-center rounded-full bg-ivory/10 text-2xl text-ivory hover:bg-ivory/20" @click="next()" aria-label="Next image">›</button>
            <p class="absolute inset-x-0 bottom-4 text-center text-xs tracking-widest text-ivory/70" aria-live="polite"><span x-text="i + 1"></span> / <span x-text="list.length"></span></p>
        </div>
    </template>
</div>
</div>
@endsection
