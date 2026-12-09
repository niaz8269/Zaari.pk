ZAARI

Hi {{ explode(' ', (string) $cart->user->name)[0] }},

You left {{ $lines->count() === 1 ? 'this pair' : 'these pairs' }} in your bag. They are still available right now, but each pair is one of a kind and can sell to someone else.

@foreach($lines as $l)
- {{ $l->variant->product->name }} ({{ $l->variant->label }}) x {{ $l->quantity }}
@endforeach

Return to your bag: {{ route('cart.index') }}

You are receiving this because you have an account with ZAARI and agreed to marketing emails. Unsubscribe: {{ $unsubscribe }}
