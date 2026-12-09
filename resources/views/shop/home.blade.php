@extends('layouts.app')
@section('og_image', $hero->first()?->image_url ?? asset('brand/zaari-wordmark-foil-on-ivory.jpg'))

@push('schema')
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => 'ZAARI', 'url' => url('/'), 'potentialAction' => ['@type' => 'SearchAction', 'target' => url('/search').'?q={search_term_string}', 'query-input' => 'required name=search_term_string']], JSON_UNESCAPED_SLASHES) !!}</script>
@endpush

@section('content')
@foreach($sections as $s)
    @switch($s->type)

    @case('hero')
        @if($hero->isNotEmpty())
        <section x-data="heroSlider({{ $hero->count() }})" @mouseenter="pause()" @mouseleave="resume()" @focusin="pause()" @focusout="resume()" class="relative bg-ink" aria-roledescription="carousel" aria-label="Featured">
            @foreach($hero as $n => $h)
            <div x-show="i === {{ $n }}" @if($n) x-cloak @endif x-transition:enter="transition-opacity duration-700" x-transition:enter-start="opacity-0" class="relative flex min-h-[78svh] items-end overflow-hidden lg:min-h-[86vh] lg:items-center">
                @if($h->image)
                    <picture>@if($h->image_mobile)<source media="(max-width: 767px)" srcset="{{ \App\Support\Media::srcset($h->image_mobile) ?: \App\Support\Media::url($h->image_mobile) }}" sizes="100vw">@endif<img src="{{ $h->image_url }}" {!! \App\Support\Media::set($h->image, '100vw') !!} alt="" data-parallax="0.06" class="hero-media absolute inset-x-0 -top-[8%] h-[116%] w-full object-cover" @if($n === 0) fetchpriority="high" @else loading="lazy" @endif></picture>
                @else
                    <div class="absolute inset-0 flex items-center justify-end bg-gradient-to-br from-charcoal to-ink"><img src="{{ asset('brand/zaari-symbol-gold.svg') }}" alt="" class="mr-[8%] hidden w-[34%] max-w-md opacity-20 lg:block"></div>
                @endif
                <div class="absolute inset-0 bg-gradient-to-t from-ink/90 via-ink/55 to-ink/10 lg:bg-gradient-to-r lg:from-ink/80 lg:via-ink/40 lg:to-transparent"></div>
                <div class="container-z relative py-14 lg:py-0">
                    <div class="hero-copy max-w-xl text-ivory">
                        @if($h->eyebrow)<p class="eyebrow flex items-center gap-3 !text-gold"><span class="h-px w-8 bg-gold" aria-hidden="true"></span>{{ $h->eyebrow }}</p>@endif
                        <{{ $n ? 'h2' : 'h1' }} data-split class="mt-4 text-5xl leading-[1.02] sm:text-6xl lg:text-7xl">{{ $h->title }}</{{ $n ? 'h2' : 'h1' }}>
                        @if($h->subtitle)<p class="mt-5 max-w-md text-base leading-7 text-ivory/85">{{ $h->subtitle }}</p>@endif
                        <div class="mt-8 flex flex-wrap items-center gap-x-6 gap-y-4">
                            @if($h->link)<a href="{{ url($h->link) }}" class="btn-gold group gap-3 shadow-lg shadow-black/20">{{ $h->cta_label ?: 'Shop now' }}<svg viewBox="0 0 20 20" class="h-4 w-4 fill-none stroke-current transition-transform duration-300 group-hover:translate-x-1" stroke-width="1.6" aria-hidden="true"><path d="M4 10h12m-4-4 4 4-4 4"/></svg></a>@endif
                            <a href="{{ route('shop') }}" class="link-u text-[12px] font-medium uppercase tracking-[.2em] text-ivory">Shop all</a>
                            @if(\App\Support\Showroom::enabled())<a href="{{ route('virtual-store', ['enter' => 1]) }}" class="link-u inline-flex items-center gap-2 text-[12px] font-medium uppercase tracking-[.2em] text-gold">Virtual store<span class="border border-gold/60 px-1 text-[9px] leading-4">3D</span></a>@endif
                        </div>
                        @unless(request()->cookie('zaari_lead'))
                        <button type="button" @click="$dispatch('lead-open')" class="mt-6 inline-flex max-w-[16rem] items-center gap-3 text-left text-[11px] leading-5 uppercase tracking-[.18em] text-ivory/80 transition hover:text-gold sm:max-w-none">
                            <span class="h-px w-6 shrink-0 bg-gold"></span>Get first access to new arrivals
                        </button>
                        @endunless
                    </div>
                </div>
                @if($h->image && $h->image_mobile)
                <div class="hero-float pointer-events-none absolute right-[7%] top-1/2 hidden w-[20%] max-w-[300px] -translate-y-1/2 xl:block" aria-hidden="true">
                    <div class="aspect-[4/5] overflow-hidden border border-ivory/25 shadow-2xl"><img src="{{ \App\Support\Media::url($h->image_mobile) }}" {!! \App\Support\Media::set($h->image_mobile, '(min-width:1024px) 22vw, 60vw') !!} alt="" class="h-full w-full object-cover" loading="lazy"></div>
                </div>
                @endif
            </div>
            @endforeach
            <a href="#after-hero" class="scroll-cue absolute bottom-6 right-10 hidden text-[10px] uppercase tracking-[.3em] text-ivory/70 lg:block">Scroll</a>
            @if($hero->count() > 1)
            <p class="pointer-events-none absolute bottom-4 left-4 text-[11px] tabular-nums tracking-[.3em] text-ivory/70 sm:left-6 lg:left-10" aria-hidden="true"><span class="text-ivory" x-text="String(i + 1).padStart(2, '0')"></span> / {{ str_pad((string) $hero->count(), 2, '0', STR_PAD_LEFT) }}</p>
            <div class="absolute inset-x-0 bottom-1 flex justify-center gap-1">
                @foreach($hero as $n => $h)
                <button type="button" @click="go({{ $n }})" class="group/dot flex h-11 items-center px-1" :aria-current="i === {{ $n }}" aria-label="Show slide {{ $n + 1 }}"><span class="hero-dot block h-0.5" :class="i === {{ $n }} ? 'w-10 bg-gold' : 'w-6 bg-ivory/50'"></span></button>
                @endforeach
            </div>
            @endif
        </section>
        <div id="after-hero" class="scroll-mt-24"></div>
        <div class="border-b border-line bg-ivory">
            <ul class="container-z grid grid-cols-2 divide-x divide-line text-center sm:grid-cols-4">
                @foreach([['Nationwide delivery', 'Across Pakistan', 'M3 7h11v9H3zM14 10h4l3 3v3h-7zM7 19a1.5 1.5 0 1 0 0-.01M17 19a1.5 1.5 0 1 0 0-.01'], ['Cash on delivery', 'Pay when it arrives', 'M3 8h18v10H3zM3 11h18M7 15h3'], ['Easy size exchange', setting('exchange_window_days', 7).' days to swap', 'M4 9h13l-3-3M20 15H7l3 3'], ['WhatsApp support', 'Chat with us anytime', 'M4 5h16v11H9l-5 4z']] as [$t, $sub, $icon])
                <li class="px-3 py-4 sm:py-5">
                    <svg viewBox="0 0 24 24" class="mx-auto h-5 w-5 fill-none stroke-gold-deep" stroke-width="1.4" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                    <p class="mt-1.5 text-[11px] font-medium uppercase tracking-[.16em]">{{ $t }}</p>
                    <p class="mt-0.5 text-xs text-mute">{{ $sub }}</p>
                </li>
                @endforeach
            </ul>
        </div>
        @if(\App\Support\Showroom::enabled())
        {{-- Entrance to the virtual store: plain HTML/CSS, no 3D code is loaded here --}}
        <a href="{{ route('virtual-store', ['enter' => 1]) }}" class="group relative block overflow-hidden bg-ink text-ivory" aria-label="Step inside the ZAARI virtual store">
            <div class="pointer-events-none absolute inset-0" style="background: radial-gradient(55% 90% at 50% 100%, rgba(201,162,74,.28), transparent 70%), linear-gradient(180deg, #0a0b0e, #17140f);"></div>
            <div class="pointer-events-none absolute inset-x-[8%] bottom-0 h-[46%] border-x border-t border-gold/40" style="background: linear-gradient(180deg, rgba(255,226,168,.10), rgba(255,226,168,.02));" aria-hidden="true"></div>
            <div class="container-z relative flex flex-col items-start justify-between gap-5 py-10 sm:flex-row sm:items-center sm:py-14">
                <div>
                    <p class="eyebrow flex items-center gap-3 !text-gold"><span class="h-px w-8 bg-gold" aria-hidden="true"></span>New: the virtual store</p>
                    <h2 class="mt-3 text-4xl leading-[1.05] sm:text-5xl">Step inside ZAARI.</h2>
                    <p class="mt-2 max-w-md text-sm leading-6 text-ivory/75">Walk through our showroom and see real, inspected pairs on the shelves. Optional, and the normal shop is always here.</p>
                    @if(!empty($showroomStats['pairs']))<p class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] uppercase tracking-[.18em] text-gold"><span>{{ $showroomStats['departments'] }} departments</span><span class="h-3 w-px bg-gold/40" aria-hidden="true"></span><span>{{ number_format($showroomStats['styles']) }} styles</span><span class="h-3 w-px bg-gold/40" aria-hidden="true"></span><span>{{ number_format($showroomStats['pairs']) }} pairs in stock</span></p>@endif
                </div>
                <span class="btn-gold shrink-0 gap-3 transition group-hover:bg-ivory group-hover:text-ink">Enter the showroom<svg viewBox="0 0 20 20" class="h-4 w-4 fill-none stroke-current transition-transform duration-300 group-hover:translate-x-1" stroke-width="1.6" aria-hidden="true"><path d="M4 10h12m-4-4 4 4-4 4"/></svg></span>
            </div>
        </a>
        @endif
        @endif
        @break

    @case('collections')
        @if($collections->isNotEmpty())
        <section class="container-z mt-16">
            <div class="mb-6 flex items-end justify-between" data-reveal="up">
                <div><h2 class="rule text-3xl sm:text-4xl">{{ $s->title ?: 'Shop by collection' }}</h2>@if($s->subtitle)<p class="mt-1 text-sm text-mute">{{ $s->subtitle }}</p>@endif</div>
                <a href="{{ route('collections.index') }}" class="link-u hidden text-xs font-medium uppercase tracking-[.18em] sm:block">All collections</a>
            </div>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4" data-stagger>
                @foreach($collections as $c)
                @php $wide = $loop->first && $collections->count() % 2 === 1; @endphp
                <div class="{{ $wide ? 'col-span-2 lg:col-span-1' : '' }}">
                <a href="{{ route('collections.show', $c->slug) }}" data-tilt="3" class="tile group relative block {{ $wide ? 'aspect-[16/10] lg:aspect-[4/5]' : 'aspect-[4/5]' }} overflow-hidden bg-beige">
                    @if($c->image)<img src="{{ $c->image_url }}" {!! \App\Support\Media::set($c->image, '(min-width:1024px) 33vw, 50vw') !!} alt="" class="absolute inset-0 h-full w-full object-cover" loading="lazy">@endif
                    <div class="absolute inset-0 bg-gradient-to-t from-ink/70 via-transparent"></div>
                    <div class="tile-copy absolute inset-x-0 bottom-0 p-4 text-ivory">
                        <h3 class="text-2xl">{{ $c->name }}</h3>
                        <span class="text-[10px] uppercase tracking-[.2em] text-ivory/80">@if($c->products_count){{ $c->products_count }} {{ Str::plural('style', $c->products_count) }}@else Explore @endif</span>
                    </div>
                </a>
                </div>
                @endforeach
            </div>
        </section>
        @endif
        @break

    @case('categories')
        @php $cats = $megaCategories->take(2); @endphp
        @if($cats->isNotEmpty())
        <section class="container-z mt-16">
            <div class="grid grid-cols-2 gap-3 lg:gap-4" data-stagger>
                @foreach($cats as $c)
                <div>
                <a href="{{ route('category.show', $c->slug) }}" data-tilt="2" class="tile group relative block aspect-square overflow-hidden bg-beige sm:aspect-[16/10]">
                    @if($c->image)<img src="{{ $c->image_url }}" {!! \App\Support\Media::set($c->image, '(min-width:1024px) 33vw, 50vw') !!} alt="" class="absolute inset-0 h-full w-full object-cover" loading="lazy">@endif
                    <div class="absolute inset-0 bg-gradient-to-t from-ink/60 via-transparent"></div>
                    <div class="tile-copy absolute inset-x-0 bottom-0 p-4 text-ivory lg:p-8">
                        <h3 class="text-3xl lg:text-5xl">{{ $c->name }}</h3>
                        <span class="mt-1 inline-block text-[11px] uppercase tracking-[.2em] border-b border-ivory/60 pb-0.5">Shop {{ strtolower($c->name) }}</span>
                    </div>
                </a>
                </div>
                @endforeach
            </div>
        </section>
        @endif
        @break

    @case('products')
        @php $set = $productSets[$s->id] ?? collect(); @endphp
        @if($set->isNotEmpty())
        <section class="container-z mt-16">
            <div class="mb-6 flex items-end justify-between gap-4" data-reveal="up">
                <div><h2 class="rule text-3xl sm:text-4xl">{{ $s->title }}</h2>@if($s->subtitle)<p class="mt-1 text-sm text-mute">{{ $s->subtitle }}</p>@endif</div>
                @if(!empty($s->config['link']))<a href="{{ url($s->config['link']) }}" class="link-u shrink-0 text-xs font-medium uppercase tracking-[.18em]">View all</a>@endif
            </div>
            <div class="grid grid-cols-2 gap-x-4 gap-y-10 lg:grid-cols-4" data-stagger>@foreach($set as $p)@include('partials.product-card', ['p' => $p])@endforeach</div>
        </section>
        @endif
        @break

    @case('promo')
        @if($promos->isNotEmpty())
        <section class="container-z mt-16 grid gap-3 {{ $promos->count() > 1 ? 'md:grid-cols-2' : '' }} lg:gap-4" data-stagger>
            @foreach($promos as $b)
            <div>
            <a href="{{ url($b->link ?: '/shop') }}" data-tilt="2" class="tile group relative flex min-h-[220px] items-center overflow-hidden bg-charcoal p-8 text-ivory lg:min-h-[280px]">
                @if($b->image)<img src="{{ $b->image_url }}" alt="" class="absolute inset-0 h-full w-full object-cover opacity-50" loading="lazy">@endif
                <div class="tile-copy relative">
                    @if($b->eyebrow)<p class="eyebrow !text-gold">{{ $b->eyebrow }}</p>@endif
                    <h3 class="mt-2 text-3xl lg:text-4xl">{{ $b->title }}</h3>
                    @if($b->subtitle)<p class="mt-2 text-sm text-ivory/80">{{ $b->subtitle }}</p>@endif
                    <span class="mt-4 inline-block border-b border-ivory pb-0.5 text-[11px] uppercase tracking-[.2em]">{{ $b->cta_label ?: 'Shop now' }}</span>
                </div>
            </a>
            </div>
            @endforeach
        </section>
        @endif
        @break

    @case('story')
        <section class="mt-16 bg-beige sm:mt-24">
            <div class="container-z grid items-center gap-8 py-14 sm:py-20 lg:grid-cols-2 lg:gap-12">
                @if(setting('brand_story_image'))<div class="aspect-[4/3] overflow-hidden" data-reveal="mask"><img src="{{ \App\Support\Media::url(setting('brand_story_image')) }}" alt="Shoemaker finishing a leather shoe by hand" class="h-full w-full object-cover" loading="lazy" width="2000" height="1100"></div>@else<div class="flex justify-center" data-reveal="scale"><img src="{{ asset('brand/zaari-symbol-gold.svg') }}" alt="ZAARI emblem" class="w-36 sm:w-48 lg:w-64" loading="lazy"></div>@endif
                <div class="max-w-lg" data-stagger>
                    <p class="eyebrow">Our story</p>
                    <h2 data-split class="mt-3 text-3xl sm:text-4xl lg:text-5xl">{{ setting('brand_story_title') }}</h2>
                    <p class="mt-5 text-[15px] leading-7 text-charcoal">{{ setting('brand_story_body') }}</p>
                    <div><a href="{{ route('page.show', 'about') }}" class="btn-line mt-8">About ZAARI</a></div>
                </div>
            </div>
        </section>
        @break

    @case('testimonials')
        @if($testimonials->isNotEmpty())
        <section class="container-z mt-16 sm:mt-24" x-data="slider()" aria-roledescription="carousel" aria-label="Customer testimonials">
            <div class="text-center" data-reveal="up"><h2 class="rule mb-8 text-3xl sm:text-4xl">{{ $s->title ?: 'What customers say' }}</h2></div>
            <div class="snap-x-z" x-ref="track" @scroll.passive.debounce.80ms="sync()" tabindex="0" data-reveal="up">
                @foreach($testimonials as $t)
                <figure class="border border-line bg-white p-6 sm:p-8">
                    <div class="text-gold" role="img" aria-label="{{ $t->rating }} out of 5">{{ str_repeat('★', $t->rating) }}</div>
                    <blockquote class="mt-3 text-[15px] leading-7">“{{ $t->quote }}”</blockquote>
                    <figcaption class="mt-4 text-xs uppercase tracking-widest text-mute">{{ $t->name }}@if($t->city), {{ $t->city }}@endif</figcaption>
                </figure>
                @endforeach
            </div>
            <div class="mt-6 flex items-center justify-center gap-3" x-show="canScroll" x-cloak>
                <button type="button" @click="move(-1)" :disabled="atStart" class="flex h-11 w-11 items-center justify-center rounded-full border border-line transition-colors hover:border-ink disabled:opacity-30" aria-label="Previous testimonials"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M15 5l-7 7 7 7"/></svg></button>
                <button type="button" @click="move(1)" :disabled="atEnd" class="flex h-11 w-11 items-center justify-center rounded-full border border-line transition-colors hover:border-ink disabled:opacity-30" aria-label="Next testimonials"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M9 5l7 7-7 7"/></svg></button>
            </div>
        </section>
        @endif
        @break

    @case('newsletter')
        <section class="container-z mt-16 sm:mt-24">
            <div class="mx-auto max-w-2xl border border-line bg-white p-8 text-center sm:p-10" data-reveal="scale">
                <h2 class="rule text-3xl sm:text-4xl">{{ $s->title }}</h2>
                <p class="mt-2 text-sm text-mute">{{ $s->subtitle }}</p>
                <form x-data="newsletterForm('home')" @submit.prevent="submit($el)" class="mx-auto mt-6 max-w-md text-left">
                    <div class="flex"><input type="email" x-model="email" required placeholder="Your email" aria-label="Email address" class="field">
                        <button class="btn-dark !px-6" :disabled="busy" :aria-busy="busy"><span x-show="!busy">Join</span><span x-show="busy" x-cloak class="spinner" aria-hidden="true"></span></button></div>
                    <label class="mt-3 flex items-start gap-2 text-[11px] text-mute"><input type="checkbox" x-model="consent" class="mt-0.5"> I agree to receive marketing emails. I can unsubscribe at any time.</label>
                    <p x-show="msg" x-cloak x-text="msg" class="mt-2 text-xs" :class="ok ? 'text-ok' : 'text-sale'" role="status"></p>
                </form>
            </div>
        </section>
        @break
    @endswitch
@endforeach

<div id="buybox-anchor"></div>
@endsection
