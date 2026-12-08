<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>Invoice {{ $order->number }}</title><meta name="robots" content="noindex">
<style>body{font-family:Arial,sans-serif;color:#171717;max-width:760px;margin:30px auto;padding:0 20px;font-size:14px}table{width:100%;border-collapse:collapse}th,td{padding:8px 6px;text-align:left;border-bottom:1px solid #ddd}th{font-size:11px;text-transform:uppercase;letter-spacing:.08em;color:#666}.r{text-align:right}h1{font-weight:400;letter-spacing:.3em;margin:0}.muted{color:#666}@media print{.noprint{display:none}}</style></head>
<body>
<p class="noprint"><button onclick="window.print()">Print</button></p>
<div style="display:flex;justify-content:space-between;align-items:flex-start"><div><img src="{{ asset('brand/zaari-wordmark-black.svg') }}" alt="ZAARI" height="26"><p class="muted">{{ setting('address') }}<br>{{ setting('support_email') }} · {{ setting('phone') }}</p></div>
<div class="r"><strong>INVOICE</strong><br>{{ $order->number }}<br>{{ $order->placed_at?->format('d M Y') }}</div></div>
<hr>
<div style="display:flex;justify-content:space-between"><div><strong>Bill / ship to</strong><br>{{ $order->ship_name }}<br>{{ $order->full_address }}<br>{{ $order->ship_phone }}</div>
<div class="r"><strong>Payment</strong><br>{{ config('zaari.payment_methods')[$order->payment_method] ?? $order->payment_method }}<br>{{ str_replace('_', ' ', ucfirst($order->payment_status)) }}</div></div>
<table style="margin-top:20px"><thead><tr><th>Item</th><th>SKU</th><th class="r">Price</th><th class="r">Qty</th><th class="r">Total</th></tr></thead><tbody>
@foreach($order->items as $i)<tr><td>{{ $i->name }}<br><span class="muted">{{ $i->color }} / {{ $i->size }}</span></td><td>{{ $i->sku }}</td><td class="r">{{ pkr($i->unit_price) }}</td><td class="r">{{ $i->quantity }}</td><td class="r">{{ pkr($i->total) }}</td></tr>@endforeach</tbody></table>
<table style="width:280px;margin-left:auto;margin-top:10px"><tr><td>Subtotal</td><td class="r">{{ pkr($order->subtotal) }}</td></tr>@if($order->discount)<tr><td>Discount</td><td class="r">−{{ pkr($order->discount) }}</td></tr>@endif<tr><td>Shipping</td><td class="r">{{ pkr($order->shipping) }}</td></tr>@if($order->cod_fee > 0)<tr><td>COD fee</td><td class="r">{{ pkr($order->cod_fee) }}</td></tr>@endif<tr><td><strong>Total</strong></td><td class="r"><strong>{{ pkr($order->total) }}</strong></td></tr></table>
<p class="muted" style="margin-top:30px">Thank you for shopping with ZAARI. Exchanges within {{ setting('return_window_days') }} days of delivery on unworn items.</p>
</body></html>
