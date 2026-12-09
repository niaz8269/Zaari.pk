@extends('layouts.app')
@section('title', 'Virtual Store | ZAARI')
@section('description', 'Step inside the ZAARI virtual flagship store: a 3D showroom of real, inspected pairs. Prefer the normal shop? It is one click away.')

@if(!empty($preview))@section('noindex', '1')@endif

@section('content')
@if(!empty($preview))<div class="relative z-[60] bg-gold px-4 py-2 text-center text-xs font-semibold uppercase tracking-widest text-ink" role="status">Staff preview: includes departments that are switched off · lighting: {{ \App\Support\Showroom::LIGHTING[$lighting][0] ?? $lighting }} · visits here are not counted</div>@endif
<div id="sr-root" data-data-url="{{ route('virtual-store.data', !empty($preview) ? ['preview' => 1] : []) }}" data-lighting="{{ $lighting ?? \App\Support\Showroom::lighting() }}" data-preview="{{ !empty($preview) ? 1 : 0 }}" data-avail-url="{{ route('virtual-store.availability') }}" data-wordmark="{{ asset('brand/zaari-wordmark-gold.png') }}" data-has-stock="{{ count($departments) ? 1 : 0 }}" data-audio="{{ \App\Support\Showroom::audio() ? 1 : 0 }}" data-music="{{ \App\Support\Showroom::audio() ? \App\Support\Showroom::music() : '' }}" data-screen-text="{{ \App\Support\Showroom::screenText() }}" data-quality="{{ \App\Support\Showroom::quality() }}" data-events-url="{{ !empty($preview) ? '' : route('virtual-store.events') }}" data-cart-add-url="{{ route('cart.add') }}" data-wishlist-url="{{ route('wishlist.toggle') }}" data-login-url="{{ route('login') }}">

    {{-- Landing: plain HTML, no 3D code is loaded until the visitor chooses to enter --}}
    <section class="relative overflow-hidden bg-ink text-ivory">
        @if($banner = \App\Support\Showroom::banner())<img src="{{ $banner }}" alt="" class="pointer-events-none absolute inset-0 h-full w-full object-cover opacity-35" fetchpriority="low">@endif
        <div class="pointer-events-none absolute inset-0" style="background: radial-gradient(60% 55% at 50% 38%, rgba(201,162,74,.22), transparent 70%), linear-gradient(180deg, #07080b 0%, #14120f 100%);"></div>
        <div class="pointer-events-none absolute inset-x-0 bottom-0 h-40 bg-gradient-to-t from-ink to-transparent"></div>
        <div class="container-z relative flex min-h-[78svh] flex-col items-center justify-center py-16 text-center">
            <img src="{{ asset('brand/zaari-wordmark-gold.svg') }}" alt="ZAARI" class="h-9 w-auto opacity-95 sm:h-11" width="220" height="44">
            <p class="eyebrow mt-8 !text-gold">The virtual store</p>
            <h1 class="mt-3 max-w-3xl text-5xl leading-[1.04] sm:text-6xl lg:text-7xl">{{ \App\Support\Showroom::title() }}</h1>
            <p class="mx-auto mt-5 max-w-xl text-base leading-7 text-ivory/80">{{ \App\Support\Showroom::subtitle() }}</p>
            <div class="mt-9 flex flex-wrap items-center justify-center gap-3">
                @if(count($departments))
                <button type="button" id="sr-enter-main" data-sr-enter class="btn-gold group gap-3 !px-9 !py-4 shadow-lg shadow-black/30">Enter Showroom
                    <svg viewBox="0 0 20 20" class="h-4 w-4 fill-none stroke-current transition-transform duration-300 group-hover:translate-x-1" stroke-width="1.6" aria-hidden="true"><path d="M4 10h12m-4-4 4 4-4 4"/></svg></button>
                @endif
                <a href="{{ route('collections.index') }}" class="btn border border-ivory/70 text-ivory hover:bg-ivory hover:text-ink">Explore Collections</a>
                <a href="{{ route('shop') }}" class="btn text-ivory/80 hover:text-gold">Continue Shopping</a>
            </div>
            <p id="sr-slow" class="mx-auto mt-6 hidden max-w-md text-sm text-gold" role="status"></p>
            <p id="sr-unsupported" class="mx-auto mt-6 hidden max-w-md text-sm text-gold" role="status"></p>
            @unless(count($departments))<p class="mt-6 max-w-md text-sm text-gold" role="status">The showroom shelves are being restocked. Please browse the normal shop in the meantime.</p>@endunless
            @if(count($departments))
            <dl class="mt-10 grid w-full max-w-xl grid-cols-3 divide-x divide-gold/25 border-y border-gold/25 py-4 text-center">
                @foreach([[$stats['departments'], 'Departments'], [$stats['styles'], 'Styles on show'], [$stats['pairs'], 'Pairs in stock']] as [$n, $l])
                <div class="flex flex-col px-2"><dt class="order-2 mt-1 text-[10px] uppercase tracking-[.18em] text-ivory/60 sm:text-[11px]">{{ $l }}</dt><dd class="order-1 font-display text-3xl leading-none text-gold sm:text-4xl">{{ number_format($n) }}</dd></div>
                @endforeach
            </dl>
            @endif
            <p class="mt-6 text-xs uppercase tracking-[.2em] text-ivory/50">Optional. The normal shop is always available.</p>
        </div>
    </section>

    {{-- How the showroom works --}}
    <section class="border-b border-line bg-ink" aria-label="How the virtual store works">
        <ol class="container-z grid gap-px sm:grid-cols-3 sm:divide-x sm:divide-gold/20">
            @foreach([['01', 'Walk in', 'Move between departments with the arrows, the map or a guided tour. Drag to look around.'], ['02', 'Look closer', 'Tap any pair to see real photos, price, sizes and what is in stock right now.'], ['03', 'Buy as usual', 'Add to your bag and check out with Cash on Delivery, exactly like the normal shop.']] as [$n, $t, $d])
            <li class="flex gap-4 px-2 py-6 sm:block sm:px-8 sm:py-9"><span class="font-display text-3xl leading-none text-gold sm:text-4xl">{{ $n }}</span><div class="sm:mt-3"><h3 class="text-xl text-ivory">{{ $t }}</h3><p class="mt-1 text-sm leading-6 text-ivory/70">{{ $d }}</p></div></li>
            @endforeach
        </ol>
    </section>

    {{-- Crawlable, screen-reader friendly list of what is inside --}}
    <section class="container-z py-14" aria-labelledby="sr-depts">
        <h2 id="sr-depts" class="rule text-3xl sm:text-4xl">Departments</h2>
        <ul class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
            @foreach($departments as $d)
            <li class="group border border-line bg-white p-4 transition hover:border-gold/60">
                @if($img = ($d['products'][0]['images'][0]['url'] ?? null))<a href="{{ $d['link_url'] }}" tabindex="-1" aria-hidden="true" class="mb-3 block aspect-[4/3] overflow-hidden bg-beige"><img src="{{ $img }}" alt="" loading="lazy" class="h-full w-full object-cover transition duration-700 group-hover:scale-105"></a>@endif
                <a href="{{ $d['link_url'] }}" class="block transition hover:text-gold-deep"><span class="font-display text-xl">{{ $d['title'] }}</span><span class="mt-1 block text-xs text-mute">{{ $d['tagline'] }}</span></a>
                <ul class="mt-3 space-y-1 border-t border-line pt-3 text-xs">
                    @foreach(array_slice($d['products'], 0, 4) as $p)<li><a class="underline-offset-2 hover:underline" href="{{ $p['url'] }}">{{ $p['name'] }}</a> <span class="text-mute">· Rs. {{ number_format($p['price']) }}</span></li>@endforeach
                </ul>
            </li>
            @endforeach
        </ul>
    </section>

    {{-- Full-screen stage (hidden until Enter) --}}
    <div id="sr-stage" class="fixed inset-0 z-[90] hidden select-none overscroll-none bg-ink [-webkit-tap-highlight-color:transparent] [-webkit-touch-callout:none]" role="dialog" aria-modal="true" aria-label="ZAARI virtual store" aria-hidden="true">
        <div id="sr-canvas" class="absolute inset-0"></div>

        <div id="sr-loader" class="absolute inset-0 flex flex-col items-center justify-center gap-5 bg-ink text-ivory">
            <img src="{{ asset('brand/zaari-symbol-gold.svg') }}" alt="" class="h-14 w-auto animate-pulse" width="56" height="56">
            <div class="h-px w-56 overflow-hidden bg-ivory/15"><div id="sr-bar" class="h-px origin-left bg-gold transition-transform duration-300" style="transform: scaleX(.04)"></div></div>
            <p id="sr-status" class="text-[11px] uppercase tracking-[.25em] text-ivory/70" role="status" aria-live="polite">Loading</p>
            <a href="{{ route('shop') }}" class="mt-2 text-[11px] uppercase tracking-[.2em] text-ivory/50 underline-offset-4 hover:text-gold hover:underline">Rather shop normally?</a>
        </div>

        <div id="sr-error" class="absolute inset-0 hidden flex-col items-center justify-center gap-5 bg-ink px-6 text-center text-ivory">
            <p id="sr-error-text" class="max-w-md text-sm leading-6"></p>
            <div class="flex flex-wrap justify-center gap-3"><button type="button" id="sr-retry" class="btn-line hidden !border-ivory/60 !text-ivory hover:!bg-ivory hover:!text-ink">Try again, lighter</button><a href="{{ route('shop') }}" class="btn-gold">Continue Shopping</a><button type="button" data-sr-exit class="btn border border-ivory/60 text-ivory">Back</button></div>
        </div>

        <div id="sr-hud" class="pointer-events-none absolute inset-x-0 top-0 hidden items-start justify-between p-3 sm:p-5">
            <a href="{{ route('home') }}" class="pointer-events-auto"><img src="{{ asset('brand/zaari-wordmark-white.svg') }}" alt="ZAARI home" class="h-4 w-auto opacity-90 sm:h-5"></a>
            <div class="pointer-events-auto flex items-center gap-1.5 sm:gap-2">
                <div class="relative">
                    <button type="button" id="sr-quality" class="flex h-9 items-center gap-1.5 border border-ivory/40 bg-ink/50 px-2.5 text-[10px] uppercase tracking-[.14em] text-ivory backdrop-blur hover:bg-ivory hover:text-ink" aria-haspopup="true" aria-expanded="false" aria-label="Change quality">
                        <svg viewBox="0 0 24 24" class="h-[16px] w-[16px] fill-none stroke-current" stroke-width="1.6" aria-hidden="true"><path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/></svg><span id="sr-tier" class="hidden lg:inline"></span>
                    </button>
                    <div id="sr-qmenu" class="absolute right-0 top-11 z-30 hidden w-64 border border-ivory/20 bg-ink/95 p-1.5 text-ivory shadow-2xl backdrop-blur" role="menu" aria-label="Quality">
                        <p class="px-3 pb-1 pt-2 text-[10px] uppercase tracking-[.2em] text-ivory/50">Quality</p>
                        @foreach([['high', 'High', 'Best visuals. For computers and recent phones.'], ['balanced', 'Balanced', 'Smooth on most devices.'], ['performance', 'Performance mode', 'Lightest 3D. Cooler and kinder to batteries.']] as [$k, $n, $d])
                        <button type="button" role="menuitemradio" data-tier="{{ $k }}" aria-checked="false" class="block w-full px-3 py-2 text-left transition hover:bg-ivory/10 focus-visible:bg-ivory/10"><span class="block text-sm">{{ $n }}</span><span class="block text-[11px] text-ivory/60">{{ $d }}</span></button>
                        @endforeach
                        <a href="{{ route('shop') }}" role="menuitem" class="mt-1 block border-t border-ivory/10 px-3 py-2 text-sm hover:bg-ivory/10"><span class="block">Traditional 2D shopping</span><span class="block text-[11px] text-ivory/60">Leave the 3D view and use the normal shop.</span></a>
                    </div>
                </div>
                <a href="{{ route('shop') }}" class="hidden border border-ivory/40 bg-ink/50 px-3 py-2 text-[11px] uppercase tracking-[.16em] text-ivory backdrop-blur hover:bg-ivory hover:text-ink md:inline-block">Normal shop</a>
                @if(\App\Support\Showroom::audio())
                <label class="sr-only" for="sr-vol">Volume</label>
                <input id="sr-vol" type="range" min="0" max="100" value="50" class="hidden h-1 w-16 cursor-pointer accent-[#C9A24A] sm:w-24">
                <button type="button" id="sr-audio" class="flex h-9 w-9 items-center justify-center border border-ivory/40 bg-ink/50 text-ivory backdrop-blur hover:bg-ivory hover:text-ink" aria-pressed="false" aria-label="Turn sound on" title="Sound is off">
                    <svg data-snd="off" viewBox="0 0 24 24" class="h-[18px] w-[18px] fill-none stroke-current" stroke-width="1.6" aria-hidden="true"><path d="M4 9v6h4l5 4V5L8 9H4zM17 9l4 6M21 9l-4 6"/></svg>
                    <svg data-snd="on" viewBox="0 0 24 24" class="hidden h-[18px] w-[18px] fill-none stroke-current" stroke-width="1.6" aria-hidden="true"><path d="M4 9v6h4l5 4V5L8 9H4zM16.5 8.5a5 5 0 0 1 0 7M19 6a8.5 8.5 0 0 1 0 12"/></svg>
                </button>
                @endif
                <a href="{{ route('wishlist') }}" class="hidden h-9 w-9 items-center justify-center border border-ivory/40 bg-ink/50 text-ivory backdrop-blur hover:bg-ivory hover:text-ink sm:flex" aria-label="Wishlist"><svg viewBox="0 0 24 24" class="h-[18px] w-[18px] fill-none stroke-current" stroke-width="1.6" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.5A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg></a>
                <a href="{{ auth()->check() ? route('account.dashboard') : route('login') }}" class="hidden h-9 w-9 items-center justify-center border border-ivory/40 bg-ink/50 text-ivory backdrop-blur hover:bg-ivory hover:text-ink sm:flex" aria-label="{{ auth()->check() ? 'My account' : 'Sign in' }}"><svg viewBox="0 0 24 24" class="h-[18px] w-[18px] fill-none stroke-current" stroke-width="1.6" aria-hidden="true"><circle cx="12" cy="8" r="3.6"/><path d="M5 20c.8-3.6 3.6-5.4 7-5.4s6.2 1.8 7 5.4"/></svg></a>
                <a href="{{ route('cart.index') }}" id="sr-bag" class="relative flex h-9 w-9 items-center justify-center border border-ivory/40 bg-ink/50 text-ivory backdrop-blur hover:bg-ivory hover:text-ink" aria-label="Shopping bag, {{ $cartCount ?? 0 }} item(s)"><svg viewBox="0 0 24 24" class="h-[18px] w-[18px] fill-none stroke-current" stroke-width="1.6" aria-hidden="true"><path d="M5 8h14l-1 12H6L5 8zM9 8V6a3 3 0 0 1 6 0v2"/></svg><span id="sr-bag-count" class="absolute -right-1.5 -top-1.5 min-w-[1.1rem] bg-gold-deep px-1 text-center text-[10px] leading-[1.1rem] text-white {{ ($cartCount ?? 0) ? '' : 'hidden' }}">{{ $cartCount ?? 0 }}</span></a>
                <button type="button" id="sr-exit" data-sr-exit aria-label="Exit showroom" class="h-9 whitespace-nowrap border border-ivory/60 bg-ink/60 px-3 text-[10px] uppercase tracking-[.14em] text-ivory backdrop-blur transition hover:bg-ivory hover:text-ink focus-visible:outline-gold sm:px-4 sm:text-[11px] sm:tracking-[.16em]">Exit<span class="hidden sm:inline">&nbsp;showroom</span></button>
            </div>
        </div>

        <button type="button" id="sr-skip" class="absolute bottom-5 right-5 hidden border border-ivory/50 bg-ink/60 px-4 py-2 text-[11px] uppercase tracking-[.16em] text-ivory backdrop-blur hover:bg-ivory hover:text-ink">Skip intro</button>

        {{-- Announcements for screen readers, and the hover label for rings --}}
        <div id="sr-live" class="sr-only" role="status" aria-live="polite"></div>
        <div id="sr-toast" class="pointer-events-none absolute left-1/2 top-16 z-30 hidden w-[min(26rem,calc(100vw-1.5rem))] -translate-x-1/2 border border-gold/50 bg-ink/90 px-4 py-2.5 text-center text-xs leading-5 text-ivory backdrop-blur" aria-hidden="true"></div>
        <div id="sr-tip" class="pointer-events-none fixed z-[95] hidden border border-gold/50 bg-ink/90 px-2.5 py-1 text-[11px] uppercase tracking-[.14em] text-ivory"></div>

        {{-- Product panel: real photos, price, sizes and live availability (filled from the database) --}}
        <aside id="sr-panel" class="absolute inset-x-2 bottom-[4.75rem] z-10 hidden max-h-[calc(100svh-9rem)] overflow-y-auto border border-ivory/20 bg-ink/95 text-ivory shadow-2xl backdrop-blur [scrollbar-width:none] [&::-webkit-scrollbar]:hidden sm:inset-x-auto sm:bottom-24 sm:right-5 sm:top-16 sm:max-h-none sm:w-[23.5rem]" role="dialog" aria-modal="false" aria-labelledby="sr-p-name">
            <button type="button" id="sr-p-close" class="absolute right-1 top-1 z-10 flex h-11 w-11 items-center justify-center bg-ink/60 text-ivory/80 hover:text-ivory" aria-label="Close product"><svg viewBox="0 0 24 24" class="h-5 w-5 fill-none stroke-current" stroke-width="1.6"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
            <div class="relative bg-[#e8e0d1]" id="sr-p-photos">
                <img id="sr-p-img" src="" alt="" class="mx-auto block h-[clamp(6.5rem,19vh,16rem)] sm:h-[clamp(8rem,26vh,16rem)] w-full cursor-zoom-in object-contain">
                <button type="button" id="sr-p-prev" class="absolute left-1 top-1/2 flex h-11 w-11 -translate-y-1/2 items-center justify-center bg-ink/55 text-ivory" aria-label="Previous photo"><svg viewBox="0 0 20 20" class="h-5 w-5 fill-none stroke-current" stroke-width="1.7"><path d="M12 4 6 10l6 6"/></svg></button>
                <button type="button" id="sr-p-next" class="absolute right-1 top-1/2 flex h-11 w-11 -translate-y-1/2 items-center justify-center bg-ink/55 text-ivory" aria-label="Next photo"><svg viewBox="0 0 20 20" class="h-5 w-5 fill-none stroke-current" stroke-width="1.7"><path d="m8 4 6 6-6 6"/></svg></button>
                <span id="sr-p-count" class="absolute bottom-1.5 left-2 bg-ink/60 px-1.5 text-[10px] tracking-[.14em] text-ivory"></span>
                <button type="button" id="sr-p-enlarge" class="absolute bottom-1 right-1 z-[6] flex h-11 items-center gap-1.5 bg-ink/65 px-3 text-[10px] uppercase tracking-[.14em] text-ivory hover:bg-ivory hover:text-ink" aria-label="Enlarge photo"><svg viewBox="0 0 20 20" class="h-4 w-4 fill-none stroke-current" stroke-width="1.6" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5"/><path d="m12.5 12.5 4 4M8.5 6.5v4M6.5 8.5h4"/></svg>Zoom</button>
                <div id="sr-p-3d-host" class="absolute inset-0 z-[5] hidden bg-[#e8e0d1]" tabindex="0" role="group" aria-label="3D model viewer. Drag to rotate, scroll or pinch to zoom, right-drag to pan, arrow keys rotate."></div>
            </div>
            <div class="px-3 pt-2.5"><button type="button" id="sr-p-3d" class="hidden items-center gap-2 border border-gold/60 px-3 py-2 text-[11px] uppercase tracking-[.16em] text-gold hover:bg-gold-deep hover:text-white" aria-pressed="false"><span data-label>View in 3D</span></button></div>
            <div id="sr-p-3dbar" class="hidden flex-wrap items-center gap-1.5 px-3 pt-2 text-[10px] uppercase tracking-[.14em]" role="group" aria-label="3D viewer controls">
                <button type="button" data-3d="reset" class="border border-ivory/30 px-2 py-1.5 hover:border-gold">Reset view</button><button type="button" data-3d="spin" aria-pressed="false" class="border border-ivory/30 px-2 py-1.5 hover:border-gold aria-pressed:border-gold aria-pressed:text-gold">Auto-rotate</button>
                <span class="ml-1 text-ivory/50">Light</span><button type="button" data-light="studio" aria-pressed="true" class="border border-ivory/30 px-2 py-1.5 aria-pressed:border-gold aria-pressed:text-gold">Studio</button><button type="button" data-light="warm" aria-pressed="false" class="border border-ivory/30 px-2 py-1.5 aria-pressed:border-gold aria-pressed:text-gold">Warm</button><button type="button" data-light="cool" aria-pressed="false" class="border border-ivory/30 px-2 py-1.5 aria-pressed:border-gold aria-pressed:text-gold">Cool</button>
            </div>
            <div id="sr-p-thumbs" class="hidden gap-1.5 sm:flex overflow-x-auto px-3 pt-2.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" role="group" aria-label="Photos"></div>
            <div class="p-3 sm:p-5">
                <p id="sr-p-brand" class="text-[10px] uppercase tracking-[.22em] text-gold"></p>
                <h2 id="sr-p-name" class="mt-1 pr-10 text-xl leading-tight sm:text-3xl"></h2>
                <p class="mt-2 flex items-baseline gap-2"><span id="sr-p-price" class="text-xl font-medium"></span><span id="sr-p-orig" class="hidden text-sm text-ivory/50 line-through"></span></p>
                <div id="sr-p-chips" class="mt-3 flex flex-wrap gap-1.5"></div>
                <div id="sr-p-colours" class="mt-4 hidden flex-wrap gap-2" role="group" aria-label="Colours"></div>
                <p class="mt-4 text-[10px] uppercase tracking-[.2em] text-ivory/60">Available sizes</p>
                <div id="sr-p-sizes" class="mt-2 flex flex-wrap gap-1.5" role="group" aria-label="Sizes"></div>
                <p id="sr-p-status" class="mt-3 text-sm" role="status"></p>
                <div class="sticky bottom-0 -mx-3 mt-3 border-t border-ivory/10 bg-ink px-3 pb-2 pt-2.5 sm:-mx-5 sm:mt-4 sm:px-5 sm:pb-3 sm:pt-3"><div class="grid grid-cols-[1fr_auto] gap-2">
                    <button type="button" id="sr-p-add" class="btn-gold !py-3 sm:!py-3.5" disabled>Select a size</button>
                    <button type="button" id="sr-p-wish" class="sr-btn !w-12" aria-pressed="false" aria-label="Save to wishlist"><svg viewBox="0 0 24 24" class="h-5 w-5 fill-none stroke-current" stroke-width="1.6" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.5A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg></button>
                </div>
                <p id="sr-p-msg" class="mt-2 hidden text-sm" role="alert"></p>
                <div id="sr-p-after" class="mt-3 hidden grid-cols-2 gap-2">
                    <a id="sr-p-bag" href="{{ route('cart.index') }}" class="btn-line !px-3 !py-3 !border-ivory/50 !text-ivory hover:!bg-ivory hover:!text-ink">View bag</a>
                    <a id="sr-p-checkout" href="{{ route('checkout') }}" class="btn-gold !px-3 !py-3">Checkout</a>
                </div>
                </div>
                <a id="sr-p-view" href="#" target="_blank" rel="noopener" class="btn-line mt-3 w-full !border-ivory/50 !text-ivory hover:!bg-ivory hover:!text-ink">View product page</a>
            </div>
        </aside>

        {{-- Section card: what you are looking at, with a link to the ordinary page --}}
        <aside id="sr-card" class="pointer-events-none absolute bottom-[5.25rem] left-3 hidden max-w-[11rem] border-l-2 border-gold bg-ink/75 p-2 text-ivory backdrop-blur-sm transition-opacity duration-300 sm:bottom-24 sm:left-6 sm:max-w-xs sm:p-4" aria-label="Current department">
            <p id="sr-card-count" class="hidden text-[10px] uppercase tracking-[.22em] text-gold sm:block"></p>
            <h2 id="sr-card-title" class="text-lg leading-none sm:mt-1 sm:text-3xl"></h2>
            <p id="sr-card-tag" class="mt-2 hidden text-xs leading-5 text-ivory/75 sm:block"></p>
            <a id="sr-card-link" href="#" class="pointer-events-auto mt-2 hidden items-center gap-2 text-[10px] uppercase tracking-[.14em] text-gold hover:text-ivory sm:mt-3 sm:text-[11px] sm:tracking-[.16em]"><span class="max-w-[7.5rem] truncate sm:max-w-none"></span><svg viewBox="0 0 20 20" class="h-3.5 w-3.5 fill-none stroke-current" stroke-width="1.6" aria-hidden="true"><path d="M4 10h12m-4-4 4 4-4 4"/></svg></a>
        </aside>

        {{-- Department menu with floor plan --}}
        <div id="sr-menu" class="absolute bottom-[4.75rem] left-1/2 z-10 hidden max-h-[70vh] w-[min(22rem,calc(100vw-1.5rem))] -translate-x-1/2 overflow-y-auto border border-ivory/20 bg-ink/95 text-ivory shadow-2xl backdrop-blur sm:bottom-20" role="dialog" aria-label="Departments">
            <div class="flex items-center justify-between border-b border-ivory/10 px-4 py-3"><h2 class="text-xl">Departments</h2><button type="button" id="sr-menu-close" class="p-2 text-ivory/70 hover:text-ivory" aria-label="Close departments"><svg viewBox="0 0 24 24" class="h-5 w-5 fill-none stroke-current" stroke-width="1.6"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div>
            <svg id="sr-map" class="mx-auto my-3 w-[16rem] max-w-full" role="img" aria-label="Floor plan of the showroom"></svg>
            <ul id="sr-menu-list"></ul>
        </div>

        {{-- Controls: large touch targets --}}
        <nav id="sr-nav" class="absolute inset-x-0 bottom-0 hidden items-center justify-center gap-1.5 p-3 sm:gap-2" style="padding-bottom: max(.75rem, env(safe-area-inset-bottom))" aria-label="Showroom controls">
            <button type="button" data-nav="prev" class="sr-btn" aria-label="Previous department"><svg viewBox="0 0 20 20" class="h-5 w-5 fill-none stroke-current" stroke-width="1.7" aria-hidden="true"><path d="M12 4 6 10l6 6"/></svg></button>
            <button type="button" data-nav="menu" class="sr-btn !w-auto px-3 sm:px-4" aria-expanded="false" aria-haspopup="dialog"><svg viewBox="0 0 20 20" class="h-4 w-4 fill-none stroke-current" stroke-width="1.6" aria-hidden="true"><path d="M3 5h14M3 10h14M3 15h14"/></svg><span>Departments</span></button>
            <button type="button" data-nav="next" class="sr-btn" aria-label="Next department"><svg viewBox="0 0 20 20" class="h-5 w-5 fill-none stroke-current" stroke-width="1.7" aria-hidden="true"><path d="m8 4 6 6-6 6"/></svg></button>
            <button type="button" data-nav="tour" class="sr-btn !w-auto px-3 sm:px-4" aria-pressed="false" aria-label="Guided tour"><svg viewBox="0 0 20 20" class="h-4 w-4 fill-current" aria-hidden="true"><path d="M6 4l10 6-10 6z"/></svg><span data-label class="hidden min-[380px]:inline">Tour</span></button>
            <button type="button" data-nav="guide" class="sr-btn" aria-label="How to explore"><span class="text-base leading-none">?</span></button>
        </nav>

        {{-- Zoom for the scene: pinch with two fingers, scroll wheel, or these buttons --}}
        <div id="sr-zoom" class="absolute bottom-[5.25rem] right-3 z-[5] hidden flex-row-reverse gap-1.5 sm:bottom-24 sm:right-6" role="group" aria-label="Zoom the view">
            <button type="button" data-zoom="in" class="sr-btn !h-11 !w-11" aria-label="Zoom in"><svg viewBox="0 0 20 20" class="h-5 w-5 fill-none stroke-current" stroke-width="1.7" aria-hidden="true"><path d="M10 4v12M4 10h12"/></svg></button>
            <button type="button" data-zoom="out" class="sr-btn !h-11 !w-11" aria-label="Zoom out"><svg viewBox="0 0 20 20" class="h-5 w-5 fill-none stroke-current" stroke-width="1.7" aria-hidden="true"><path d="M4 10h12"/></svg></button>
            <button type="button" data-zoom="reset" class="sr-btn hidden !h-11 !w-11 text-[10px]" aria-label="Reset zoom">1×</button>
        </div>

        {{-- Full-screen photo viewer: tap the photo to zoom, drag to move around, arrows for the next photo --}}
        <div id="sr-lb" class="absolute inset-0 z-[25] hidden flex-col bg-ink/95 text-ivory" role="dialog" aria-modal="true" aria-label="Photo viewer">
            <div class="flex items-center justify-between gap-2 p-3">
                <span id="sr-lb-count" class="text-[11px] uppercase tracking-[.2em] text-ivory/70"></span>
                <div class="flex gap-1.5">
                    <button type="button" data-lb="out" class="sr-btn !h-11 !w-11" aria-label="Zoom out"><svg viewBox="0 0 20 20" class="h-5 w-5 fill-none stroke-current" stroke-width="1.7" aria-hidden="true"><path d="M4 10h12"/></svg></button>
                    <button type="button" data-lb="in" class="sr-btn !h-11 !w-11" aria-label="Zoom in"><svg viewBox="0 0 20 20" class="h-5 w-5 fill-none stroke-current" stroke-width="1.7" aria-hidden="true"><path d="M10 4v12M4 10h12"/></svg></button>
                    <button type="button" data-lb="close" class="sr-btn !h-11 !w-11" aria-label="Close photo viewer"><svg viewBox="0 0 24 24" class="h-5 w-5 fill-none stroke-current" stroke-width="1.6" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
                </div>
            </div>
            <div id="sr-lb-scroll" class="flex min-h-0 flex-1 overflow-auto bg-[#e8e0d1] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" style="touch-action: pan-x pan-y pinch-zoom"><img id="sr-lb-img" src="" alt="" class="m-auto block max-w-none cursor-zoom-in select-none" draggable="false"></div>
            <div class="flex items-center justify-between gap-2 p-3" style="padding-bottom: max(.75rem, env(safe-area-inset-bottom))">
                <button type="button" data-lb="prev" class="sr-btn" aria-label="Previous photo"><svg viewBox="0 0 20 20" class="h-5 w-5 fill-none stroke-current" stroke-width="1.7" aria-hidden="true"><path d="M12 4 6 10l6 6"/></svg></button>
                <p class="text-center text-[11px] uppercase tracking-[.16em] text-ivory/60">Tap the photo to zoom</p>
                <button type="button" data-lb="next" class="sr-btn" aria-label="Next photo"><svg viewBox="0 0 20 20" class="h-5 w-5 fill-none stroke-current" stroke-width="1.7" aria-hidden="true"><path d="m8 4 6 6-6 6"/></svg></button>
            </div>
        </div>

        {{-- First-visit guide (also reopened with ?) --}}
        <div id="sr-guide" class="absolute inset-0 z-20 hidden bg-ink/75 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="sr-guide-title">
            <div class="flex h-full items-center justify-center p-4">
                <div class="w-full max-w-md border border-gold/40 bg-ink p-6 text-ivory shadow-2xl">
                    <p class="eyebrow !text-gold">Navigation guide</p>
                    <h2 id="sr-guide-title" class="mt-2 text-3xl">How to explore</h2>
                    <ul id="sr-guide-text" class="mt-4 space-y-2.5 text-sm leading-6 text-ivory/85"></ul>
                    <button type="button" id="sr-guide-close" class="btn-gold mt-6 w-full">Got it</button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    @vite(['resources/js/showroom-loader.js'])
@endpush
