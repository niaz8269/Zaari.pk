<div style="font-family:Arial,sans-serif;max-width:560px;margin:auto;color:#171717">
<h2 style="letter-spacing:.2em;font-weight:400">ZAARI</h2><p>Thank you, {{ $order->customer_name }}. We have received your order <strong>{{ $order->number }}</strong>.</p>
<table width="100%" cellpadding="6" style="border-top:1px solid #e8e0d1">
@foreach($order->items as $i)
<tr><td>{{ $i->name }} — {{ $i->color }} / {{ $i->size }} × {{ $i->quantity }}</td><td align="right">Rs. {{ number_format($i->total) }}</td></tr>
@endforeach
<tr><td>Shipping</td><td align="right">Rs. {{ number_format($order->shipping) }}</td></tr>
@if($order->cod_fee > 0)<tr><td>COD fee</td><td align="right">Rs. {{ number_format($order->cod_fee) }}</td></tr>@endif
<tr><td><strong>Total</strong></td><td align="right"><strong>Rs. {{ number_format($order->total) }}</strong></td></tr>
</table>
<p>Payment: {{ config('zaari.payment_methods')[$order->payment_method] ?? $order->payment_method }}.
@if($order->payment_method==='bank_transfer') Please transfer to {{ \App\Models\Setting::get('bank_name') }}, {{ \App\Models\Setting::get('bank_account_title') }}, {{ \App\Models\Setting::get('bank_account_number') }} and send us the receipt, quoting your order number.@endif</p>
<p>Deliver to: {{ $order->full_address }}</p>
<p><a href="{{ route('order.track', $order->tracking_token) }}">View order status</a></p>
<p style="color:#777;font-size:12px">Questions? {{ \App\Models\Setting::get('support_email') }}</p>
</div>