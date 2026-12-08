@extends('account.layout')
@section('title', 'Request return or exchange')
@section('heading', 'Return or exchange')
@section('account')
@php
    $variantsByItem = $order->items->mapWithKeys(function ($i) {
        $opts = ($i->variant?->product?->variants ?? collect())->where('is_active', true)->where('stock', '>', 0)->map(fn ($v) => [
            'id' => $v->id,
            'label' => trim(($v->optionValues->firstWhere('type.slug', 'color')?->value ?? '').' / '.($v->optionValues->firstWhere('type.slug', 'size')?->value ?? $v->sku), ' /'),
        ])->values()->all();

        return [$i->id => $opts];
    });
@endphp
<p class="text-sm text-mute">Order {{ $order->number }}. Items must be unworn and in original packaging. Window: {{ setting('return_window_days') }} days from delivery.</p>
@error('return')<p class="err mt-3" role="alert">{{ $message }}</p>@enderror
<form method="post" action="{{ route('account.returns.store', $order->number) }}" enctype="multipart/form-data" class="mt-6 max-w-xl space-y-5" x-data="{ type: '{{ old('type', 'exchange') }}' }">
    @csrf
    <div><label class="label" for="type">I would like to</label><select id="type" name="type" class="field" x-model="type"><option value="exchange">Exchange (e.g. different size)</option><option value="return">Return for refund</option></select></div>
    <fieldset><legend class="label">Items</legend>
        @foreach($order->items as $n => $i)
        <div class="border-b border-line py-3 text-sm" x-data="{ on: false }">
            <label class="flex items-center gap-3"><input type="checkbox" x-model="on" class="h-5 w-5"><span>{{ $i->name }} · {{ $i->color }} / {{ $i->size }} <span class="text-mute">(ordered {{ $i->quantity }})</span></span></label>
            <div class="mt-3 grid gap-3 pl-8 sm:grid-cols-2" x-show="on" x-cloak>
                <input type="hidden" name="items[{{ $n }}][order_item_id]" value="{{ $i->id }}" :disabled="!on">
                <div><label class="label" for="q{{ $n }}">Quantity</label><select id="q{{ $n }}" name="items[{{ $n }}][quantity]" class="field !py-2" :disabled="!on">@for($q = 1; $q <= $i->quantity; $q++)<option value="{{ $q }}" @selected($q === $i->quantity)>{{ $q }}</option>@endfor</select></div>
                <div x-show="type === 'exchange'"><label class="label" for="x{{ $n }}">Replacement size</label>
                    <select id="x{{ $n }}" name="items[{{ $n }}][exchange_variant_id]" class="field !py-2" :disabled="!on || type !== 'exchange'">
                        <option value="">Choose…</option>
                        @foreach($variantsByItem[$i->id] ?? [] as $o)<option value="{{ $o['id'] }}">{{ $o['label'] }}</option>@endforeach
                    </select></div>
            </div>
        </div>
        @endforeach
        @error('items')<p class="err">Select at least one item.</p>@enderror
    </fieldset>
    <div><label class="label" for="reason">Reason</label><select id="reason" name="reason" class="field" required>@foreach(['Wrong size', 'Item defective', 'Not as described', 'Received wrong item', 'Changed my mind'] as $r)<option>{{ $r }}</option>@endforeach</select></div>
    <div><label class="label" for="details">Details (what is wrong, anything we should know)</label><textarea id="details" name="details" rows="3" class="field">{{ old('details') }}</textarea></div>
    <div><label class="label" for="photos">Photos (optional, up to 4)</label><input id="photos" type="file" name="photos[]" multiple accept="image/*" class="field">@error('photos.*')<p class="err">{{ $message }}</p>@enderror</div>
    <button class="btn-dark">Submit request</button>
</form>
@endsection
