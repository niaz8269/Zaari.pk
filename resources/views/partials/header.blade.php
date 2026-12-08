@if(setting('announcement'))
@php $annParts = array_values(array_filter(array_map('trim', preg_split('/\s*[·|•]\s*/u', (string) setting('announcement'))))); @endphp
<div class="marquee bg-ink py-2 text-[10px] font-medium uppercase tracking-[.18em] text-ivory sm:text-[11px]" role="note" aria-label="{{ setting('announcement') }}">
    <div class="marquee__track">
        @foreach([0, 1, 2, 3] as $rep)
            @foreach($annParts as $part)<span class="marquee__item" @if($rep) aria-hidden="true" @endif>{{ $part }} <span class="ml-[3.5rem] text-gold" aria-hidden="true">✦</span></span>@endforeach
        @endforeach
    </div>
</div>
@endif
@php $showVs = \App\Support\Showroom::enabled() && ! $headerMenu->contains(fn ($m) => str_contains($m->url, 'virtual-store')); @endphp
<header x-data="{ mega: null }" class="sticky top-0 z-30 border-b border-line bg-ivory/95 backdrop-blur" @mouseleave="mega = null">
    <div class="container-z flex h-16 items-center justify-between gap-4 lg:h-[76px]">
        <div class="flex items-center gap-2 lg:w-48">
            <button class="-ml-2 p-2 lg:hidden" @click="$store.ui.menuOpen = true" aria-label="Open menu">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path d="M3 7h18M3 12h18M3 17h18"/></svg>
            </button>
            <a href="{{ route('home') }}" class="shrink-0" aria-label="ZAARI home">
                <img src="{{ asset('brand/zaari-wordmark-white.svg') }}" alt="ZAARI" width="124" height="30" class="h-6 w-auto lg:h-7">
            </a>
        </div>

        <nav class="hidden flex-1 justify-center lg:flex" aria-label="Main">
            <ul class="flex h-full items-center gap-8">
                @foreach($headerMenu as $item)
                    @php
                        $cat = $megaCategories[$item->url] ?? null;
                        $isSale = str_contains(strtolower($item->label), 'sale');
                        $path = trim(parse_url($item->url, PHP_URL_PATH) ?? '', '/');
                        $isCurrent = $path !== '' && ! str_contains($item->url, '?') && request()->is($path, $path.'/*');
                    @endphp
                    <li class="flex h-full items-center" @if($cat && $cat->children->isNotEmpty()) @mouseenter="mega = {{ $item->id }}" @endif>
                        <a href="{{ url($item->url) }}" @if($isCurrent) aria-current="page" @endif
                           class="border-b border-transparent py-1 text-[12px] font-medium uppercase tracking-[.16em] transition hover:border-ink {{ $isSale ? 'text-sale' : '' }}"
                           @if($cat && $cat->children->isNotEmpty()) :class="mega === {{ $item->id }} && 'border-ink'" aria-haspopup="true" :aria-expanded="mega === {{ $item->id }}" @endif>{{ $item->label }}</a>
                    </li>
                @endforeach
                @if($showVs)
                    <li class="flex h-full items-center"><a href="{{ route('virtual-store', ['enter' => 1]) }}" @if(request()->routeIs('virtual-store')) aria-current="page" @endif class="flex items-center gap-1.5 border-b border-transparent py-1 text-[12px] font-medium uppercase tracking-[.16em] text-gold transition hover:border-gold">Virtual Store<span class="border border-gold/60 px-1 text-[9px] leading-4 tracking-[.1em]">3D</span></a></li>
                @endif
            </ul>
        </nav>

        <div class="flex items-center justify-end gap-1 lg:w-48">
            <button class="p-2" @click="$store.ui.searchOpen = true" aria-label="Search">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            </button>
            <a class="hidden p-2 sm:block" href="{{ auth()->check() ? route('account.dashboard') : route('login') }}" aria-label="Account">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4.5-6 8-6s7 2 8 6"/></svg>
            </a>
            <a class="hidden p-2 sm:block" href="{{ route('wishlist') }}" aria-label="Wishlist">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path d="M12 21s-8-5.2-8-11a4.6 4.6 0 0 1 8-3 4.6 4.6 0 0 1 8 3c0 5.8-8 11-8 11Z"/></svg>
            </a>
            <button class="relative p-2" @click="$dispatch('cart-open')" aria-label="Open bag">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path d="M5 8h14l-1 12H6L5 8Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/></svg>
                <span data-cart-badge x-show="$store.ui.cartCount > 0" x-cloak x-text="$store.ui.cartCount" class="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-gold-deep px-1 text-[10px] font-semibold text-white"></span>
            </button>
        </div>
    </div>

    {{-- Mega panel --}}
    @foreach($headerMenu as $item)
        @php $cat = $megaCategories[$item->url] ?? null; @endphp
        @if($cat && $cat->children->isNotEmpty())
        <div x-show="mega === {{ $item->id }}" x-cloak @mouseenter="mega = {{ $item->id }}"
             x-transition:enter="mega-t" x-transition:enter-start="mega-closed" x-transition:leave="mega-t" x-transition:leave-end="mega-closed"
             class="mega-panel absolute inset-x-0 top-full hidden border-b border-line bg-ivory shadow-xl lg:block">
            <div class="container-z grid grid-cols-[2fr_1fr] gap-10 py-10">
                <div>
                    <p class="eyebrow mb-4">{{ $cat->name }}</p>
                    <ul class="grid grid-cols-2 gap-x-8 gap-y-3 text-[15px]">
                        <li style="--n:0"><a class="link-u font-medium hover:text-gold-deep" href="{{ url($item->url) }}">All {{ $cat->name }}</a></li>
                        @foreach($cat->children as $child)
                            <li style="--n:{{ $loop->iteration }}"><a class="link-u hover:text-gold-deep" href="{{ route('category.show', $child->slug) }}">{{ $child->name }}</a></li>
                        @endforeach
                        <li style="--n:{{ $cat->children->count() + 1 }}"><a class="link-u hover:text-gold-deep" href="{{ route('shop', ['gender' => strtolower($cat->name), 'sort' => 'newest']) }}">New in {{ $cat->name }}</a></li>
                    </ul>
                </div>
                <a href="{{ url($item->url) }}" class="tile mega-img group relative block aspect-[4/3] overflow-hidden bg-beige">
                    @if($cat->image)<img src="{{ $cat->image_url }}" alt="" class="absolute inset-0 h-full w-full object-cover">@endif
                    <div class="absolute inset-0 bg-gradient-to-t from-ink/50 via-transparent"></div>
                    <span class="absolute bottom-4 left-4 text-[11px] font-medium uppercase tracking-[.2em] text-ivory">Shop {{ $cat->name }} →</span>
                </a>
            </div>
        </div>
        @endif
    @endforeach
