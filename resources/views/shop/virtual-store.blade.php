@extends('layouts.app')
@section('title', 'Virtual Store | ZAARI')
@section('description', 'Step inside the ZAARI virtual flagship store: a 3D showroom of real, inspected pairs. Prefer the normal shop? It is one click away.')

@section('content')
<div id="sr-root" data-departments='@json($departments)' data-wordmark="{{ asset('brand/zaari-wordmark-gold.png') }}">

    {{-- Landing: plain HTML, no 3D code is loaded until the visitor chooses to enter --}}
    <section class="relative overflow-hidden bg-ink text-ivory">
        <div class="pointer-events-none absolute inset-0" style="background: radial-gradient(60% 55% at 50% 38%, rgba(201,162,74,.22), transparent 70%), linear-gradient(180deg, #07080b 0%, #14120f 100%);"></div>
        <div class="pointer-events-none absolute inset-x-0 bottom-0 h-40 bg-gradient-to-t from-ink to-transparent"></div>
        <div class="container-z relative flex min-h-[78svh] flex-col items-center justify-center py-16 text-center">
            <img src="{{ asset('brand/zaari-wordmark-gold.svg') }}" alt="ZAARI" class="h-9 w-auto opacity-95 sm:h-11" width="220" height="44">
            <p class="eyebrow mt-8 !text-gold">The virtual store</p>
            <h1 class="mt-3 max-w-3xl text-5xl leading-[1.04] sm:text-6xl lg:text-7xl">Step inside ZAARI.</h1>
            <p class="mx-auto mt-5 max-w-xl text-base leading-7 text-ivory/80">Walk through a boutique of real, inspected pairs. Every shoe, price and size you see is live from our stock.</p>
            <div class="mt-9 flex flex-wrap items-center justify-center gap-3">
                <button type="button" id="sr-enter-main" data-sr-enter class="btn-gold group gap-3 !px-9 !py-4 shadow-lg shadow-black/30">Enter Showroom
                    <svg viewBox="0 0 20 20" class="h-4 w-4 fill-none stroke-current transition-transform duration-300 group-hover:translate-x-1" stroke-width="1.6" aria-hidden="true"><path d="M4 10h12m-4-4 4 4-4 4"/></svg></button>
                <a href="{{ route('collections.index') }}" class="btn border border-ivory/70 text-ivory hover:bg-ivory hover:text-ink">Explore Collections</a>
                <a href="{{ route('shop') }}" class="btn text-ivory/80 hover:text-gold">Continue Shopping</a>
            </div>
            <p id="sr-unsupported" class="mx-auto mt-6 hidden max-w-md text-sm text-gold" role="status"></p>
            <p class="mt-6 text-xs uppercase tracking-[.2em] text-ivory/50">Optional. The normal shop is always available.</p>
        </div>
    </section>

    {{-- Crawlable, screen-reader friendly list of what is inside --}}
    <section class="container-z py-14" aria-labelledby="sr-depts">
        <h2 id="sr-depts" class="rule text-3xl sm:text-4xl">Departments</h2>
        <ul class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
            @foreach($departments as $d)
            <li><a href="{{ url($d['link']) }}" class="block border border-line bg-white p-4 transition hover:border-ink"><span class="font-display text-xl">{{ $d['title'] }}</span><span class="mt-1 block text-xs text-mute">{{ $d['tagline'] }}</span></a></li>
            @endforeach
        </ul>
    </section>

    {{-- Full-screen stage (hidden until Enter) --}}
    <div id="sr-stage" class="fixed inset-0 z-[90] hidden bg-ink" role="dialog" aria-modal="true" aria-label="ZAARI virtual store" aria-hidden="true">
        <div id="sr-canvas" class="absolute inset-0"></div>

        <div id="sr-loader" class="absolute inset-0 flex flex-col items-center justify-center gap-5 bg-ink text-ivory">
            <img src="{{ asset('brand/zaari-symbol-gold.svg') }}" alt="" class="h-14 w-auto animate-pulse" width="56" height="56">
            <div class="h-px w-56 overflow-hidden bg-ivory/15"><div id="sr-bar" class="h-px origin-left bg-gold transition-transform duration-300" style="transform: scaleX(.04)"></div></div>
            <p id="sr-status" class="text-[11px] uppercase tracking-[.25em] text-ivory/70" role="status" aria-live="polite">Loading</p>
        </div>

        <div id="sr-error" class="absolute inset-0 hidden flex-col items-center justify-center gap-5 bg-ink px-6 text-center text-ivory">
            <p id="sr-error-text" class="max-w-md text-sm leading-6"></p>
            <div class="flex gap-3"><a href="{{ route('shop') }}" class="btn-gold">Continue Shopping</a><button type="button" data-sr-exit class="btn border border-ivory/60 text-ivory">Back</button></div>
        </div>

        <div id="sr-hud" class="pointer-events-none absolute inset-x-0 top-0 hidden items-start justify-between p-3 sm:p-5">
            <a href="{{ route('home') }}" class="pointer-events-auto"><img src="{{ asset('brand/zaari-wordmark-white.svg') }}" alt="ZAARI home" class="h-5 w-auto opacity-90"></a>
            <div class="pointer-events-auto flex items-center gap-2">
                <span id="sr-tier" class="hidden text-[10px] uppercase tracking-[.2em] text-ivory/60 sm:inline"></span>
                <a href="{{ route('shop') }}" class="hidden border border-ivory/40 bg-ink/50 px-3 py-2 text-[11px] uppercase tracking-[.16em] text-ivory backdrop-blur hover:bg-ivory hover:text-ink sm:inline-block">Normal shop</a>
                <button type="button" id="sr-exit" data-sr-exit class="border border-ivory/60 bg-ink/60 px-4 py-2 text-[11px] uppercase tracking-[.16em] text-ivory backdrop-blur transition hover:bg-ivory hover:text-ink focus-visible:outline-gold">Exit showroom</button>
            </div>
        </div>

        <button type="button" id="sr-skip" class="absolute bottom-5 right-5 hidden border border-ivory/50 bg-ink/60 px-4 py-2 text-[11px] uppercase tracking-[.16em] text-ivory backdrop-blur hover:bg-ivory hover:text-ink">Skip intro</button>
    </div>
</div>
@endsection

@push('scripts')
    @vite(['resources/js/showroom-loader.js'])
@endpush
