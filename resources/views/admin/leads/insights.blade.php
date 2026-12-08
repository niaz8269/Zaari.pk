@extends('admin.layout')
@section('title', 'Customer demand insights')
@section('content')
@php
    $block = function ($title, $rows, $unit = 'leads') {
        return compact('title', 'rows', 'unit');
    };
    $max = fn ($rows) => max(1, collect($rows)->max('n'));
@endphp
<h1 class="text-4xl">Customer demand insights</h1>
<p class="mt-2 border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900"><strong>This is interest, not sales.</strong> Everything below counts what people said they want when they signed up. Orders are shown separately, and only where labelled “sold”. Use it to guide sourcing, not as a sales forecast.</p>
@include('admin.leads._range', ['from' => $from, 'to' => $to])
<p class="mt-2 text-xs text-mute">{{ number_format($d['total']) }} lead(s) signed up {{ $from->format('d M Y') }} – {{ $to->format('d M Y') }}. Compared with {{ number_format($d['prev_total']) }} in the previous {{ $pfrom->diffInDays($pto) + 1 }} days ({{ $pfrom->format('d M') }} – {{ $pto->format('d M Y') }}).</p>

<div class="mt-4 border border-line bg-white p-5"><h2 class="text-2xl">What the numbers say</h2>
    <ul class="mt-2 list-disc space-y-1 pl-5 text-sm">@foreach($d['sentences'] as $s)<li>{{ $s }}</li>@endforeach</ul></div>

<div class="mt-5 grid gap-5 lg:grid-cols-2">
@foreach([['Most requested sizes', 'sizes'], ['Most requested brands', 'brands'], ['Most requested categories', 'categories'], ['Popular budgets', 'budgets'], ['Gender preference', 'genders']] as [$title, $k])
    <div class="border border-line bg-white p-5"><h2 class="text-2xl">{{ $title }}</h2>
        <table class="mt-3 w-full text-sm"><thead class="text-left text-[11px] uppercase tracking-wider text-mute"><tr><th class="py-1">Item</th><th class="py-1 w-1/3"></th><th class="py-1 text-right">Leads</th><th class="py-1 text-right">Share</th><th class="py-1 text-right">vs before</th>@if($k === 'brands')<th class="py-1 text-right">Sold</th>@endif</tr></thead><tbody>
        @foreach($d[$k] as $r)@if($r['n'] || $r['prev'])
        <tr class="border-t border-line"><td class="py-1.5">{{ $r['label'] }}</td>
            <td><div class="h-2 bg-beige"><div class="h-2 bg-gold" style="width: {{ round($r['n'] * 100 / $max($d[$k])) }}%"></div></div></td>
            <td class="py-1.5 text-right tabular-nums">{{ $r['n'] }}</td><td class="py-1.5 text-right tabular-nums">{{ $r['pct'] }}%</td>
            <td class="py-1.5 text-right tabular-nums {{ ($r['change'] ?? 0) > 0 ? 'text-ok' : (($r['change'] ?? 0) < 0 ? 'text-sale' : 'text-mute') }}">{{ $r['change'] === null ? ($r['n'] ? 'new' : '—') : (($r['change'] > 0 ? '+' : '').$r['change'].'%') }}</td>
            @if($k === 'brands')<td class="py-1.5 text-right tabular-nums" title="Units actually sold in the same period">{{ $d['sales_by_brand'][$r['key']] ?? 0 }}</td>@endif</tr>
        @endif @endforeach
        </tbody></table>
        @if($k === 'brands')<p class="mt-2 text-xs text-mute">“Sold” is real units from orders (not cancelled or returned), shown only for comparison with interest.</p>@endif
    </div>
@endforeach
    <div class="border border-line bg-white p-5"><h2 class="text-2xl">New leads per week</h2>
        <ul class="mt-3 space-y-1 text-sm">@php($wm = max(1, max($d['weekly'] ?: [1])))@foreach($d['weekly'] as $wk => $n)<li class="flex items-center gap-2"><span class="w-24 text-xs text-mute">{{ \Illuminate\Support\Carbon::parse($wk)->format('d M') }}</span><div class="h-2 flex-1 bg-beige"><div class="h-2 bg-ink" style="width: {{ round($n * 100 / $wm) }}%"></div></div><span class="w-8 text-right tabular-nums">{{ $n }}</span></li>@endforeach</ul></div>
</div>

<div class="mt-5 border border-line bg-white p-5"><h2 class="text-2xl">Unfulfilled demand right now</h2>
    <p class="mt-1 text-sm text-mute">Leads still waiting (not yet customers, not marked not interested) against units on the shop today. This is a live snapshot, not limited to the dates above.</p>
    <div class="mt-3 grid gap-5 md:grid-cols-2">
    @foreach([['By size', 'sizes'], ['By brand', 'brands']] as [$t, $g])
        <div><h3 class="text-lg">{{ $t }}</h3>
        <table class="mt-1 w-full text-sm"><thead class="text-left text-[11px] uppercase tracking-wider text-mute"><tr><th class="py-1">Item</th><th class="py-1 text-right">Waiting</th><th class="py-1 text-right">In stock</th><th class="py-1 text-right">Shortfall</th></tr></thead><tbody>
        @forelse($d['gaps'][$g] as $r)<tr class="border-t border-line"><td class="py-1.5">{{ $r['label'] }}</td><td class="py-1.5 text-right tabular-nums">{{ $r['waiting'] }}</td><td class="py-1.5 text-right tabular-nums">{{ $r['in_stock'] }}</td><td class="py-1.5 text-right tabular-nums {{ $r['gap'] ? 'font-medium text-sale' : 'text-ok' }}">{{ $r['gap'] ?: 'covered' }}</td></tr>
        @empty<tr><td colspan="4" class="py-3 text-mute">No waiting leads.</td></tr>@endforelse
        </tbody></table></div>
    @endforeach
    </div></div>
@endsection
