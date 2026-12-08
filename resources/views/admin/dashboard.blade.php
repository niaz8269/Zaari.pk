@extends('admin.layout')
@section('title', 'Dashboard')
@section('content')
@php $max = max(1, collect($trend)->max('revenue')); @endphp
<div class="flex flex-wrap items-end justify-between gap-3">
    <h1 class="text-4xl">Dashboard</h1>
    <form method="get" class="flex flex-wrap items-end gap-2 text-sm">
        <div><label class="label" for="from">From</label><input id="from" type="date" name="from" value="{{ $from->toDateString() }}" class="field !py-2"></div>
        <div><label class="label" for="to">To</label><input id="to" type="date" name="to" value="{{ $to->toDateString() }}" class="field !py-2"></div>
        <button class="btn-dark !py-2.5">Apply</button>
        <a href="{{ route('admin.dashboard', ['from' => now()->subDays(6)->toDateString()]) }}" class="btn-line !py-2.5">7 days</a>
    </form>
</div>

<div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    @foreach([['Revenue', pkr($stats['revenue']), 'excl. cancelled & returned'], ['Orders', $stats['orders'], $stats['pending'].' pending'], ['Average order value', pkr($stats['aov']), ''], ['Customers', $stats['customers'], '+'.$stats['new_customers'].' in range']] as [$l, $v, $s])
    <div class="border border-line bg-white p-5"><p class="text-xs uppercase tracking-wider text-mute">{{ $l }}</p><p class="mt-2 text-3xl font-display">{{ $v }}</p><p class="mt-1 text-xs text-mute">{{ $s }}</p></div>
    @endforeach
    <div class="border border-line bg-white p-5"><p class="text-xs uppercase tracking-wider text-mute">Completed</p><p class="mt-2 text-3xl font-display">{{ $stats['completed'] }}</p></div>
    <div class="border border-line bg-white p-5"><p class="text-xs uppercase tracking-wider text-mute">Cancelled</p><p class="mt-2 text-3xl font-display">{{ $stats['cancelled'] }}</p></div>
    <div class="border border-line bg-white p-5"><p class="text-xs uppercase tracking-wider text-mute">Units in stock</p><p class="mt-2 text-3xl font-display">{{ number_format($inv['units']) }}</p></div>
    <div class="border border-line bg-white p-5"><p class="text-xs uppercase tracking-wider text-mute">Low / out of stock</p><p class="mt-2 text-3xl font-display"><a href="{{ route('admin.inventory.index', ['filter' => 'low']) }}" class="text-sale">{{ $inv['low'] }}</a> / <a href="{{ route('admin.inventory.index', ['filter' => 'out']) }}">{{ $inv['out'] }}</a></p></div>
</div>

<div class="mt-6 border border-line bg-white p-5">
    <h2 class="text-2xl">Sales trend</h2>
    <div class="mt-4 flex h-44 items-end gap-[2px]" role="img" aria-label="Daily revenue chart">
        @foreach($trend as $t)<div class="group relative flex-1 bg-gold-deep/80 hover:bg-gold-deep" style="height: {{ max(1, $t['revenue'] / $max * 100) }}%"><span class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 whitespace-nowrap bg-ink px-2 py-1 text-[11px] text-ivory group-hover:block">{{ $t['date'] }}: {{ pkr($t['revenue']) }} ({{ $t['orders'] }})</span></div>@endforeach
    </div>
    <div class="mt-1 flex justify-between text-[11px] text-mute"><span>{{ $from->format('d M') }}</span><span>{{ $to->format('d M') }}</span></div>
</div>

<div class="mt-6 grid gap-6 xl:grid-cols-3">
    <div class="border border-line bg-white p-5 xl:col-span-2">
        <div class="flex justify-between"><h2 class="text-2xl">Recent orders</h2><a href="{{ route('admin.orders.index') }}" class="text-xs underline">All orders</a></div>
        <table class="mt-3 w-full text-left text-sm"><thead class="text-xs uppercase text-mute"><tr><th class="py-2">Order</th><th>Customer</th><th>Status</th><th class="text-right">Total</th></tr></thead>
        <tbody>@foreach($recent as $o)<tr class="border-t border-line"><td class="py-2"><a class="underline" href="{{ route('admin.orders.show', $o) }}">{{ $o->number }}</a></td><td>{{ $o->customer_name }}</td><td class="capitalize">{{ $o->status }}</td><td class="text-right">{{ pkr($o->total) }}</td></tr>@endforeach
        @if($recent->isEmpty())<tr><td colspan="4" class="py-6 text-center text-mute">No orders yet.</td></tr>@endif</tbody></table>
    </div>
    <div class="space-y-6">
        <div class="border border-line bg-white p-5"><h2 class="text-2xl">Best sellers</h2>
            <ul class="mt-3 divide-y divide-line text-sm">@forelse($best as $b)<li class="flex justify-between py-2"><span>{{ $b->name }}</span><span class="text-mute">{{ $b->qty }} sold</span></li>@empty<li class="py-3 text-mute">No sales in this range.</li>@endforelse</ul></div>
        <div class="border border-line bg-white p-5"><h2 class="text-2xl">Low stock</h2>
            <ul class="mt-3 divide-y divide-line text-sm">@forelse($low as $v)<li class="flex justify-between py-2"><span>{{ $v->product->name }} <span class="text-mute">({{ $v->label }})</span></span><span class="{{ $v->stock <= 0 ? 'text-sale' : '' }}">{{ $v->stock }}</span></li>@empty<li class="py-3 text-mute">All stocked.</li>@endforelse</ul></div>
    </div>
</div>
@endsection
