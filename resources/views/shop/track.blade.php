@extends('layouts.app')
@section('title', 'Track order '.$order->number)
@section('noindex', '1')

@section('content')
@php
    $steps = ['pending' => 'Placed', 'confirmed' => 'Confirmed', 'processing' => 'Packing', 'shipped' => 'Shipped', 'delivered' => 'Delivered'];
    $idx = array_search($order->status, array_keys($steps));
@endphp
<div class="container-z max-w-3xl pt-10 lg:pt-16">
    <p class="eyebrow">Order tracking</p>
    <h1 class="mt-3 text-4xl lg:text-5xl">{{ $order->number }}</h1>
    <p class="mt-2 text-sm text-mute">Placed {{ $order->placed_at?->format('d M Y, g:i A') }} · {{ config('zaari.payment_methods')[$order->payment_method] ?? $order->payment_method }} ({{ str_replace('_', ' ', $order->payment_status) }})</p>

    @if(in_array($order->status, ['cancelled', 'returned']))
        <div class="mt-8 border border-sale/30 bg-red-50 p-6 text-sale"><strong class="text-lg capitalize">{{ $order->status }}</strong><p class="mt-1 text-sm">This order was {{ $order->status }}@if($order->cancelled_at) on {{ $order->cancelled_at->format('d M Y') }}@endif.</p></div>
    @else
        <ol class="mt-10 space-y-0" data-reveal="up">
            @foreach($steps as $key => $label)
            @php $n = $loop->index; $done = $idx !== false && $n <= $idx; $current = $idx !== false && $n === $idx; @endphp
            <li class="relative flex gap-4 pb-8 last:pb-0">
                @unless($loop->last)<span class="absolute left-[15px] top-8 h-full w-px bg-line" aria-hidden="true"></span>@if($done && $n < $idx)<span class="step-line absolute left-[15px] top-8 h-full w-px bg-ink" style="--n:{{ $n }}" aria-hidden="true"></span>@endif @endunless
                <span style="--n:{{ $n }}" class="{{ $done ? 'step-dot' : '' }} relative z-10 flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold {{ $done ? 'bg-ink text-ivory' : 'border border-line bg-white text-mute' }} {{ $current ? 'ring-2 ring-gold ring-offset-2 ring-offset-ivory' : '' }}">{{ $done ? '✓' : $n + 1 }}</span>
                <div class="pt-1">
                    <p class="text-base font-medium {{ $done ? '' : 'text-mute' }}">{{ $label }}</p>
                    @php $h = $order->histories->firstWhere('status', $key); @endphp
                    @if($h)<p class="text-xs text-mute">{{ $h->created_at->format('d M Y, g:i A') }}@if($h->note) — {{ $h->note }}@endif</p>@endif
                </div>
            </li>
            @endforeach
        </ol>
    @endif

    <div class="mt-10 grid gap-6 sm:grid-cols-2">
        <div class="border border-line bg-white p-6 text-sm">
            <p class="eyebrow mb-2">Courier</p>
            @if($order->tracking_number)
                <p class="font-medium">{{ $order->courier ?: 'Courier' }}</p><p class="mt-1 font-mono text-base">{{ $order->tracking_number }}</p>
            @else
                <p class="text-mute">Tracking number will appear here once your order ships.</p>
            @endif
        </div>
        <div class="border border-line bg-white p-6 text-sm">
            <p class="eyebrow mb-2">Delivering to</p>
            <p class="leading-6">{{ $order->ship_name }}<br>{{ $order->ship_city }}, {{ $order->ship_province }}</p>
        </div>
    </div>

    @if($order->payment_method === 'bank_transfer' && $order->payment_status !== 'paid' && ! in_array($order->status, ['cancelled', 'returned']))
    <section id="proof" class="mt-8 scroll-mt-28 border border-gold/40 bg-white p-6 text-sm">
        <p class="eyebrow mb-2">Bank transfer receipt</p>
        @if(session('status'))<p class="mb-3 text-ok" role="status">{{ session('status') }}</p>@endif
        @if($order->payments()->whereNotNull('proof_path')->exists())
            <p class="text-charcoal">We have received your receipt and will verify the payment shortly. You can upload a clearer copy below if needed.</p>
        @else
            <p class="text-charcoal">Transfer {{ pkr($order->total) }} to <strong>{{ setting('bank_account_title') }}</strong>, {{ setting('bank_name') }}, <span class="break-all font-mono text-[13px]">{{ setting('bank_account_number') }}</span>, then upload the receipt. Your order is confirmed once we verify it.</p>
        @endif
        <form method="post" action="{{ route('order.proof', $order->tracking_token) }}" enctype="multipart/form-data" class="mt-4 grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
            @csrf
            <div><label class="label" for="proof_file">Receipt (JPG, PNG, WebP or PDF, max 4 MB)</label><input id="proof_file" type="file" name="proof" required accept=".jpg,.jpeg,.png,.webp,.pdf" class="field py-2!"></div>
            <div><label class="label" for="proof_ref">Transaction reference (optional)</label><input id="proof_ref" name="reference" maxlength="80" class="field" value="{{ old('reference') }}"></div>
            <button class="btn-dark">Upload receipt</button>
            @error('proof')<p class="err sm:col-span-3">{{ $message }}</p>@enderror
        </form>
    </section>
    @endif

    <div class="mt-8 flex flex-wrap justify-center gap-3">
        <a href="{{ route('shop') }}" class="btn-dark">Continue shopping</a>
        <a href="{{ wa_link('Hi ZAARI, please update me on order '.$order->number) }}" target="_blank" rel="noopener" class="btn-line">WhatsApp us</a>
    </div>
</div>
@endsection
