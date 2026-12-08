@extends('admin.layout')
@section('title', $customer->name)
@section('content')
<a href="{{ route('admin.customers.index') }}" class="text-xs underline">← Customers</a>
<h1 class="mt-2 text-4xl">{{ $customer->name }}</h1>
<p class="text-sm text-mute">{{ $customer->email }} · {{ $customer->phone }} · Joined {{ $customer->created_at->format('d M Y') }} · Marketing consent: {{ $customer->marketing_consent ? 'yes' : 'no' }}</p>
<div class="mt-6 grid gap-6 xl:grid-cols-[2fr_1fr]">
    <section class="border border-line bg-white p-6"><h2 class="text-2xl">Orders ({{ $orders->count() }}) · lifetime {{ pkr($spent) }}</h2>
        <table class="mt-3 w-full text-left text-sm"><tbody>@forelse($orders as $o)<tr class="border-t border-line"><td class="py-2"><a class="underline" href="{{ route('admin.orders.show', $o) }}">{{ $o->number }}</a></td><td>{{ $o->placed_at?->format('d M Y') }}</td><td class="capitalize">{{ $o->status }}</td><td class="text-right">{{ pkr($o->total) }}</td></tr>@empty<tr><td class="py-4 text-mute">No orders.</td></tr>@endforelse</tbody></table></section>
    <section class="border border-line bg-white p-6"><h2 class="text-2xl">Account</h2>
        <form method="post" action="{{ route('admin.customers.update', $customer) }}" class="mt-3 space-y-3">@csrf @method('PUT')
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($customer->is_active)> Account active</label>
            <div><label class="label" for="admin_notes">Internal notes</label><textarea id="admin_notes" name="admin_notes" rows="5" class="field">{{ $customer->admin_notes }}</textarea></div>
            <button class="btn-dark w-full">Save</button></form>
        @if($customer->phone)<a class="mt-3 inline-block text-xs underline" target="_blank" href="{{ wa_link_to($customer->phone, 'Hi '.$customer->name.', ') }}">WhatsApp ↗</a>@endif</section>
</div>
@endsection
