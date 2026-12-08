@extends('account.layout')
@section('title', 'Order '.$order->number)
@section('heading', 'Order '.$order->number)
@section('account')
@if($errors->has('cancel'))<p class="err mb-3">{{ $errors->first('cancel') }}</p>@endif
<div class="border border-line bg-white p-6 text-sm">
    <p class="flex flex-wrap gap-x-8 gap-y-1"><span>Status: <strong class="capitalize">{{ $order->status }}</strong></span><span>Payment: {{ config('zaari.payment_methods')[$order->payment_method] }} ({{ str_replace('_', ' ', $order->payment_status) }})</span><span>Placed {{ $order->placed_at?->format('d M Y') }}</span></p>
    @if($order->tracking_number)<p class="mt-2">Courier: {{ $order->courier }} · Tracking: <strong>{{ $order->tracking_number }}</strong></p>@endif
    <ul class="mt-4 divide-y divide-line">@foreach($order->items as $i)<li class="flex justify-between gap-4 py-2.5"><span>{{ $i->name }} · {{ $i->color }} / {{ $i->size }} × {{ $i->quantity }}</span><span>{{ pkr($i->total) }}</span></li>@endforeach</ul>
    <dl class="mt-3 space-y-1 border-t border-line pt-3"><div class="flex justify-between"><dt>Subtotal</dt><dd>{{ pkr($order->subtotal) }}</dd></div>@if($order->discount)<div class="flex justify-between"><dt>Discount</dt><dd>−{{ pkr($order->discount) }}</dd></div>@endif<div class="flex justify-between"><dt>Shipping</dt><dd>{{ pkr($order->shipping) }}</dd></div><div class="flex justify-between font-semibold"><dt>Total</dt><dd>{{ pkr($order->total) }}</dd></div></dl>
    <p class="mt-4 text-mute">Deliver to: {{ $order->ship_name }}, {{ $order->full_address }}</p>
</div>
<div class="mt-5 flex flex-wrap gap-3">
    @if(in_array($order->status, ['pending', 'confirmed']))<form method="post" action="{{ route('account.order.cancel', $order->number) }}" onsubmit="return confirm('Cancel this order?')">@csrf<button class="btn-line !py-2.5">Cancel order</button></form>@endif
    @if(setting('returns_enabled') && $order->returnWindowOpen())<a href="{{ route('account.returns.create', $order->number) }}" class="btn-dark !py-2.5">Request return / exchange</a>@endif
    <a href="{{ route('order.track', $order->tracking_token) }}" class="btn-line !py-2.5">Tracking page</a>
</div>
@if($order->returnRequests->isNotEmpty())
<h2 class="mt-8 text-2xl">Return & exchange requests</h2>
@foreach($order->returnRequests as $r)<p class="mt-2 text-sm">{{ $r->number }} · <span class="capitalize">{{ $r->type }}</span> · <strong class="capitalize">{{ $r->status }}</strong>@if($r->admin_note) — {{ $r->admin_note }}@endif</p>@endforeach
@endif
@endsection
