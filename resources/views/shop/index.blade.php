@extends('layouts.app')
@php $seoModel = $category ?? $collection ?? null; @endphp
@section('title', ($seoModel?->meta_title) ?: $title)
@if($seoModel?->meta_description)@section('description', $seoModel->meta_description)@elseif($intro)@section('description', \Illuminate\Support\Str::limit(strip_tags($intro), 155))@endif
@include('partials.seo-model', ['m' => $seoModel])
@if(!empty($seoNoindex))@section('noindex', '1')@endif
@if($term !== null && $products->isEmpty())@section('noindex', '1')@endif
@if($term !== null)@section('noindex', '1')@endif

@php
    $q = request()->query();
    $active = collect($q)->except(['page', 'sort', 'q'])->filter()->count();
    $sorts = ['newest' => 'Newest', 'popular' => 'Best selling', 'price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low', 'name' => 'Name'];
@endphp

@section('content')
@include('partials.zx', ['zx' => $term !== null && $term !== '' ? [['search', ['search_term' => mb_substr($term, 0, 80)]]] : array_merge([['view_item_list', ['item_list_name' => $title]]], $active > 0 ? [['filter_use', ['filter_count' => $active]]] : [])])
<div class="container-z pt-6" x-data="{ filters: false }">
    @include('partials.breadcrumbs', ['crumbs' => $breadcrumbs])

    <header class="mt-4 mb-8 flex flex-col gap-2 border-b border-line pb-6">
        <h1 data-split class="text-4xl lg:text-5xl">{{ $title }}</h1>
        @if($intro)<p class="max-w-2xl text-sm text-mute">{{ $intro }}</p>@endif
        @if($subcategories->isNotEmpty())
        <div class="mt-3 flex flex-wrap gap-2">
            @foreach($subcategories as $sc)<a href="{{ route('category.show', $sc->slug) }}" class="chip border border-line px-4 py-2.5 text-xs uppercase tracking-widest hover:border-ink">{{ $sc->name }}</a>@endforeach
        </div>
        @endif
    </header>

    <div class="mb-6 flex items-center justify-between gap-3">
        <button type="button" class="btn-line !py-2.5 lg:hidden" @click="filters = true" :aria-expanded="filters" aria-controls="filter-panel"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M7 12h10M10 17h4"/></svg> Filter @if($active)<span class="flex h-5 min-w-5 items-center justify-center rounded-full bg-ink px-1 text-[10px] text-ivory">{{ $active }}</span>@endif</button>
        <p class="text-xs text-mute sm:text-sm">{{ $products->total() }} {{ Str::plural('product', $products->total()) }}</p>
        <form method="get" class="ml-auto flex items-center gap-2 text-sm">
            @foreach(collect($q)->except(['sort', 'page']) as $k => $v)
                @foreach((array) $v as $vv)<input type="hidden" name="{{ $k }}{{ is_array($v) ? '[]' : '' }}" value="{{ $vv }}">@endforeach
            @endforeach
            <label for="sort" class="sr-only text-mute sm:not-sr-only">Sort</label>
            <select id="sort" name="sort" onchange="this.form.requestSubmit()" class="field !w-auto !py-2">
                @foreach($sorts as $k => $l)<option value="{{ $k }}" @selected(request('sort', 'newest') === $k)>{{ $l }}</option>@endforeach
            </select>
        </form>
    </div>

    <div class="grid gap-10 lg:grid-cols-[250px_1fr]">
        {{-- Filters --}}
        <div id="filter-panel" class="filter-wrap fixed inset-0 z-50 lg:static lg:z-auto" style="display: none" x-show="filters" @keydown.escape.window="filters = false"
             x-transition:enter="ov-t" x-transition:enter-start="ov-closed" x-transition:leave="ov-t" x-transition:leave-end="ov-closed">
            <div class="ov-backdrop absolute inset-0 bg-ink/40 lg:hidden" @click="filters = false"></div>
            <form method="get" class="ov-panel ov-sheet-lg absolute inset-x-0 bottom-0 max-h-[88dvh] overflow-y-auto rounded-t-2xl bg-ivory p-6 pt-3 lg:static lg:max-h-none lg:overflow-visible lg:rounded-none lg:bg-transparent lg:p-0">
                <div class="lg:hidden" aria-hidden="true"><div class="sheet-grip"></div></div>
                @if($term !== null)<input type="hidden" name="q" value="{{ $term }}">@endif
                @if(request('sort'))<input type="hidden" name="sort" value="{{ request('sort') }}">@endif
                <div class="mb-4 flex items-center justify-between lg:hidden"><h2 class="text-2xl">Filters</h2><button type="button" class="flex h-11 w-11 items-center justify-center" @click="filters = false" aria-label="Close filters">✕</button></div>

                <fieldset class="border-b border-line pb-5">
                    <legend class="eyebrow mb-3">For</legend>
                    @foreach(['men' => 'Men', 'women' => 'Women', 'unisex' => 'Unisex'] as $k => $l)
                        <label class="flex cursor-pointer items-center gap-2.5 py-1.5 text-sm"><input type="radio" name="gender" value="{{ $k }}" @checked(request('gender') === $k)> {{ $l }}</label>
                    @endforeach
                    <label class="flex cursor-pointer items-center gap-2.5 py-1.5 text-sm"><input type="radio" name="gender" value="" @checked(!request('gender'))> All</label>
                </fieldset>

                @if($category === null && $collection === null)
                <fieldset class="border-b border-line py-5">
                    <legend class="eyebrow mb-3">Category</legend>
                    <select name="category" class="field !py-2" aria-label="Category"><option value="">All categories</option>@foreach($categories as $id => $n)<option value="{{ $id }}" @selected(request('category') == $id)>{{ $n }}</option>@endforeach</select>
                </fieldset>
                @endif

                @if($facets['sizes'])
                <fieldset class="border-b border-line py-5">
                    <legend class="eyebrow mb-3">Size (in stock)</legend>
                    <div class="grid grid-cols-4 gap-2">
                        @foreach($facets['sizes'] as $sz)
                            <label class="cursor-pointer"><input type="checkbox" name="size[]" value="{{ $sz->slug }}" class="peer sr-only" @checked(in_array($sz->slug, (array) request('size')))>
                                <span class="chip block border border-line bg-white py-2.5 text-center text-sm peer-checked:border-ink peer-checked:bg-ink peer-checked:text-ivory peer-focus-visible:outline">{{ $sz->value }}</span></label>
                        @endforeach
                    </div>
                </fieldset>
                @endif

                @if($facets['colors'])
                <fieldset class="border-b border-line py-5">
                    <legend class="eyebrow mb-3">Colour</legend>
                    <div class="flex flex-wrap gap-3">
                        @foreach($facets['colors'] as $c)
                            <label class="cursor-pointer" title="{{ $c->value }}"><input type="checkbox" name="color[]" value="{{ $c->slug }}" class="peer sr-only" @checked(in_array($c->slug, (array) request('color')))>
                                <span class="card-swatch block h-8 w-8 rounded-full border border-line ring-offset-2 ring-offset-ivory peer-checked:ring-2 peer-checked:ring-ink peer-focus-visible:ring-2 peer-focus-visible:ring-gold-deep" style="background: {{ $c->hex }}"></span><span class="sr-only">{{ $c->value }}</span></label>
                        @endforeach
                    </div>
                </fieldset>
                @endif

                @if($facets['materials'])
                <fieldset class="border-b border-line py-5">
                    <legend class="eyebrow mb-3">Material</legend>
                    @foreach($facets['materials'] as $m)
                        <label class="flex cursor-pointer items-center gap-2.5 py-1.5 text-sm"><input type="checkbox" name="material[]" value="{{ $m->slug }}" @checked(in_array($m->slug, (array) request('material')))> {{ $m->value }}</label>
                    @endforeach
                </fieldset>
                @endif

                <fieldset class="border-b border-line py-5">
                    <legend class="eyebrow mb-3">Price (Rs.)</legend>
                    <div class="flex items-center gap-2">
                        <input type="number" name="min" value="{{ request('min') }}" min="0" placeholder="{{ $facets['lo'] }}" class="field !py-2" aria-label="Minimum price">
                        <span>–</span>
                        <input type="number" name="max" value="{{ request('max') }}" min="0" placeholder="{{ $facets['hi'] }}" class="field !py-2" aria-label="Maximum price">
                    </div>
                </fieldset>

                <fieldset class="py-5">
                    <legend class="eyebrow mb-3">Availability</legend>
                    <label class="flex cursor-pointer items-center gap-2.5 py-1.5 text-sm"><input type="checkbox" name="in_stock" value="1" @checked(request()->boolean('in_stock'))> In stock only</label>
                    <label class="flex cursor-pointer items-center gap-2.5 py-1.5 text-sm"><input type="checkbox" name="sale" value="1" @checked(request()->boolean('sale'))> On sale</label>
                </fieldset>

                <div class="sticky bottom-0 -mx-6 mt-4 flex gap-2 border-t border-line bg-ivory px-6 py-4 lg:static lg:mx-0 lg:border-0 lg:bg-transparent lg:p-0">
                    <button class="btn-dark flex-1 !px-4 !py-2.5">Apply</button>
                    <a href="{{ url()->current() }}" class="btn-line !px-4 !py-2.5">Reset</a>
                </div>
            </form>
        </div>

        {{-- Grid --}}
        <div>
            @if(!empty($searchCorrected))
                <p class="mb-5 border-l-2 border-gold bg-white px-4 py-3 text-sm" role="status">Showing results for <strong>{{ $searchCorrected }}</strong>. <a class="underline" href="{{ route('search', ['q' => $term, 'exact' => 1]) }}">Search instead for “{{ $term }}”</a></p>
            @endif
            @if($products->isEmpty())
                <div class="border border-line bg-white p-12 text-center" data-reveal="scale">
                    <h2 class="text-3xl">{{ $term !== null ? 'No results found' : 'No products match your filters' }}</h2>
                    <p class="mx-auto mt-2 max-w-md text-sm text-mute">{{ $term !== null ? 'Check the spelling, try a more general word, or browse our collections.' : 'Try removing a filter or two.' }}</p>
                    <div class="mt-6 flex justify-center gap-3"><a href="{{ route('shop') }}" class="btn-dark">Shop all</a><a href="{{ route('collections.index') }}" class="btn-line">Collections</a></div>
                </div>
            @else
                <div class="grid grid-cols-2 gap-x-4 gap-y-10 md:grid-cols-3" data-stagger>
                    @foreach($products as $p)@include('partials.product-card', ['p' => $p])@endforeach
                </div>
                {{ $products->links() }}
            @endif
        </div>
    </div>
</div>
@endsection
