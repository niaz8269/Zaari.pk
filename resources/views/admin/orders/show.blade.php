@extends('admin.layout')
@section('title', 'Order '.$order->number)
@section('content')
<a href="{{ route('admin.orders.index') }}" class="text-xs underline">← Orders</a>
<div class="mt-2 flex flex-wrap items-center justify-between gap-3"><h1 class="text-4xl">{{ $order->number }}</h1><a href="{{ route('admin.orders.invoice', $order) }}" target="_blank" class="btn-line !py-2.5">Invoice / print</a></div>
<p class="mt-1 text-sm text-mute">Placed {{ $order->placed_at?->format('d M Y, H:i') }} · Stock {{ $order->stock_deducted ? 'deducted' : 'not deducted' }}</p>

<div class="mt-6 grid gap-6 xl:grid-cols-[2fr_1fr]">
    <div class="space-y-6">
        <section class="border border-line bg-white p-6">
            <h2 class="text-2xl">Items</h2>
            <table class="mt-3 w-full text-left text-sm"><thead class="text-xs uppercase text-mute"><tr><th class="py-2">Item</th><th>SKU</th><th>Qty</th><th class="text-right">Total</th></tr></thead>
            <tbody>@foreach($order->items as $i)<tr class="border-t border-line"><td class="py-2">{{ $i->name }}<p class="text-xs text-mute">{{ $i->color }} / {{ $i->size }} @ {{ pkr($i->unit_price) }}</p></td><td class="text-xs">{{ $i->sku }}</td><td>{{ $i->quantity }}</td><td class="text-right">{{ pkr($i->total) }}</td></tr>@endforeach</tbody></table>
            <dl class="mt-3 ml-auto max-w-xs space-y-1 border-t border-line pt-3 text-sm"><div class="flex justify-between"><dt>Subtotal</dt><dd>{{ pkr($order->subtotal) }}</dd></div>@if($order->discount)<div class="flex justify-between"><dt>Discount {{ $order->coupon_code }}</dt><dd>−{{ pkr($order->discount) }}</dd></div>@endif<div class="flex justify-between"><dt>Shipping</dt><dd>{{ pkr($order->shipping) }}</dd></div>@if($order->cod_fee > 0)<div class="flex justify-between"><dt>COD fee</dt><dd>{{ pkr($order->cod_fee) }}</dd></div>@endif<div class="flex justify-between font-semibold"><dt>Total</dt><dd>{{ pkr($order->total) }}</dd></div></dl>
        </section>

        <section class="border border-line bg-white p-6">
            <h2 class="text-2xl">Payment</h2>
            <p class="mt-2 text-sm">{{ config('zaari.payment_methods')[$order->payment_method] ?? $order->payment_method }} · <strong class="capitalize">{{ str_replace('_', ' ', $order->payment_status) }}</strong></p>
            @foreach($order->payments as $pay)<p class="mt-1 text-xs text-mute">{{ pkr($pay->amount) }} · {{ $pay->status }}@if($pay->reference) · ref {{ $pay->reference }}@endif @if($pay->proof_path) · <a class="underline" target="_blank" href="{{ route('admin.orders.proof', $order) }}">View receipt</a>@endif</p>@endforeach
            @if($order->payment_method !== 'cod' && $order->payment_status !== 'paid')
            <form method="post" action="{{ route('admin.orders.payment', $order) }}" class="mt-4 flex flex-wrap gap-2">@csrf
                <input name="reference" class="field !w-56 !py-2" placeholder="Bank reference (optional)">
                <button name="decision" value="approve" class="btn-dark !py-2" onclick="return confirm('Confirm this payment has been received in the bank account?')">Mark payment verified</button>
                <button name="decision" value="reject" class="btn-line !py-2">Reject</button></form>
            @endif
            <p class="mt-3 text-xs text-mute">Online gateways are not connected; payments are only marked paid by staff after checking the bank account, or automatically on COD delivery.</p>
        </section>

        <section class="border border-line bg-white p-6"><h2 class="text-2xl">History</h2>
            <ul class="mt-3 space-y-2 text-sm">@foreach($order->histories as $h)<li class="flex gap-3"><span class="w-32 shrink-0 text-xs text-mute">{{ $h->created_at->format('d M H:i') }}</span><span><strong class="capitalize">{{ $h->status }}</strong>@if($h->note) — {{ $h->note }}@endif <span class="text-xs text-mute">{{ $h->user?->name }}</span></span></li>@endforeach</ul></section>
    </div>

    <aside class="space-y-6">
        <section class="border border-line bg-white p-6">
            <h2 class="text-2xl">Fulfilment</h2>
            @if($order->cancel_requested_at && in_array($order->status, ['confirmed', 'processing']))
            <div class="mt-3 border border-sale/30 bg-red-50 p-4 text-sm" role="alert">
                <p class="font-medium text-sale">Customer asked to cancel ({{ $order->cancel_requested_at->format('d M H:i') }})</p>
                @if($order->cancel_reason)<p class="mt-1">“{{ $order->cancel_reason }}”</p>@endif
                <form method="post" action="{{ route('admin.orders.cancel-request', $order) }}" class="mt-3 flex flex-wrap gap-2">@csrf
                    <button name="decision" value="approve" class="btn-dark !px-4 !py-2" onclick="return confirm('Cancel this order and return the stock?')">Approve and cancel</button>
                    <button name="decision" value="decline" class="btn-line !px-4 !py-2">Decline</button>
                </form>
            </div>
            @endif
            <form method="post" action="{{ route('admin.orders.update', $order) }}" class="mt-3 space-y-3">@csrf @method('PUT')
                <div><label class="label" for="status">Order status</label><select id="status" name="status" class="field">@foreach(config('zaari.order_statuses') as $s)<option value="{{ $s }}" @selected($order->status === $s)>{{ ucfirst($s) }}</option>@endforeach</select>
                    <p class="mt-1 text-xs text-mute">Cancelling restores stock. Delivered COD orders are marked paid.</p></div>
                <div><label class="label" for="note">Status note (optional)</label><input id="note" name="note" class="field"></div>
                <div><label class="label" for="courier">Courier</label><input id="courier" name="courier" class="field" value="{{ $order->courier }}" placeholder="e.g. TCS, Leopards, PostEx"></div>
                <div><label class="label" for="tracking_number">Tracking number</label><input id="tracking_number" name="tracking_number" class="field" value="{{ $order->tracking_number }}"></div>
                <div><label class="label" for="admin_note">Internal note</label><textarea id="admin_note" name="admin_note" rows="3" class="field">{{ $order->admin_note }}</textarea></div>
                <button class="btn-dark w-full">Update order</button>
            </form>
        </section>
        <section class="border border-line bg-white p-6 text-sm">
            <h2 class="text-2xl">Customer</h2>
            <p class="mt-2">{{ $order->customer_name }}@if($order->user)<a class="ml-2 text-xs underline" href="{{ route('admin.customers.show', $order->user) }}">profile</a>@else<span class="ml-2 text-xs text-mute">(guest)</span>@endif</p>
            <p class="text-mute">{{ $order->phone }}<br>{{ $order->email }}</p>
            <a class="mt-2 inline-block text-xs underline" target="_blank" href="{{ wa_link_to($order->phone, 'Hi '.$order->customer_name.', this is ZAARI regarding order '.$order->number) }}">Message on WhatsApp ↗</a>
            <h3 class="mt-5 !font-sans text-xs font-semibold uppercase tracking-wider">Ship to</h3>
            <p class="mt-1 leading-6">{{ $order->ship_name }}<br>{{ $order->full_address }}<br>{{ $order->ship_phone }}</p>
            @if($order->customer_note)<h3 class="mt-5 !font-sans text-xs font-semibold uppercase tracking-wider">Customer note</h3><p class="mt-1">{{ $order->customer_note }}</p>@endif
        </section>
        @if($order->returnRequests->isNotEmpty())<section class="border border-line bg-white p-6 text-sm"><h2 class="text-2xl">Returns</h2>@foreach($order->returnRequests as $r)<p class="mt-2"><a class="underline" href="{{ route('admin.returns.show', $r) }}">{{ $r->number }}</a> · {{ $r->type }} · {{ $r->status }}</p>@endforeach</section>@endif
    </aside>
</div>
@endsection
