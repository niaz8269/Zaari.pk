@extends('admin.layout')
@section('title', $pair->sku)
@section('content')
@php($labels = config('zaari.procurement.pair_statuses')) @php($M = \App\Support\Money::class) @php($f = fn ($k) => old($k, $pair->{$k}))
<a href="{{ route('admin.pairs.index') }}" class="text-xs underline">← Individual pairs</a>
<div class="mt-2 flex flex-wrap items-start justify-between gap-3"><div><h1 class="text-4xl">{{ $pair->sku }}</h1><p class="mt-1 text-sm text-mute">{{ $pair->display_name }} · lot @if($money)<a class="underline" href="{{ route('admin.purchases.show', $pair->purchase) }}">{{ $pair->purchase->lot_number }}</a>@else{{ $pair->purchase->lot_number }}@endif @if($pair->bale)· {{ $pair->bale->code }}@endif</p></div>@include('admin.procurement._status', ['status' => $pair->status])</div>
@if($frozen)<p class="mt-4 border border-gold/40 bg-white p-3 text-sm" role="status">This pair is {{ $pair->status }} (part of an order), so only the notes can change.</p>@endif

<div class="mt-6 grid gap-6 lg:grid-cols-[1fr_340px]">
<div class="space-y-6">
    <form method="post" action="{{ route('admin.pairs.update', $pair) }}" id="pair-form" class="space-y-5 border border-line bg-white p-6">@csrf @method('PUT')
        <h2 class="text-xl font-display">Description</h2>
        <fieldset @disabled($frozen) class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="brand">Brand <span class="normal-case tracking-normal text-mute">(leave empty if unknown)</span></label><input id="brand" name="brand" class="field" value="{{ $f('brand') }}" maxlength="120">@error('brand')<p class="err">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="model">Model <span class="normal-case tracking-normal text-mute">(leave empty if unknown)</span></label><input id="model" name="model" class="field" value="{{ $f('model') }}" maxlength="160">@error('model')<p class="err">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="shoe_type">Shoe type</label><select id="shoe_type" name="shoe_type" class="field"><option value="">Not set</option>@foreach(config('zaari.procurement.shoe_types') as $k => $l)<option value="{{ $k }}" @selected($f('shoe_type') === $k)>{{ $l }}</option>@endforeach</select>@error('shoe_type')<p class="err">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="colour">Colour</label><input id="colour" name="colour" class="field" value="{{ $f('colour') }}" maxlength="60">@error('colour')<p class="err">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="size">Size</label><div class="flex gap-2"><input id="size" name="size" class="field" value="{{ $f('size') }}" inputmode="decimal" placeholder="42"><select name="size_system" class="field !w-24" aria-label="Size system">@foreach(['EU', 'UK', 'US'] as $sys)<option @selected($f('size_system') === $sys)>{{ $sys }}</option>@endforeach</select></div>@error('size')<p class="err">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="grade">Condition grade</label><select id="grade" name="grade" class="field"><option value="">Not graded</option>@foreach(config('zaari.procurement.grades') as $k => $l)<option value="{{ $k }}" @selected($f('grade') === $k)>{{ $l }}</option>@endforeach</select>@error('grade')<p class="err">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label class="label" for="defects">Defects</label><textarea id="defects" name="defects" rows="2" class="field" maxlength="2000" placeholder="e.g. light creasing on left toe box, small scuff on heel">{{ $f('defects') }}</textarea>@error('defects')<p class="err">{{ $message }}</p>@enderror</div>
        </fieldset>
        <div><label class="label" for="inspection_notes">Inspection notes</label><textarea id="inspection_notes" name="inspection_notes" rows="3" class="field" maxlength="3000">{{ $f('inspection_notes') }}</textarea>@error('inspection_notes')<p class="err">{{ $message }}</p>@enderror</div>
        @if($money)<fieldset @disabled($frozen) class="grid gap-4 border-t border-line pt-5 sm:grid-cols-2">
            <div><label class="label" for="estimated_value">Estimated resale value (Rs.)</label><input id="estimated_value" name="estimated_value" class="field" inputmode="decimal" value="{{ $f('estimated_value') }}">@error('estimated_value')<p class="err">{{ $message }}</p>@enderror<p class="mt-1 text-xs text-mute">Used only by weighted cost allocation.</p></div>
            <div><label class="label" for="selling_price">Selling price (Rs.)</label><input id="selling_price" type="number" min="0" name="selling_price" class="field" value="{{ $f('selling_price') }}">@error('selling_price')<p class="err">{{ $message }}</p>@enderror</div></fieldset>@endif
        <button class="btn-dark">Save</button>
    </form>

    @if(in_array($pair->status, ['received', 'awaiting_sorting', 'awaiting_inspection', 'requires_cleaning', 'requires_repair'], true))
    <form method="post" action="{{ route('admin.pairs.inspect', $pair) }}" id="inspect-form" class="space-y-3 border border-line bg-white p-6">@csrf
        <h2 class="text-xl font-display">Complete inspection</h2><p class="text-xs text-mute">Uses the description above (even if you have not pressed Save) and moves the pair to the outcome you choose.</p>
        @foreach(['brand', 'model', 'shoe_type', 'size', 'size_system', 'colour', 'grade', 'defects', 'inspection_notes'] as $k)<input type="hidden" name="{{ $k }}" value="{{ $pair->{$k} }}" data-copy="{{ $k }}">@endforeach
        <div class="flex flex-wrap gap-2">@foreach(['sellable' => 'Sellable', 'requires_cleaning' => 'Needs cleaning', 'requires_repair' => 'Needs repair', 'unsellable' => 'Unsellable'] as $k => $l)<button name="outcome" value="{{ $k }}" class="btn-line !px-4 !py-2.5" data-inspect>{{ $l }}</button>@endforeach</div>
        @error('outcome')<p class="err">{{ $message }}</p>@enderror @error('status')<p class="err">{{ $message }}</p>@enderror @error('grade')<p class="err">{{ $message }}</p>@enderror @error('note')<p class="err">{{ $message }}</p>@enderror
    </form>
    <script>
        document.querySelectorAll('[data-inspect]').forEach(function (b) {
            b.addEventListener('click', function () {
                var f = document.getElementById('inspect-form');
                f.querySelectorAll('[data-copy]').forEach(function (dst) {
                    var src = document.querySelector('#pair-form [name="' + dst.dataset.copy + '"]');
                    if (src) dst.value = src.value;
                });
            });
        });
    </script>
    @endif

    <section class="border border-line bg-white p-6"><h2 class="text-xl font-display">Photographs ({{ $pair->photos->count() }}/12)</h2>
        @error('photos')<p class="err">{{ $message }}</p>@enderror @error('photos.*')<p class="err">{{ $message }}</p>@enderror
        <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">@forelse($pair->photos as $ph)
            <figure class="border border-line p-2 text-xs"><img src="{{ $ph->url }}" alt="{{ $pair->sku }} photo {{ $loop->iteration }}" class="aspect-square w-full object-cover" loading="lazy">
                <figcaption class="mt-2 flex items-center justify-between gap-1">@if($ph->is_primary)<span class="bg-ink px-1.5 py-0.5 text-[10px] uppercase text-ivory">Main</span>@else<form method="post" action="{{ route('admin.pairs.photos.primary', [$pair, $ph]) }}">@csrf<button class="underline">Make main</button></form>@endif
                    @unless($frozen)<form method="post" action="{{ route('admin.pairs.photos.destroy', [$pair, $ph]) }}" onsubmit="return confirm('Remove this photograph?')">@csrf @method('DELETE')<button class="text-mute underline">Remove</button></form>@endunless</figcaption></figure>
        @empty<p class="col-span-full text-sm text-mute">No photographs yet. A pair needs at least one real photograph before it can be listed.</p>@endforelse</div>
        @unless($frozen)<form method="post" action="{{ route('admin.pairs.photos.store', $pair) }}" enctype="multipart/form-data" class="mt-4 flex flex-wrap items-end gap-2 border-t border-line pt-4">@csrf
            <div><label class="label" for="photos">Add photographs (JPG, PNG or WebP, up to 8 MB each)</label><input id="photos" type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" class="field !py-1.5" required></div><button class="btn-line !px-4 !py-2.5">Upload</button></form>@endunless
    </section>
