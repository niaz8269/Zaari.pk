@if(empty($summary['lines']))
    <div class="flex flex-col items-center justify-center px-6 py-20 text-center">
        <svg class="empty-bag mb-6 h-20 w-20 text-gold-deep" viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 16h28l-2 24H12L10 16Z"/><path d="M18 16v-4a6 6 0 0 1 12 0v4"/><line x1="19" y1="24" x2="29" y2="24"/></svg>
        <p class="text-2xl font-display">Your bag is empty</p>
        <p class="mt-2 text-sm text-mute">Pieces you add will wait for you here.</p>
        <a href="{{ route('shop') }}" class="btn-dark mt-6" @click="$store.ui.cartOpen = false">Continue shopping</a>
    </div>
@else
    @php
        $fq = $summary['shipping_quote'];
        $net = max(0, $summary['subtotal'] - $summary['discount']);
        $freeOver = (int) ($fq['free_over'] ?? 0);
        $pct = $freeOver > 0 ? min(100, (int) round($net / $freeOver * 100)) : 0;
    @endphp
    <div class="flex min-h-full flex-col">
    @if($freeOver > 0)
    <div class="border-b border-line px-6 py-4" role="status">
        <p class="text-xs">@if($fq['free'])<span class="text-ok">Your order qualifies for free delivery.</span>@else Add <strong class="font-semibold">{{ pkr($freeOver - $net) }}</strong> more for free delivery.@endif</p>
        <div class="mt-2 h-0.5 w-full bg-line" aria-hidden="true"><div class="ship-bar h-full origin-left {{ $fq['free'] ? 'bg-ok' : 'bg-gold' }}" style="--p: {{ $pct / 100 }}"></div></div>
    </div>
    @endif
    <ul class="flex-1 divide-y divide-line px-6">
        @foreach($summary['lines'] as $l)
        <li class="cart-line flex gap-4 py-4" style="--n:{{ $loop->index }}">
            <a href="{{ route('product.show', $l['slug']) }}" class="block h-24 w-20 shrink-0 overflow-hidden bg-white"><img src="{{ $l['image'] }}" alt="{{ $l['name'] }}" class="h-full w-full object-cover"></a>
            <div class="min-w-0 flex-1">
                <a href="{{ route('product.show', $l['slug']) }}" class="block truncate text-sm font-medium">{{ $l['name'] }}</a>
                <p class="mt-0.5 text-xs text-mute">{{ $l['color'] }} · Size {{ $l['size'] }}</p>
                @if($l['problem'])<p class="err">{{ $l['problem'] === 'out_of_stock' ? 'Out of stock' : 'Only '.$l['stock'].' left' }}</p>@endif
                <div class="mt-2 flex items-center justify-between">
                    <div class="flex items-center border border-line">
                        <button type="button" class="flex h-9 w-9 items-center justify-center text-sm" :disabled="loading" @click="act('{{ route('cart.update') }}', { item_id: {{ $l['id'] }}, quantity: {{ $l['qty'] - 1 }} })" aria-label="Decrease">−</button>
                        <span class="w-7 text-center text-xs" aria-live="polite">{{ $l['qty'] }}</span>
                        <button type="button" class="flex h-9 w-9 items-center justify-center text-sm" :disabled="loading" @click="act('{{ route('cart.update') }}', { item_id: {{ $l['id'] }}, quantity: {{ $l['qty'] + 1 }} })" aria-label="Increase">+</button>
                    </div>
                    <span class="text-sm font-medium">{{ pkr($l['total']) }}</span>
                </div>
                <button type="button" class="mt-1 text-[11px] uppercase tracking-widest text-mute underline underline-offset-4 hover:text-sale" :disabled="loading" @click="$el.closest('li').classList.add('is-removing'); act('{{ route('cart.remove') }}', { item_id: {{ $l['id'] }} })">Remove</button>
            </div>
        </li>
        @endforeach
    </ul>
    <div class="sticky bottom-0 border-t border-line bg-white px-6 py-5">
        <div class="flex justify-between text-sm"><span>Subtotal</span><span class="font-medium" data-flash>{{ pkr($summary['subtotal']) }}</span></div>
        <p class="mt-1 text-xs text-mute">Shipping calculated at checkout</p>
        <a href="{{ route('checkout') }}" class="btn-dark mt-4 w-full">Checkout</a>
        <a href="{{ route('cart.index') }}" class="btn-line mt-2 w-full">View bag</a>
    </div>
    </div>
@endif
