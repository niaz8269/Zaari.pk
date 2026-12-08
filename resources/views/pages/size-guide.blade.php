@extends('layouts.app')
@section('title', 'Size Guide')
@section('description', 'Find your ZAARI size. EU, UK, US and foot-length conversions for men and women, plus how to measure your foot.')

@section('content')
<div class="container-z max-w-3xl pt-10 lg:pt-16">
    <h1 class="text-4xl lg:text-5xl">Size guide</h1>
    <p class="mt-3 text-sm text-mute">ZAARI sizes are listed in EU. Measure your foot and use the chart for your range.</p>
    @foreach($guides as $g)
    <section class="mt-10">
        <h2 class="text-2xl">{{ $g->name }}</h2>
        @if($g->unit_note)<p class="mt-1 text-xs text-mute">{{ $g->unit_note }}</p>@endif
        <div class="mt-4 overflow-x-auto border border-line bg-white">
            <table class="w-full text-center text-sm">
                <thead class="bg-beige/50 text-xs uppercase tracking-wider text-mute"><tr>@foreach($g->columns as $c)<th class="px-3 py-2.5 font-medium">{{ $c }}</th>@endforeach</tr></thead>
                <tbody>@foreach($g->rows as $row)<tr class="border-t border-line">@foreach($row as $cell)<td class="px-3 py-2.5">{{ $cell }}</td>@endforeach</tr>@endforeach</tbody>
            </table>
        </div>
        @if($g->measure_help)<div class="mt-5"><h3 class="!font-sans text-xs font-semibold uppercase tracking-widest">How to measure</h3><p class="mt-1.5 text-sm leading-6 text-charcoal">{{ $g->measure_help }}</p></div>@endif
        @if($g->fit_tips)<div class="mt-4"><h3 class="!font-sans text-xs font-semibold uppercase tracking-widest">Fit tips</h3><p class="mt-1.5 whitespace-pre-line text-sm leading-6 text-charcoal">{{ $g->fit_tips }}</p></div>@endif
    </section>
    @endforeach
</div>
@endsection