ZAARI

Hi {{ $order->customer_name }}, your order {{ $order->number }} is now {{ $order->status }}.
@if($order->tracking_number)Courier: {{ $order->courier }} · Tracking: {{ $order->tracking_number }}@endif

Track: {{ route('order.track', $order->tracking_token) }}