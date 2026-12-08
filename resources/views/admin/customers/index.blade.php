@extends('admin.layout')
@section('title', 'Customers')
@section('content')
<h1 class="text-4xl">Customers</h1>
<form method="get" class="mt-5 flex flex-wrap gap-2 text-sm"><input name="q" value="{{ request('q') }}" placeholder="Name, email or phone" class="field !w-64 !py-2">
    <select name="segment" class="field !w-auto !py-2"><option value="">All customers</option>@foreach(['vip' => 'VIP (spent Rs. 50,000+)', 'repeat' => 'Repeat (2+ orders)', 'new' => 'New (last 30 days)', 'no_orders' => 'No orders yet', 'marketing' => 'Marketing consent'] as $k => $l)<option value="{{ $k }}" @selected(request('segment') === $k)>{{ $l }}</option>@endforeach</select><button class="btn-dark !py-2">Filter</button></form>
<div class="mt-5 overflow-x-auto border border-line bg-white"><table class="w-full text-left text-sm"><thead class="bg-beige/50 text-xs uppercase tracking-wider text-mute"><tr><th class="px-4 py-3">Customer</th><th>Phone</th><th>Orders</th><th>Spent</th><th>Joined</th><th>Status</th></tr></thead>
<tbody>@forelse($customers as $c)<tr class="border-t border-line"><td class="px-4 py-3"><a class="font-medium underline" href="{{ route('admin.customers.show', $c) }}">{{ $c->name }}</a><p class="text-xs text-mute">{{ $c->email }}</p></td><td>{{ $c->phone }}</td><td>{{ $c->orders_count }}</td><td>{{ pkr($c->spent ?? 0) }}</td><td>{{ $c->created_at->format('d M Y') }}</td><td>{{ $c->is_active ? 'Active' : 'Disabled' }}</td></tr>@empty<tr><td colspan="6" class="px-4 py-10 text-center text-mute">No customers yet.</td></tr>@endforelse</tbody></table></div>
{{ $customers->links() }}
@endsection
