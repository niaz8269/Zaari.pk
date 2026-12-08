@php($M = \App\Support\Money::class) @php($blockers = $pair->status === 'sellable' ? app(\App\Services\PairListingService::class)->blockers($pair) : [])
<section class="border border-line bg-white p-5 text-sm"><h2 class="text-xl font-display">Storefront</h2>
    @error('publish')<p class="err">{{ $message }}</p>@enderror @error('reserve')<p class="err">{{ $message }}</p>@enderror
    @if($pair->status === 'listed' && $pair->product)
        <p class="mt-2">On sale at <strong>Rs. {{ number_format($pair->selling_price) }}</strong> since {{ $pair->listed_at?->format('d M Y') }}.</p>
        <p class="mt-1"><a class="underline" target="_blank" href="{{ route('product.show', $pair->product->slug) }}">View on the shop ↗</a></p>
        <form method="post" action="{{ route('admin.pairs.unpublish', $pair) }}" class="mt-3">@csrf<button class="btn-line !px-4 !py-2">Take off sale</button></form>
    @elseif($pair->status === 'sellable')
        @if($blockers)<p class="mt-2 text-mute">Not ready to publish:</p><ul class="mt-1 list-disc pl-5 text-xs">@foreach($blockers as $b)<li>{{ $b }}</li>@endforeach</ul>
        @else<p class="mt-2 text-ok">Ready to publish.</p><form method="post" action="{{ route('admin.pairs.publish', $pair) }}" class="mt-3">@csrf<button class="btn-dark !px-4 !py-2">Publish to the shop</button></form>@endif
    @elseif($pair->status === 'reserved')
        @if($pair->reserved_order_id)<p class="mt-2">Reserved by order <a class="underline" href="{{ route('admin.orders.show', $pair->reserved_order_id) }}">#{{ $pair->reserved_order_id }}</a>. It is released if the order is cancelled.</p>
        @else<p class="mt-2">Held by hand{{ $pair->reserved_until ? ' until '.$pair->reserved_until->format('d M H:i') : '' }}.</p><form method="post" action="{{ route('admin.pairs.release', $pair) }}" class="mt-3">@csrf<button class="btn-line !px-4 !py-2">Release the hold</button></form>@endif
    @elseif($pair->status === 'sold')<p class="mt-2">Sold {{ $pair->sold_at?->format('d M Y') }}.</p>
    @else<p class="mt-2 text-mute">Not on sale (status: {{ str_replace('_', ' ', $pair->status) }}).</p>@endif

    @if(in_array($pair->status, ['sellable', 'listed'], true))
    <form method="post" action="{{ route('admin.pairs.reserve', $pair) }}" class="mt-5 space-y-2 border-t border-line pt-4">@csrf
        <h3 class="text-xs font-semibold uppercase tracking-wider">Hold for a customer</h3>
        <input name="note" class="field !py-2" required minlength="3" maxlength="200" placeholder="Who is it for?" aria-label="Who is it held for">
        <input name="until" type="datetime-local" class="field !py-2" aria-label="Hold until (optional)"><button class="btn-line !px-4 !py-2">Reserve</button></form>
    @endif

    @php($sales = $pair->sales)
    @if($sales->isNotEmpty())
    <h3 class="mt-5 border-t border-line pt-4 text-xs font-semibold uppercase tracking-wider">Sales</h3>
    @foreach($sales as $sale)
        <div class="mt-2 border border-line p-3 {{ $sale->reversed_at ? 'bg-beige/60 text-mute' : '' }}">
            <p class="font-medium">{{ $sale->sold_at->format('d M Y') }} · order <a class="underline" href="{{ route('admin.orders.show', $sale->order_id) }}">#{{ $sale->order_id }}</a>@if($sale->reversed_at) <span class="bg-beige px-1 text-[10px] uppercase">reversed {{ $sale->reversed_at->format('d M') }}</span>@endif</p>
            <dl class="mt-2 space-y-1 text-xs"><div class="flex justify-between"><dt>Price paid</dt><dd>{{ $M::format($sale->gross_price) }}</dd></div>@if(! $M::isZero($sale->discount_share))<div class="flex justify-between"><dt>Coupon share</dt><dd>−{{ $M::format($sale->discount_share) }}</dd></div>@endif
                <div class="flex justify-between"><dt>Net revenue</dt><dd>{{ $M::format($sale->net_revenue) }}</dd></div><div class="flex justify-between"><dt>Cost basis (frozen)</dt><dd>{{ $M::format($sale->cost_basis) }}</dd></div>
                <div class="flex justify-between font-semibold"><dt>Gross profit</dt><dd>{{ $M::format($sale->gross_profit) }}</dd></div>
                <div class="flex justify-between"><dt>Packaging / payment fee / other</dt><dd>{{ $M::format($sale->packaging_cost, false) }} / {{ $M::format($sale->payment_fee, false) }} / {{ $M::format($sale->other_expense, false) }}</dd></div>
                <div class="flex justify-between font-semibold"><dt>Contribution profit</dt><dd>{{ $M::format($sale->contribution_profit) }}</dd></div></dl>
            @unless($sale->reversed_at)<form method="post" action="{{ route('admin.pairs.expenses', [$pair, $sale]) }}" class="mt-3 grid grid-cols-3 gap-1">@csrf
                <input name="packaging_cost" class="field !py-1 !text-xs" inputmode="decimal" placeholder="Packaging" value="{{ $sale->packaging_cost }}" aria-label="Packaging cost"><input name="payment_fee" class="field !py-1 !text-xs" inputmode="decimal" placeholder="Pay fee" value="{{ $sale->payment_fee }}" aria-label="Payment fee"><input name="other_expense" class="field !py-1 !text-xs" inputmode="decimal" placeholder="Other" value="{{ $sale->other_expense }}" aria-label="Other expense">
                <button class="col-span-3 mt-1 text-xs underline">Save selling expenses</button></form>@endunless</div>
    @endforeach
    @endif
</section>