</div>

<aside class="space-y-6">
    <section class="border border-line bg-white p-5 text-sm"><h2 class="text-xl font-display">Status</h2>
        <p class="mt-2">@include('admin.procurement._status', ['status' => $pair->status])</p>
        @if(! in_array($pair->status, ['listed', 'reserved', 'sold'], true))
        <form method="post" action="{{ route('admin.pairs.status', $pair) }}" class="mt-3 space-y-2">@csrf
            <label class="label" for="to">Move to</label><select id="to" name="to" class="field !py-2" required><option value="">Choose…</option>@foreach(\App\Services\PairService::MOVES[$pair->status] ?? [] as $t)@if(in_array($t, \App\Services\PairService::WORKFLOW, true))<option value="{{ $t }}">{{ $labels[$t][0] }}</option>@endif @endforeach</select>
            <input name="note" class="field !py-2" placeholder="Note (required for unsellable or rejected)" maxlength="255"><button class="btn-dark !px-4 !py-2">Change status</button>@error('status')<p class="err">{{ $message }}</p>@enderror @error('note')<p class="err">{{ $message }}</p>@enderror</form>
        @endif
    </section>
    @if($money)<section class="border border-line bg-white p-5 text-sm"><h2 class="text-xl font-display">Cost</h2>
        <dl class="mt-3 space-y-1.5"><div class="flex justify-between"><dt>Allocated acquisition</dt><dd class="tabular-nums">{{ $M::format($pair->allocated_cost) }}</dd></div><div class="flex justify-between"><dt>Cleaning, repair, other</dt><dd class="tabular-nums">{{ $M::format($pair->processing_cost) }}</dd></div><div class="flex justify-between border-t border-line pt-2 font-semibold"><dt>Cost basis</dt><dd class="tabular-nums">{{ $M::format($pair->cost_basis) }}</dd></div></dl>
        @if($pair->cost_locked_at)<p class="mt-3 text-xs text-mute">Cost locked {{ $pair->cost_locked_at->format('d M Y') }} (sold).</p>@endif</section>@endif
    <section class="border border-line bg-white p-5 text-sm"><h2 class="text-xl font-display">History</h2>
        <ol class="mt-3 space-y-3">@foreach($pair->histories as $h)<li><p class="font-medium">{{ $labels[$h->to_status][0] ?? $h->to_status }}</p><p class="text-xs text-mute">{{ $h->created_at?->format('d M Y H:i') }}{{ $h->user ? ' · '.$h->user->name : '' }}@if($h->from_status) · from {{ $labels[$h->from_status][0] ?? $h->from_status }}@endif</p>@if($h->note)<p class="text-xs">{{ $h->note }}</p>@endif</li>@endforeach</ol></section>
</aside>
</div>
@endsection
