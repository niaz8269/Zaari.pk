@extends('admin.layout')
@section('title', 'Orders')
@section('content')
<div class="flex flex-wrap items-center justify-between gap-3"><h1 class="text-4xl">Orders</h1><a href="{{ route('admin.orders.export', request()->query()) }}" class="btn-line !py-2.5">Export CSV</a></div>
<form method="get" class="mt-5 flex flex-wrap gap-2 text-sm">
    <input name="q" value="{{ request('q') }}" placeholder="Order #, name, phone, email" class="field !w-64 !py-2">
    <select name="status" class="field !w-auto !py-2"><option value="">All statuses</option>@foreach(config('zaari.order_statuses') as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>@endforeach</select>
    <select name="payment" class="field !w-auto !py-2"><option value="">All payments</option>@foreach(config('zaari.payment_statuses') as $s)<option value="{{ $s }}" @selected(request('payment') === $s)>{{ str_replace('_', ' ', ucfirst($s)) }}</option>@endforeach</select>
    <select name="method" class="field !w-auto !py-2"><option value="">Any method</option>@foreach(config('zaari.payment_methods') as $k => $l)<option value="{{ $k }}" @selected(request('method') === $k)>{{ $l }}</option>@endforeach</select>
    <input type="date" name="from" value="{{ request('from') }}" class="field !w-auto !py-2" aria-label="From date"><input type="date" name="to" value="{{ request('to') }}" class="field !w-auto !py-2" aria-label="To date">
    <button class="btn-dark !py-2">Filter</button>
</form>
<div class="mt-5 overflow-x-auto border border-line bg-white">
    <table class="w-full text-left text-sm"><thead class="bg-beige/50 text-xs uppercase tracking-wider text-mute"><tr><th class="px-4 py-3">Order</th><th>Date</th><th>Customer</th><th>City</th><th>Payment</th><th>Status</th><th class="pr-4 text-right">Total</th></tr></thead>
    <tbody>@forelse($orders as $o)
        <tr class="border-t border-line"><td class="px-4 py-3"><a class="font-medium underline" href="{{ route('admin.orders.show', $o) }}">{{ $o->number }}</a><p class="text-xs text-mute">{{ $o->items_count }} items</p></td>
            <td>{{ $o->placed_at?->format('d M, H:i') }}</td><td>{{ $o->customer_name }}<p class="text-xs text-mute">{{ $o->phone }}</p></td><td>{{ $o->ship_city }}</td>
            <td>{{ config('zaari.payment_methods')[$o->payment_method] ?? $o->payment_method }}<p class="text-xs {{ $o->payment_status === 'awaiting_verification' ? 'text-sale' : 'text-mute' }}">{{ str_replace('_', ' ', $o->payment_status) }}</p></td>
            <td class="capitalize">{{ $o->status }}</td><td class="pr-4 text-right">{{ pkr($o->total) }}</td></tr>
    @empty<tr><td colspan="7" class="px-4 py-10 text-center text-mute">No orders match.</td></tr>@endforelse</tbody></table>
</div>
{{ $orders->links() }}
@endsection
