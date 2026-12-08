@extends('layouts.app')
@section('title', 'Your Bag')
@section('noindex', '1')

@section('content')
<div class="container-z pt-6" x-data="{ busy: false, async act(url, data) { this.busy = true; try { const j = await window.zaari.post(url, data); $store.ui.cartCount = j.count; location.reload(); } catch (e) { $store.ui.notify(e.message); this.busy = false; } } }">
    @include('partials.breadcrumbs', ['crumbs' => [['Home', route('home')], ['Bag', null]]])
    <h1 class="mt-6 mb-8 text-4xl lg:text-5xl">Your bag</h1>

    @if(empty($summary['lines']))
        <div class="border border-line bg-white p-12 text-center" data-reveal="scale">
            <svg class="empty-bag mx-auto mb-6 h-20 w-20 text-gold-deep" viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 16h28l-2 24H12L10 16Z"/><path d="M18 16v-4a6 6 0 0 1 12 0v4"/><line x1="19" y1="24" x2="29" y2="24"/></svg>
            <h2 class="text-3xl">Your bag is empty</h2>
            <p class="mt-2 text-sm text-mute">Find a pair you'll reach for every day.</p>
            <a href="{{ route('shop') }}" class="btn-dark mt-6">Continue shopping</a>
        </div>
    @else
    @if($summary['has_problems'])
        <div class="mb-6 border border-sale/30 bg-red-50 px-4 py-3 text-sm text-sale" role="alert">Some items are no longer available in the quantity selected. Please review your bag before checkout.</div>
    @endif
    <div class="grid gap-10 lg:grid-cols-[1.7fr_1fr]" :class="busy && 'opacity-60'">
        <ul class="divide-y divide-line border-y border-line">
            @foreach($summary['lines'] as $l)
            <li class="cart-line flex gap-4 py-5 sm:gap-6">
                <a href="{{ $l['url'] }}" class="h-28 w-24 shrink-0 overflow-hidden bg-white sm:h-36 sm:w-28"><img src="{{ $l['image'] }}" alt="{{ $l['name'] }}" class="h-full w-full object-cover" loading="lazy"></a>
                <div class="flex min-w-0 flex-1 flex-col">
                    <div class="flex justify-between gap-3">
                        <div class="min-w-0">
                            <a href="{{ $l['url'] }}" class="block truncate text-[15px] font-medium">{{ $l['name'] }}</a>
                            <p class="mt-0.5 text-xs text-mute">{{ $l['color'] }} · Size {{ $l['size'] }}</p>
                            <p class="mt-0.5 text-xs">{{ pkr($l['unit']) }}@if($l['original'] > $l['unit'])<span class="ml-1.5 text-mute line-through">{{ pkr($l['original']) }}</span>@endif</p>
                            @if($l['problem'] === 'out_of_stock')<p class="err">Out of stock — please remove</p>
                            @elseif($l['problem'] === 'limited')<p class="err">Only {{ $l['stock'] }} available</p>
                            @elseif($l['problem'] === 'unavailable')<p class="err">No longer available — please remove</p>@endif
                        </div>
                        <span class="shrink-0 text-[15px] font-medium">{{ pkr($l['total']) }}</span>
                    </div>
                    <div class="mt-auto flex items-center justify-between pt-3">
                        <div class="flex items-center border border-line bg-white" role="group" aria-label="Quantity">
                            <button type="button" class="flex h-11 w-11 items-center justify-center" :disabled="busy" @click="act('{{ route('cart.update') }}', { item_id: {{ $l['id'] }}, quantity: {{ $l['qty'] - 1 }} })" aria-label="Decrease">−</button>
                            <span class="w-8 text-center text-sm">{{ $l['qty'] }}</span>
                            <button type="button" class="flex h-11 w-11 items-center justify-center" :disabled="busy" @click="act('{{ route('cart.update') }}', { item_id: {{ $l['id'] }}, quantity: {{ $l['qty'] + 1 }} })" aria-label="Increase">+</button>
                        </div>
                        <button type="button" class="text-[11px] uppercase tracking-widest text-mute underline underline-offset-4 hover:text-sale" :disabled="busy" @click="$el.closest('li').classList.add('is-removing'); act('{{ route('cart.remove') }}', { item_id: {{ $l['id'] }} })">Remove</button>
                    </div>
                </div>
            </li>
            @endforeach
        </ul>

        {{-- Summary --}}
        <aside class="h-fit border border-line bg-white p-6 lg:sticky lg:top-28">
            <h2 class="text-2xl">Summary</h2>
            <dl class="mt-4 space-y-2.5 text-sm">
                <div class="flex justify-between"><dt>Subtotal ({{ $summary['count'] }} {{ Str::plural('item', $summary['count']) }})</dt><dd>{{ pkr($summary['subtotal']) }}</dd></div>
                @if($summary['savings'] > 0)<div class="flex justify-between text-ok"><dt>Sale savings</dt><dd>−{{ pkr($summary['savings']) }}</dd></div>@endif
                @if($summary['discount'] > 0)<div class="flex justify-between text-ok"><dt>Coupon {{ $summary['coupon'] }}</dt><dd>−{{ pkr($summary['discount']) }}</dd></div>@endif
                <div class="flex justify-between"><dt>Shipping <span class="text-xs text-mute">(estimate)</span></dt><dd>{{ $summary['shipping_quote']['free'] ? 'Free' : pkr($summary['shipping_quote']['rate']) }}</dd></div>
                <div class="flex justify-between border-t border-line pt-3 text-base font-semibold"><dt>Total</dt><dd>{{ pkr($summary['subtotal'] - $summary['discount'] + $summary['shipping_quote']['rate']) }}</dd></div>
            </dl>
            <p class="mt-2 text-xs text-mute">Final shipping & COD fee confirmed at checkout based on your city.</p>

            <form method="post" action="{{ route('cart.coupon') }}" class="mt-5 flex gap-2">@csrf
                <input name="code" value="{{ $summary['coupon'] }}" placeholder="Coupon code" class="field uppercase !py-2.5" aria-label="Coupon code">
                <button class="btn-line !px-4 !py-2.5">{{ $summary['coupon'] ? 'Update' : 'Apply' }}</button>
            </form>
            @error('coupon')<p class="err">{{ $message }}</p>@enderror

            <a href="{{ route('checkout') }}" class="btn-dark mt-5 w-full">Checkout</a>
            <p class="mt-3 text-center text-xs text-mute">Cash on Delivery · {{ setting('exchange_window_days', 7) }}-day size exchange</p>
        </aside>
    </div>
    @endif
</div>
@endsection
