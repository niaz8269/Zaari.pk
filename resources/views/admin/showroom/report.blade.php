@extends('admin.layout')
@section('title', 'Showroom report')
@section('content')
<h1 class="text-4xl">Showroom report</h1>
<p class="mt-1 text-sm text-mute">Anonymous usage of the virtual store. Visits are counted by a random per-tab id; no names, emails, phone numbers or addresses are collected.</p>
<div class="mt-5">@include('admin.showroom._nav')</div>
<form method="get" class="mb-5 flex flex-wrap items-end gap-2 border border-line bg-white p-3"><div><label class="label">From</label><input type="date" name="from" value="{{ $from->toDateString() }}" class="field !py-2"></div><div><label class="label">To</label><input type="date" name="to" value="{{ $to->toDateString() }}" class="field !py-2"></div><button class="btn-dark !px-5 !py-2.5">Apply</button></form>
<div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
@foreach([['Opened the page', $f['views']], ['Entered the showroom', $f['enters']], ['Entry rate', $rate === null ? '—' : $rate.'%'], ['Selected a shoe', $f['select']], ['Opened a product page', $f['view_product']], ['Added to bag', $f['add_to_cart']]] as [$l, $n])
<div class="border border-line bg-white p-3"><p class="text-[11px] uppercase tracking-wider text-mute">{{ $l }}</p><p class="mt-1 text-2xl font-medium tabular-nums">{{ $n }}</p></div>
@endforeach
</div>
<p class="mt-2 text-xs text-mute">Each figure counts distinct visits in the period. “Entry rate” is visits that entered the showroom divided by visits to the page. {{ $f['checkout_click'] }} visit(s) clicked through to checkout.</p>

<div class="mt-5 border border-line bg-white p-5"><h2 class="text-2xl">Orders that began in the showroom</h2>
    <p class="mt-2 text-sm"><span class="text-3xl font-medium tabular-nums">{{ $orderCount }}</span> order(s), Rs. {{ number_format($orderRevenue) }} · {{ $allOrders ? round($orderCount * 100 / $allOrders, 1) : 0 }}% of all {{ $allOrders }} order(s) in the period</p>
    <p class="mt-1 text-xs text-mute">An order counts when at least one item in it was added to the bag from the showroom. Cancelled and returned orders are left out.</p></div>

<div class="mt-5 grid gap-5 lg:grid-cols-3">
    <div class="border border-line bg-white p-5"><h2 class="text-2xl">Departments visited</h2><ul class="mt-3 divide-y divide-line text-sm">@forelse($sections as $s)<li class="flex justify-between py-1.5"><span>{{ $s->section }}</span><span class="text-mute">{{ $s->n }} visits · {{ $s->v }} people</span></li>@empty<li class="py-2 text-mute">No data yet.</li>@endforelse</ul></div>
    <div class="border border-line bg-white p-5"><h2 class="text-2xl">Most selected products</h2><ul class="mt-3 divide-y divide-line text-sm">@forelse($products as [$name, $n])<li class="flex justify-between py-1.5"><span>{{ $name }}</span><span class="text-mute">{{ $n }}</span></li>@empty<li class="py-2 text-mute">No data yet.</li>@endforelse</ul></div>
    <div class="border border-line bg-white p-5"><h2 class="text-2xl">Who enters</h2><p class="mt-3 text-sm">Devices: @forelse($devices as $d => $n){{ $d ?: 'unknown' }} {{ $n }}{{ ! $loop->last ? ' · ' : '' }}@empty none yet @endforelse</p><p class="mt-2 text-sm">Quality tiers: @forelse($tiers as $t => $n){{ $t ?: 'unknown' }} {{ $n }}{{ ! $loop->last ? ' · ' : '' }}@empty none yet @endforelse</p></div>
</div>
@endsection
