<div style="font-family:Arial,sans-serif;max-width:560px;margin:auto;color:#171717">
<h2 style="letter-spacing:.2em;font-weight:400">ZAARI</h2><p>Good news: <strong>{{ $variant->product->name }}</strong> ({{ $variant->label }}) is back in stock.</p>
<p><a href="{{ route('product.show', $variant->product->slug) }}">Shop it now</a></p>
</div>