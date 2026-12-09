@extends('layouts.app')
@section('title', 'Checkout')
@section('noindex', '1')

@section('content')
@include('partials.zx', ['zx' => [['begin_checkout', ['value' => (int) ($summary['subtotal'] ?? 0), 'num_items' => count($summary['lines'])]]]])
<div class="container-z pt-6" x-data="{ shippingText: '', eta: '', provinces: @js($provinces), get cities() { return this.provinces[this.province] || [] }, province: @js(old('ship_province', $prefill['ship_province'] ?? '')), city: @js(old('ship_city', $prefill['ship_city'] ?? '')), method: @js(old('payment_method', 'cod')), quote: @js($summary['shipping_quote']), total: {{ $summary['total'] }}, shipping: {{ $summary['shipping'] }}, codFee: {{ $summary['cod_fee'] }}, subAfter: {{ $summary['subtotal'] - $summary['discount'] }}, discount: {{ $summary['discount'] }}, couponCode: @js($summary['coupon'] ?? ''), couponErr: @js($summary['coupon_error'] ?? ''), couponMsg: @js($summary['coupon'] ? 'Coupon '.$summary['coupon'].' applied.' : ''), couponBusy: false,
     async applyCoupon() { this.couponBusy = true; this.couponErr = ''; try { await window.zaari.post('/cart/coupon', { code: this.couponCode }); this.couponMsg = this.couponCode ? 'Coupon ' + this.couponCode.toUpperCase() + ' applied.' : ''; } catch (e) { this.couponErr = (e.json && e.json.message) || e.message; } this.couponBusy = false; await this.refresh(); },
     async refresh() { try { const r = await fetch('{{ route('checkout.quote') }}?province=' + encodeURIComponent(this.province) + '&city=' + encodeURIComponent(this.city) + '&method=' + this.method, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }); const j = await r.json(); this.shipping = j.shipping; this.shippingText = j.shipping_text; this.eta = j.eta; this.codFee = j.cod_fee; this.total = j.total; this.discount = j.discount; } catch (e) {} } }"
     x-init="if (province) refresh(); $watch('city', () => refresh()); $watch('province', () => refresh()); $watch('method', () => refresh())">
    @include('partials.breadcrumbs', ['crumbs' => [['Home', route('home')], ['Bag', route('cart.index')], ['Checkout', null]]])
    <h1 class="mt-6 mb-8 text-4xl lg:text-5xl">Checkout</h1>
    @include('partials.flash')
    @if($summary['has_problems'])
        <div class="mb-6 border border-sale/30 bg-red-50 px-4 py-3 text-sm text-sale" role="alert">Some items in your bag are not available in the quantity selected. <a class="underline" href="{{ route('cart.index') }}">Review your bag</a>.</div>
    @endif

    <form method="post" action="{{ route('checkout.place') }}" enctype="multipart/form-data" class="grid gap-10 lg:grid-cols-[1.5fr_1fr]">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ $idem }}">
        <div class="space-y-8">
            @guest
            <p class="text-sm text-mute">Checking out as a guest. <a href="{{ route('login') }}" class="text-ink underline">Sign in</a> to use saved addresses and track orders.</p>
            @endguest

            <fieldset class="border border-line bg-white p-6">
                <legend class="px-2 text-xl font-display">Contact</legend>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div><label class="label" for="customer_name">Full name</label><input id="customer_name" name="customer_name" class="field" value="{{ old('customer_name', $prefill['customer_name']) }}" required autocomplete="name">@error('customer_name')<p class="err">{{ $message }}</p>@enderror</div>
                    <div><label class="label" for="phone">Mobile number</label><input id="phone" name="phone" class="field" value="{{ old('phone', $prefill['phone']) }}" required inputmode="tel" placeholder="0300 1234567" autocomplete="tel">@error('phone')<p class="err">{{ $message }}</p>@enderror</div>
                    <div class="sm:col-span-2"><label class="label" for="email">Email <span class="normal-case tracking-normal">(for order confirmation)</span></label><input id="email" type="email" name="email" class="field" value="{{ old('email', $prefill['email']) }}" autocomplete="email">@error('email')<p class="err">{{ $message }}</p>@enderror</div>
                </div>
            </fieldset>

            <fieldset class="border border-line bg-white p-6">
                <legend class="px-2 text-xl font-display">Delivery address</legend>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div><label class="label" for="ship_province">Province</label>
                        <select id="ship_province" name="ship_province" class="field" x-model="province" @change="city = ''; refresh()" required>
                            <option value="">Select province</option>
                            <template x-for="(c, p) in provinces" :key="p"><option :value="p" x-text="p" :selected="p === province"></option></template>
                        </select>@error('ship_province')<p class="err">{{ $message }}</p>@enderror</div>
                    <div><label class="label" for="ship_city">City</label>
                        <select id="ship_city" name="ship_city" class="field" x-model="city" @change="refresh()" required :disabled="!province">
                            <option value="">Select city</option>
                            <template x-for="c in cities" :key="c"><option :value="c" x-text="c" :selected="c === city"></option></template>
                        </select>@error('ship_city')<p class="err">{{ $message }}</p>@enderror</div>
                    <div class="sm:col-span-2"><label class="label" for="ship_address">Street address</label><textarea id="ship_address" name="ship_address" rows="2" class="field" required placeholder="House / flat, street, area, landmark" autocomplete="street-address">{{ old('ship_address', $prefill['ship_address']) }}</textarea>@error('ship_address')<p class="err">{{ $message }}</p>@enderror</div>
                    <div><label class="label" for="ship_postal_code">Postal code (optional)</label><input id="ship_postal_code" name="ship_postal_code" class="field" value="{{ old('ship_postal_code', $prefill['ship_postal_code']) }}" inputmode="numeric"></div>
                    <div><label class="label" for="ship_phone">Receiver phone (optional)</label><input id="ship_phone" name="ship_phone" class="field" value="{{ old('ship_phone') }}" inputmode="tel" placeholder="If different from yours"></div>
                </div>
                @auth
                <label class="mt-4 flex items-center gap-2 text-sm"><input type="checkbox" name="save_address" value="1" checked> Save this address to my account</label>
                @endauth
            </fieldset>

            <fieldset class="border border-line bg-white p-6">
                <legend class="px-2 text-xl font-display">Payment method</legend>
                <div class="space-y-3">
                    @foreach($methods as $key => $m)
                    <label class="flex cursor-pointer gap-3 border p-4 transition" :class="method === '{{ $key }}' ? 'border-ink bg-ivory/60' : 'border-line hover:border-ink'">
                        <input type="radio" name="payment_method" value="{{ $key }}" x-model="method" @change="refresh()" class="mt-1" required>
                        <span><span class="block text-sm font-medium">{{ $m['label'] }}</span><span class="block text-xs leading-5 text-mute">{{ $m['hint'] }}</span></span>
                    </label>
                    @endforeach
                </div>
                @error('payment_method')<p class="err">{{ $message }}</p>@enderror

                <div x-show="method === 'bank_transfer'" x-cloak x-transition class="mt-5 border-l-2 border-gold bg-ivory/60 p-4 text-sm leading-7">
                    <p class="eyebrow">Transfer to</p>
                    <p>{{ setting('bank_name') }}<br>Title: {{ setting('bank_account_title') }}<br>Account / IBAN: {{ setting('bank_account_number') }}</p>
                    <p class="mt-2 text-xs text-mute">You will be able to upload your receipt after placing the order. Your order is held until payment is verified.</p>
                </div>
            </fieldset>

            <fieldset class="border border-line bg-white p-6">
                <legend class="px-2 text-xl font-display">Notes</legend>
                <div><label class="label" for="customer_note">Order notes (optional)</label><textarea id="customer_note" name="customer_note" rows="2" class="field" maxlength="500">{{ old('customer_note') }}</textarea></div>
                <label class="mt-3 flex items-start gap-2 text-sm"><input type="checkbox" name="marketing_consent" value="1" class="mt-1" @checked(old('marketing_consent'))> Send me news and offers</label>
            </fieldset>
        </div>

        <aside class="h-fit border border-line bg-white p-6 lg:sticky lg:top-28">
            <h2 class="text-2xl">Your order</h2>
            <ul class="mt-4 divide-y divide-line text-sm">
                @foreach($summary['lines'] as $l)
                <li class="flex gap-3 py-3">
                    <img src="{{ $l['image'] }}" alt="" class="h-16 w-14 bg-beige object-cover">
                    <div class="min-w-0 flex-1"><p class="truncate font-medium">{{ $l['name'] }}</p><p class="text-xs text-mute">{{ $l['color'] }} · {{ $l['size'] }} × {{ $l['qty'] }}</p></div>
                    <span>{{ pkr($l['total']) }}</span>
                </li>
                @endforeach
            </ul>

            <div class="mt-4">
                <div class="flex gap-2">
                    <input x-model="couponCode" @keydown.enter.prevent="applyCoupon()" placeholder="Coupon code" class="field uppercase !py-2.5" aria-label="Coupon code" autocomplete="off" maxlength="40">
                    <button type="button" class="btn-line !px-4 !py-2.5" @click="applyCoupon()" :disabled="couponBusy" x-text="couponBusy ? '…' : (discount > 0 ? 'Update' : 'Apply')"></button>
                </div>
                <p class="err" x-show="couponErr" x-cloak x-text="couponErr" role="alert"></p>
                <p class="mt-2 text-xs text-ok" x-show="discount > 0" x-cloak><span x-text="couponMsg"></span> <button type="button" class="underline" @click="couponCode = ''; applyCoupon()">Remove</button></p>
            </div>

            <dl class="mt-5 space-y-2.5 border-t border-line pt-5 text-sm">
                <div class="flex justify-between"><dt>Subtotal</dt><dd>{{ pkr($summary['subtotal']) }}</dd></div>
                @if($summary['savings'] > 0)<div class="flex justify-between text-ok"><dt>Sale savings</dt><dd>−{{ pkr($summary['savings']) }}</dd></div>@endif
                <div class="flex justify-between text-ok" x-show="discount > 0" x-cloak><dt>Coupon</dt><dd x-text="'−' + window.zaari.money(discount)"></dd></div>
                <div class="flex justify-between"><dt>Shipping</dt><dd data-flash x-text="province && shippingText ? shippingText : 'Select province'" :class="(!province || !shippingText) && 'text-xs text-mute'"></dd></div>
                <template x-if="method === 'cod' && codFee > 0"><div class="flex justify-between"><dt>COD fee</dt><dd x-text="window.zaari.money(codFee)"></dd></div></template>
                <div class="flex justify-between border-t border-line pt-3 text-lg font-semibold"><dt>Total</dt><dd data-flash x-text="window.zaari.money(total)"></dd></div>
            </dl>
            <p x-show="province && eta" x-cloak class="mt-3 text-xs text-mute" x-text="eta"></p>

            <label class="mt-5 flex items-start gap-2 text-xs text-mute"><input type="checkbox" name="terms" value="1" required class="mt-0.5" @checked(old('terms'))><span>I agree to the <a href="{{ route('page.show', 'terms-and-conditions') }}" class="underline" target="_blank">Terms</a>, <a href="{{ route('page.show', 'return-exchange-policy') }}" class="underline" target="_blank">Return & Exchange Policy</a> and <a href="{{ route('page.show', 'privacy-policy') }}" class="underline" target="_blank">Privacy Policy</a>.</span></label>
            @error('terms')<p class="err">{{ $message }}</p>@enderror
            @error('checkout')<p class="err">{{ $message }}</p>@enderror

            <button class="btn-dark mt-5 w-full">Place order</button>
            <p class="mt-3 text-center text-[11px] text-mute">No payment is taken online. @if(setting('cod_enabled', 1))Pay cash when your order arrives.@endif</p>
        </aside>
    </form>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('alpine:init', () => {});
</script>
@endpush
