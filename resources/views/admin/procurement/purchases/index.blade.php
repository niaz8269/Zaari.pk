@extends('admin.layout')
@section('title', 'Bulk purchases')
@section('content')
@php($st = config('zaari.procurement.purchase_statuses')) @php($ps = config('zaari.procurement.payment_statuses'))
<div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-4xl">Bulk purchases</h1><p class="mt-1 text-sm text-mute">{{ $totals->n ?? 0 }} lot(s) shown · landed cost {{ \App\Support\Money::format($totals->landed ?? 0) }} · paid {{ \App\Support\Money::format($totals->paid ?? 0) }}</p></div>
    <div class="flex gap-2"><a href="{{ route('admin.purchases.export', request()->query()) }}" class="btn-line !px-4 !py-2.5">Export CSV</a><a href="{{ route('admin.purchases.create') }}" class="btn-dark !px-5 !py-2.5">New purchase</a></div>
</div>
<form method="get" class="mt-5 grid gap-2 border border-line bg-white p-4 sm:grid-cols-2 lg:grid-cols-6">
    <input name="q" value="{{ request('q') }}" placeholder="Lot or supplier" class="field !py-2" aria-label="Search">
    <select name="supplier_id" class="field !py-2" aria-label="Supplier"><option value="">All suppliers</option>@foreach($suppliers as $id => $n)<option value="{{ $id }}" @selected(request('supplier_id') == $id)>{{ $n }}</option>@endforeach</select>
    <select name="status" class="field !py-2" aria-label="Status"><option value="">Any status</option>@foreach($st as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select>
    <select name="payment_status" class="field !py-2" aria-label="Payment"><option value="">Any payment</option>@foreach($ps as $k => $l)<option value="{{ $k }}" @selected(request('payment_status') === $k)>{{ $l }}</option>@endforeach</select>
    <input type="date" name="from" value="{{ request('from') }}" class="field !py-2" aria-label="From date"><input type="date" name="to" value="{{ request('to') }}" class="field !py-2" aria-label="To date">
    <div class="flex gap-2 sm:col-span-2 lg:col-span-6"><button class="btn-dark !px-5 !py-2">Filter</button><a href="{{ route('admin.purchases.index') }}" class="btn-line !px-5 !py-2">Reset</a></div>
</form>
<div class="mt-5 overflow-x-auto border border-line bg-white">
<table class="w-full min-w-[820px] text-sm"><thead class="bg-beige text-left text-xs uppercase tracking-wider"><tr><th class="p-3">Lot</th><th class="p-3">Supplier</th><th class="p-3">Date</th><th class="p-3">Status</th><th class="p-3 text-right">Bales</th><th class="p-3 text-right">Pairs exp.</th><th class="p-3 text-right">Landed cost</th><th class="p-3">Payment</th></tr></thead>
<tbody>
@forelse($purchases as $p)
<tr class="border-t border-line hover:bg-ivory/50"><td class="p-3"><a class="font-medium underline" href="{{ route('admin.purchases.show', $p) }}">{{ $p->lot_number }}</a></td><td class="p-3">{{ $p->supplier->name }}</td><td class="p-3">{{ $p->purchase_date->format('d M Y') }}</td><td class="p-3">{{ $st[$p->status] ?? $p->status }}</td><td class="p-3 text-right">{{ $p->bales_count }}</td><td class="p-3 text-right">{{ number_format($p->pairs_expected) }}</td><td class="p-3 text-right tabular-nums">{{ \App\Support\Money::format($p->landed_cost_pkr) }}</td><td class="p-3">{{ $ps[$p->payment_status] ?? $p->payment_status }}</td></tr>
@empty
<tr><td colspan="8" class="p-8 text-center text-mute">No purchases match. <a class="underline" href="{{ route('admin.purchases.create') }}">Register the first lot</a>.</td></tr>
@endforelse
</tbody></table></div>
<div class="mt-4">{{ $purchases->links() }}</div>
@endsection
