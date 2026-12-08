@extends('account.layout')
@section('title', 'Request return or exchange')
@section('heading', 'Return or exchange')
@section('account')
<p class="text-sm text-mute">Order {{ $order->number }}. Items must be unworn and in original packaging. Window: {{ setting('return_window_days') }} days from delivery.</p>
<form method="post" action="{{ route('account.returns.store', $order->number) }}" enctype="multipart/form-data" class="mt-6 max-w-xl space-y-5">
    @csrf
    <div><label class="label" for="type">I would like to</label><select id="type" name="type" class="field"><option value="exchange">Exchange (e.g. different size)</option><option value="return">Return for refund</option></select></div>
    <fieldset><legend class="label">Items</legend>
        @foreach($order->items as $n => $i)
        <label class="flex items-center gap-3 border-b border-line py-3 text-sm"><input type="checkbox" onchange="this.closest('label').querySelectorAll('input[type=hidden]').forEach(h => h.disabled = !this.checked)">
            <input type="hidden" name="items[{{ $n }}][order_item_id]" value="{{ $i->id }}" disabled><input type="hidden" name="items[{{ $n }}][quantity]" value="{{ $i->quantity }}" disabled>
            <span>{{ $i->name }} · {{ $i->color }} / {{ $i->size }} × {{ $i->quantity }}</span></label>
        @endforeach
        @error('items')<p class="err">Select at least one item.</p>@enderror
    </fieldset>
    <div><label class="label" for="reason">Reason</label><select id="reason" name="reason" class="field" required>@foreach(['Wrong size', 'Item defective', 'Not as described', 'Received wrong item', 'Changed my mind'] as $r)<option>{{ $r }}</option>@endforeach</select></div>
    <div><label class="label" for="details">Details (size you need, what is wrong)</label><textarea id="details" name="details" rows="3" class="field">{{ old('details') }}</textarea></div>
    <div><label class="label" for="photos">Photos (optional, up to 4)</label><input id="photos" type="file" name="photos[]" multiple accept="image/*" class="field">@error('photos.*')<p class="err">{{ $message }}</p>@enderror</div>
    <button class="btn-dark">Submit request</button>
</form>
@endsection