</header>

{{-- Mobile menu --}}
<div x-data x-show="$store.ui.menuOpen" x-cloak @keydown.escape.window="$store.ui.menuOpen = false" class="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true" aria-label="Menu"
     x-transition:enter="ov-t" x-transition:enter-start="ov-closed" x-transition:leave="ov-t" x-transition:leave-end="ov-closed">
    <div class="ov-backdrop absolute inset-0 bg-ink/40" @click="$store.ui.menuOpen = false"></div>
    <div class="ov-panel ov-left absolute inset-y-0 left-0 flex w-[86%] max-w-sm flex-col overflow-y-auto bg-ivory p-6">
        <div class="mb-6 flex items-center justify-between">
            <img src="{{ asset('brand/zaari-wordmark-white.svg') }}" alt="ZAARI" class="h-5 w-auto">
            <button @click="$store.ui.menuOpen = false" aria-label="Close menu" class="p-2"><svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
        </div>
        <ul class="divide-y divide-line">
            @foreach($headerMenu as $item)
                @php $cat = $megaCategories[$item->url] ?? null; @endphp
                <li x-data="{ open: false }">
                    <div class="flex items-center justify-between">
                        <a href="{{ url($item->url) }}" class="block flex-1 py-4 text-sm font-medium uppercase tracking-[.14em]">{{ $item->label }}</a>
                        @if($cat && $cat->children->isNotEmpty())
                            <button @click="open = !open" class="p-3" :aria-expanded="open" aria-label="Toggle {{ $item->label }}"><span class="inline-block transition-transform duration-300" :class="open && 'rotate-45'">+</span></button>
                        @endif
                    </div>
                    @if($cat && $cat->children->isNotEmpty())
                    <div class="collapse-z" :class="open && 'is-open'"><ul class="space-y-3 pl-3 text-sm text-mute" :inert="!open">
                        @foreach($cat->children as $child)<li><a class="block py-0.5" href="{{ route('category.show', $child->slug) }}">{{ $child->name }}</a></li>@endforeach
                        <li class="pb-4"><a class="block py-0.5" href="{{ url($item->url) }}">View all {{ $item->label }}</a></li>
                    </ul></div>
                    @endif
                </li>
            @endforeach
            @if($showVs)
                <li><a href="{{ route('virtual-store', ['enter' => 1]) }}" class="flex items-center gap-2 py-4 text-sm font-medium uppercase tracking-[.14em] text-gold">Virtual Store<span class="border border-gold/60 px-1 text-[9px] leading-4">3D</span></a></li>
            @endif
        </ul>
        <div class="mt-8 space-y-3 text-sm">
            <a class="block" href="{{ auth()->check() ? route('account.dashboard') : route('login') }}">{{ auth()->check() ? 'My account' : 'Sign in / Register' }}</a>
            <a class="block" href="{{ route('wishlist') }}">Wishlist</a>
            <a class="block" href="{{ route('order.lookup') }}">Track order</a>
            <a class="block" href="{{ wa_link('Hello ZAARI') }}" target="_blank" rel="noopener">WhatsApp support</a>
        </div>
    </div>
</div>
