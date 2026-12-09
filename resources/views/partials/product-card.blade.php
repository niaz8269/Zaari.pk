@php
    $colors = $p->colorValues();
    $soldOut = ! $p->in_stock;
    $wished = in_array($p->id, $wishIds ?? [], true);
    // Other angles of the same colourway as the cover photo (never a different colour).
    $cover = $p->images->first();
    $views = $cover ? $p->images->where('color_value_id', $cover->color_value_id)->take(4)->values() : collect();
@endphp
<article class="group relative" x-data="wishlistBtn({{ $p->id }}, {{ $wished ? 'true' : 'false' }})">
    <div class="relative" x-data="cardViews({{ $views->count() }})" @mouseenter="enter()" @mouseleave="leave()" @focusin="load()" @touchstart.passive="ts($event)" @touchend="te($event)">
        <a href="{{ route('product.show', $p->slug) }}" class="card-media relative block aspect-[4/5] overflow-hidden bg-white" aria-label="{{ $p->name }}">
            <div class="absolute inset-0 {{ $soldOut ? 'opacity-60' : '' }}">
                <img src="{{ $p->primary_image_url }}" {!! \App\Support\Media::set($cover?->path, '(min-width:1024px) 23vw, 48vw') !!} alt="{{ $cover->alt ?? $p->name }}" loading="lazy" width="640" height="800" class="card-view absolute inset-0 h-full w-full object-cover" :class="v === 0 ? '' : 'opacity-0'">
                {{-- Other angles: fetched only when the card is first hovered, focused or swiped --}}
                @foreach($views->skip(1) as $n => $im)
                <img data-src="{{ \App\Support\Media::url($im->path) }}" alt="" width="640" height="800" class="card-view absolute inset-0 h-full w-full object-cover opacity-0" :class="v === {{ $n }} ? '!opacity-100' : ''">
                @endforeach
            </div>
            @if($views->count() > 1)
            <div class="pointer-events-none absolute inset-x-3 bottom-3 flex gap-1 md:bottom-[3.4rem]" x-show="active" x-cloak aria-hidden="true">
                @foreach($views as $n => $im)<span class="h-0.5 flex-1 transition-colors duration-300" :class="v === {{ $n }} ? 'bg-ink' : 'bg-ink/20'"></span>@endforeach
            </div>
            @endif
            <div class="card-badges absolute left-3 top-3 flex flex-col items-start gap-1.5">
                @if($p->onSale())<span class="bg-sale px-2 py-1 text-[10px] font-semibold uppercase tracking-wider text-white">−{{ $p->discount_percent }}%</span>@endif
                @foreach(($p->badges ?? []) as $b)<span class="bg-ink px-2 py-1 text-[10px] font-semibold uppercase tracking-wider text-ivory">{{ $b }}</span>@endforeach
                @if($soldOut)<span class="border border-ink bg-ivory px-2 py-1 text-[10px] font-semibold uppercase tracking-wider">Sold out</span>@endif
            </div>
        </a>

        <button type="button" @click="toggle()" class="group/h absolute right-1 top-1 flex h-11 w-11 items-center justify-center md:right-2 md:top-2"
                :aria-pressed="on" :disabled="busy" aria-label="Save {{ $p->name }} to wishlist">
            <span class="flex h-9 w-9 items-center justify-center rounded-full bg-ivory/90 transition-colors group-hover/h:bg-white"><svg class="h-[17px] w-[17px]" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" :fill="on ? '#9B2C2C' : 'none'" :stroke="on ? '#9B2C2C' : 'currentColor'"><path d="M12 21s-8-5.2-8-11a4.6 4.6 0 0 1 8-3 4.6 4.6 0 0 1 8 3c0 5.8-8 11-8 11Z"/></svg></span>
        </button>

        @unless($soldOut)
        {{-- Desktop: revealed on hover or keyboard focus --}}
        <button type="button" @click="$dispatch('quickview', { url: '{{ route('product.quick', $p->slug) }}' })"
                class="card-quick absolute inset-x-3 bottom-3 hidden bg-ivory/95 py-2.5 text-center text-[11px] font-medium uppercase tracking-[.16em] opacity-0 focus-visible:opacity-100 group-hover:opacity-100 md:block">Quick view</button>
        {{-- Touch: always visible, no hover needed --}}
        <button type="button" @click="$dispatch('quickview', { url: '{{ route('product.quick', $p->slug) }}' })"
                class="absolute bottom-1 right-1 flex h-11 w-11 items-center justify-center md:hidden" aria-label="Quick view {{ $p->name }}">
            <span class="flex h-9 w-9 items-center justify-center rounded-full bg-ivory/95 shadow-sm"><svg class="h-[17px] w-[17px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="M6 8h12l-1 12H7L6 8Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/><path d="M12 12v4M10 14h4"/></svg></span>
        </button>
        @endunless
    </div>

    <div class="mt-3">
        <h3 class="!font-sans text-[14px] font-medium leading-snug"><a href="{{ route('product.show', $p->slug) }}">{{ $p->name }}</a></h3>
        <p class="mt-1 flex items-baseline gap-2 text-sm">
            <span class="{{ $p->onSale() ? 'text-sale font-medium' : '' }}">{{ pkr($p->current_price) }}</span>
            @if($p->onSale())<span class="text-xs text-mute line-through">{{ pkr($p->price) }}</span>@endif
        </p>
        @if($colors->count() > 1)
        <div class="mt-2 flex items-center gap-1.5" role="img" aria-label="Available in {{ $colors->count() }} colours">
            @foreach($colors->take(5) as $c)<span title="{{ $c->value }}" class="card-swatch h-3.5 w-3.5 rounded-full border border-line" style="background: {{ $c->hex }}"></span>@endforeach
            @if($colors->count() > 5)<span class="text-xs text-mute">+{{ $colors->count() - 5 }}</span>@endif
        </div>
        @endif
    </div>
</article>
