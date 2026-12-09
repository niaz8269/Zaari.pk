@extends('layouts.app')
@section('title', 'Order '.$order->number.' confirmed')
@section('noindex', '1')

@section('content')
@include('partials.zx', ['zx' => [['purchase', ['transaction_id' => $order->number, 'value' => (int) $order->total, 'shipping' => (int) $order->shipping, 'items' => $order->items->map(fn ($i) => ['item_id' => $i->sku, 'item_name' => $i->name, 'item_variant' => $i->size, 'price' => (int) $i->unit_price, 'quantity' => (int) $i->quantity])->values()->all()]]]])
<div class="container-z max-w-3xl pt-10 lg:pt-16">
    <div class="text-center">
        <div class="is-done mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-ok text-white"><svg class="check-draw h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></div>
        <p class="eyebrow mt-6">Order confirmed</p>
        <h1 class="mt-3 text-4xl lg:text-5xl">Thank you, {{ explode(' ', $order->customer_name)[0] }}.</h1>
        <p class="mx-auto mt-4 max-w-xl text-[15px] leading-7 text-charcoal">Your order <strong>{{ $order->number }}</strong> has been received. @if($order->email)A confirmation email is on its way to {{ $order->email }}.@else Save the tracking link below so you can follow your order.@endif</p>
    </div>

    @if($order->payment_method === 'bank_transfer' && $order->payment_status !== 'paid')
    <div class="mt-10 border border-gold bg-white p-6 sm:p-8">
        <h2 class="text-2xl">Complete your bank transfer</h2>
        <p class="mt-2 text-sm">Transfer <strong>{{ pkr($order->total) }}</strong> to the account below, then upload your receipt so we can verify it. Your order is reserved while we wait.</p>
        <dl class="mt-4 space-y-1.5 border-y border-line py-4 text-sm">
            <div class="flex justify-between"><dt class="text-mute">Bank</dt><dd class="font-medium">{{ setting('bank_name') }}</dd></div>
            <div class="flex justify-between"><dt class="text-mute">Account title</dt><dd class="font-medium">{{ setting('bank_account_title') }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="shrink-0 text-mute">Account / IBAN</dt><dd class="break-all font-mono text-[13px] font-medium">{{ setting('bank_account_number') }}</dd></div>
            <div class="flex justify-between"><dt class="text-mute">Reference</dt><dd class="font-mono font-medium">{{ $order->number }}</dd></div>
        </dl>
        <a href="{{ route('order.track', $order->tracking_token) }}#proof" class="btn-gold mt-5 w-full">Upload receipt</a>
    </div>
    @endif

    <div class="mt-10 border border-line bg-white p-6 sm:p-8">
        <h2 class="text-2xl">What happens next</h2>
        <ol class="mt-4 space-y-4 text-sm">
            <li class="flex gap-4"><span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-ink text-xs font-semibold text-ivory">1</span><div><p class="font-medium">We confirm your order</p><p class="text-mute">@if($order->payment_method === 'cod')Our team may call {{ $order->phone }} to confirm the details.@else We verify your payment and confirm the order.@endif</p></div></li>
            <li class="flex gap-4"><span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-ink text-xs font-semibold text-ivory">2</span><div><p class="font-medium">We pack and dispatch</p><p class="text-mute">You get an update when your order ships, with courier and tracking number.</p></div></li>
            <li class="flex gap-4"><span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-ink text-xs font-semibold text-ivory">3</span><div><p class="font-medium">Delivered to your door</p><p class="text-mute">{{ app(\App\Services\ShippingService::class)->etaText($quote) }}.@if($order->payment_method === 'cod') Pay {{ pkr($order->total) }} in cash on arrival.@endif</p></div></li>
        </ol>
    </div>

    <div class="mt-10 grid gap-8 md:grid-cols-2">
        <div class="border border-line bg-white p-6">
            <h2 class="text-2xl">Items</h2>
            <ul class="mt-3 divide-y divide-line">
                @foreach($order->items as $l)
                <li class="flex gap-3 py-3">
                    @if($l->image)<img src="{{ $l->image }}" alt="" class="h-16 w-14 bg-beige object-cover" loading="lazy">@endif
                    <div class="min-w-0 flex-1 text-sm"><p class="truncate font-medium">{{ $l->name }}</p><p class="text-xs text-mute">{{ $l->color }} · Size {{ $l->size }} × {{ $l->quantity }}</p></div>
                    <span class="text-sm">{{ pkr($l->total) }}</span>
                </li>
                @endforeach
            </ul>
            <dl class="mt-3 space-y-1.5 border-t border-line pt-3 text-sm">
                <div class="flex justify-between"><dt>Subtotal</dt><dd>{{ pkr($order->subtotal) }}</dd></div>
                @if($order->discount > 0)<div class="flex justify-between text-ok"><dt>Discount</dt><dd>−{{ pkr($order->discount) }}</dd></div>@endif
                <div class="flex justify-between"><dt>Shipping</dt><dd>{{ $order->shipping > 0 ? pkr($order->shipping) : 'Free' }}</dd></div>
                @if($order->cod_fee > 0)<div class="flex justify-between"><dt>COD fee</dt><dd>{{ pkr($order->cod_fee) }}</dd></div>@endif
                <div class="flex justify-between border-t border-line pt-2 text-base font-semibold"><dt>Total</dt><dd>{{ pkr($order->total) }}</dd></div>
            </dl>
        </div>
        <div class="border border-line bg-white p-6 text-sm">
            <h2 class="text-2xl">Delivery</h2>
            <p class="mt-3 leading-6">{{ $order->ship_name }}<br>{{ $order->full_address }}<br>{{ $order->ship_phone }}</p>
            <a href="{{ route('order.track', $order->tracking_token) }}" class="btn-dark mt-5 w-full">Track order</a>
            <a href="{{ route('shop') }}" class="btn-line mt-2 w-full">Continue shopping</a>
            @if(setting('whatsapp_number'))<a href="{{ wa_link('Hi ZAARI, regarding order '.$order->number) }}" target="_blank" rel="noopener" class="mt-4 block text-center text-xs uppercase tracking-widest underline underline-offset-4">Questions? WhatsApp us</a>@endif
        </div>
    </div>
</div>
@endsection
