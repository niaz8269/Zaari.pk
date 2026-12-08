ZAARI

Thank you, {{ $order->customer_name }}. We have received your order {{ $order->number }}.

@foreach($order->items as $i)
{{ $i->name }} — {{ $i->color }} / {{ $i->size }} x {{ $i->quantity }}: Rs. {{ number_format($i->total) }}
@endforeach
Shipping: Rs. {{ number_format($order->shipping) }}
@if($order->cod_fee > 0)COD fee: Rs. {{ number_format($order->cod_fee) }}
@endif
Total: Rs. {{ number_format($order->total) }}

Payment: {{ config('zaari.payment_methods')[$order->payment_method] ?? $order->payment_method }}
Deliver to: {{ $order->full_address }}

Track: {{ route('order.track', $order->tracking_token) }}