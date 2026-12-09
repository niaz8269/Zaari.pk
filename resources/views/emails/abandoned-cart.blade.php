<div style="font-family:Arial,sans-serif;max-width:560px;margin:auto;color:#171717">
<h2 style="letter-spacing:.2em;font-weight:400">ZAARI</h2>
<p>Hi {{ explode(' ', (string) $cart->user->name)[0] }},</p>
<p>You left {{ $lines->count() === 1 ? 'this pair' : 'these pairs' }} in your bag. They are still available right now, but each pair is one of a kind and can sell to someone else.</p>
<ul style="padding-left:18px">@foreach($lines as $l)<li style="margin:6px 0">{{ $l->variant->product->name }} ({{ $l->variant->label }}) × {{ $l->quantity }}</li>@endforeach</ul>
<p><a href="{{ route('cart.index') }}" style="display:inline-block;background:#171717;color:#fff;padding:12px 22px;text-decoration:none">Return to your bag</a></p>
<p style="font-size:12px;color:#666;margin-top:28px">You are receiving this because you have an account with ZAARI and agreed to marketing emails. <a href="{{ $unsubscribe }}">Unsubscribe</a> at any time (order updates are not affected).</p>
</div>
