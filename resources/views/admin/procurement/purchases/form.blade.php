@extends('admin.layout')
@section('title', $purchase ? 'Edit '.$purchase->lot_number : 'New purchase')
@section('content')
@php($v = fn ($k, $d = null) => old($k, $purchase?->{$k} ?? ($defaults[$k] ?? $d)))
<a href="{{ $purchase ? route('admin.purchases.show', $purchase) : route('admin.purchases.index') }}" class="text-xs underline">← Back</a>
<h1 class="mt-2 text-4xl">{{ $purchase ? 'Edit '.$purchase->lot_number : 'New bulk purchase' }}</h1>
@if($suppliers->isEmpty())<p class="mt-4 border border-gold/40 bg-white p-4 text-sm">You need a supplier first. <a class="underline" href="{{ route('admin.resource.create', 'suppliers') }}">Add a supplier</a>.</p>@endif
<form method="post" action="{{ $purchase ? route('admin.purchases.update', $purchase) : route('admin.purchases.store') }}" class="mt-6 grid max-w-4xl gap-5 lg:grid-cols-[1fr_320px]"
      x-data="{ cur: '{{ $v('currency', 'PKR') }}', price: '{{ $v('purchase_price', '0') }}', rate: '{{ $v('exchange_rate', '1') }}', tr: '{{ $v('transport_cost', '0') }}', cu: '{{ $v('customs_cost', '0') }}', ot: '{{ $v('other_cost', '0') }}',
              n(x) { return parseFloat(String(x).replace(/,/g, '')) || 0 }, get pkr() { return this.cur === 'PKR' ? this.n(this.price) : this.n(this.price) * this.n(this.rate) }, get landed() { return this.pkr + this.n(this.tr) + this.n(this.cu) + this.n(this.ot) },
              fmt(x) { return 'Rs. ' + x.toLocaleString('en-PK', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) } }">
    @csrf @if($purchase) @method('PUT') @endif
    <div class="space-y-5">
        <fieldset class="space-y-4 border border-line bg-white p-6"><legend class="px-2 text-xl font-display">Lot</legend>
            <div class="grid gap-4 sm:grid-cols-2">
                <div><label class="label" for="lot_number">Lot / purchase number</label><input id="lot_number" name="lot_number" class="field" value="{{ $v('lot_number') }}" required maxlength="40">@error('lot_number')<p class="err">{{ $message }}</p>@enderror<p class="mt-1 text-xs text-mute">Becomes part of every pair SKU.</p></div>
                <div><label class="label" for="purchase_date">Purchase date</label><input id="purchase_date" type="date" name="purchase_date" class="field" value="{{ $purchase ? $purchase->purchase_date->toDateString() : $v('purchase_date') }}" required>@error('purchase_date')<p class="err">{{ $message }}</p>@enderror</div>
                <div class="sm:col-span-2"><label class="label" for="supplier_id">Supplier</label><select id="supplier_id" name="supplier_id" class="field" required><option value="">Choose…</option>@foreach($suppliers as $id => $n)<option value="{{ $id }}" @selected($v('supplier_id') == $id)>{{ $n }}</option>@endforeach</select>@error('supplier_id')<p class="err">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="bales_expected">Number of bales</label><input id="bales_expected" type="number" min="0" max="500" name="bales_expected" class="field" value="{{ $v('bales_expected', 0) }}">@if(! $purchase)<p class="mt-1 text-xs text-mute">The bales are created for you (LOT-B01, B02…).</p>@endif</div>
                <div><label class="label" for="pairs_expected">Expected number of pairs</label><input id="pairs_expected" type="number" min="0" max="100000" name="pairs_expected" class="field" value="{{ $v('pairs_expected', 0) }}"></div>
            </div>
        </fieldset>
        <fieldset class="space-y-4 border border-line bg-white p-6"><legend class="px-2 text-xl font-display">Cost</legend>
            <div class="grid gap-4 sm:grid-cols-3">
                <div><label class="label" for="currency">Currency</label><select id="currency" name="currency" class="field" x-model="cur">@foreach(config('zaari.procurement.currencies') as $c => $n)<option value="{{ $c }}">{{ $c }}, {{ $n }}</option>@endforeach</select></div>
                <div><label class="label" for="purchase_price">Purchase price (<span x-text="cur"></span>)</label><input id="purchase_price" name="purchase_price" class="field" inputmode="decimal" x-model="price" required>@error('purchase_price')<p class="err">{{ $message }}</p>@enderror</div>
                <div x-show="cur !== 'PKR'" x-cloak><label class="label" for="exchange_rate">Exchange rate (PKR per 1 <span x-text="cur"></span>)</label><input id="exchange_rate" name="exchange_rate" class="field" inputmode="decimal" x-model="rate" :required="cur !== 'PKR'">@error('exchange_rate')<p class="err">{{ $message }}</p>@enderror</div>
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <div><label class="label" for="transport_cost">Transport (PKR)</label><input id="transport_cost" name="transport_cost" class="field" inputmode="decimal" x-model="tr">@error('transport_cost')<p class="err">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="customs_cost">Import / customs (PKR)</label><input id="customs_cost" name="customs_cost" class="field" inputmode="decimal" x-model="cu">@error('customs_cost')<p class="err">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="other_cost">Other expenses (PKR)</label><input id="other_cost" name="other_cost" class="field" inputmode="decimal" x-model="ot">@error('other_cost')<p class="err">{{ $message }}</p>@enderror<p class="mt-1 text-xs text-mute">A supplier credit can be entered as a negative amount.</p></div>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div><label class="label" for="amount_paid_pkr">Amount paid so far (PKR)</label><input id="amount_paid_pkr" name="amount_paid_pkr" class="field" inputmode="decimal" value="{{ $v('amount_paid_pkr', '0') }}">@error('amount_paid_pkr')<p class="err">{{ $message }}</p>@enderror<p class="mt-1 text-xs text-mute">Payment status (unpaid, part paid, paid) is worked out from this.</p></div>
            </div>
        </fieldset>
        <div><label class="label" for="notes">Notes</label><textarea id="notes" name="notes" rows="3" class="field">{{ $v('notes') }}</textarea></div>
        <div class="flex gap-3"><button class="btn-dark">{{ $purchase ? 'Save changes' : 'Create purchase' }}</button><a href="{{ $purchase ? route('admin.purchases.show', $purchase) : route('admin.purchases.index') }}" class="btn-line">Cancel</a></div>
    </div>
    <aside class="h-fit border border-line bg-white p-5 text-sm lg:sticky lg:top-6">
        <h2 class="text-xl font-display">Landed cost</h2><p class="mt-1 text-xs text-mute">Preview only. The exact figure is calculated and stored by the server when you save.</p>
        <dl class="mt-4 space-y-2"><div class="flex justify-between"><dt>Price in PKR</dt><dd x-text="fmt(pkr)"></dd></div><div class="flex justify-between"><dt>Transport</dt><dd x-text="fmt(n(tr))"></dd></div><div class="flex justify-between"><dt>Import / customs</dt><dd x-text="fmt(n(cu))"></dd></div><div class="flex justify-between"><dt>Other</dt><dd x-text="fmt(n(ot))"></dd></div><div class="flex justify-between border-t border-line pt-2 text-base font-semibold"><dt>Total</dt><dd x-text="fmt(landed)"></dd></div></dl>
    </aside>
</form>
@endsection
