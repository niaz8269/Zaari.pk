<div style="font-family:Arial,sans-serif;max-width:560px;margin:auto;color:#171717">
<h2 style="letter-spacing:.2em;font-weight:400">ZAARI</h2><p>Hi {{ $order->customer_name }}, your order <strong>{{ $order->number }}</strong> is now <strong>{{ $order->status }}</strong>.</p>
@if($order->tracking_number)<p>Courier: {{ $order->courier }} · Tracking: {{ $order->tracking_number }}</p>@endif
<p><a href="{{ route('order.track', $order->tracking_token) }}">View order status</a></p>
<p style="color:#777;font-size:12px">Questions? {{ \App\Models\Setting::get('support_email') }}</p>
</div>