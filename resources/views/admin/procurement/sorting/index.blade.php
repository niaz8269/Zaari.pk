@extends('admin.layout')
@section('title', $cfg['title'])
@section('content')
@php($labels = config('zaari.procurement.pair_statuses'))
<h1 class="text-4xl">{{ $cfg['title'] }}</h1><p class="mt-1 text-sm text-mute">{{ $cfg['help'] }}</p>
<form method="get" class="mt-5 grid gap-2 border border-line bg-white p-4 sm:grid-cols-2 lg:grid-cols-5">
    <input name="q" value="{{ request('q') }}" placeholder="SKU, brand, model, colour" class="field !py-2" aria-label="Search">
    <select name="purchase_id" class="field !py-2" aria-label="Lot"><option value="">All lots</option>@foreach($lots as $id => $n)<option value="{{ $id }}" @selected(request('purchase_id') == $id)>{{ $n }}</option>@endforeach</select>
    <select name="status" class="field !py-2" aria-label="Status"><option value="">All of this stage</option>@foreach($cfg['statuses'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ $labels[$s][0] }}</option>@endforeach</select>
    <select name="grade" class="field !py-2" aria-label="Grade"><option value="">Any grade</option>@foreach(config('zaari.procurement.grades') as $k => $l)<option value="{{ $k }}" @selected(request('grade') === $k)>{{ $l }}</option>@endforeach</select>
    <div class="flex gap-2"><button class="btn-dark !px-5 !py-2">Filter</button><a href="{{ url()->current() }}" class="btn-line !px-5 !py-2">Reset</a></div>
</form>
<form method="post" action="{{ route('admin.pairs.bulk') }}" x-data="{ all: false, n: 0, count() { this.n = document.querySelectorAll('input[name=\'ids[]\']:checked').length } }">@csrf
    <div class="sticky top-0 z-10 mt-4 flex flex-wrap items-end gap-2 border border-line bg-white p-3">
        <span class="mr-2 text-sm" x-text="n + ' selected'"></span>
        <div><label class="label" for="to">Move to</label><select id="to" name="to" class="field !py-2" required><option value="">Choose…</option>@foreach($targets as $t)<option value="{{ $t }}">{{ $labels[$t][0] }}</option>@endforeach</select></div>
        <div class="min-w-[220px] flex-1"><label class="label" for="note">Note (required for unsellable or rejected)</label><input id="note" name="note" class="field !py-2" maxlength="255"></div>
        <button class="btn-dark !px-5 !py-2.5" :disabled="n === 0">Apply</button>
    </div>
    <div class="mt-3 overflow-x-auto border border-line bg-white"><table class="w-full min-w-[820px] text-sm"><thead class="bg-beige text-left text-xs uppercase tracking-wider"><tr><th class="p-3"><input type="checkbox" aria-label="Select all" x-model="all" @change="document.querySelectorAll('input[name=\'ids[]\']').forEach(c => c.checked = all); count()"></th><th class="p-3">SKU</th><th class="p-3">Lot / bale</th><th class="p-3">Pair</th><th class="p-3">Type</th><th class="p-3">Size</th><th class="p-3">Grade</th><th class="p-3">Status</th></tr></thead><tbody>
    @forelse($pairs as $p)
        <tr class="border-t border-line"><td class="p-3"><input type="checkbox" name="ids[]" value="{{ $p->id }}" @change="count()" aria-label="Select {{ $p->sku }}"></td><td class="p-3 font-medium">@if(Route::has('admin.pairs.show'))<a class="underline" href="{{ route('admin.pairs.show', $p) }}">{{ $p->sku }}</a>@else{{ $p->sku }}@endif</td><td class="p-3 text-mute">{{ $p->purchase->lot_number }} · {{ $p->bale?->code }}</td><td class="p-3">{{ $p->display_name }}</td><td class="p-3">{{ $p->shoe_type }}</td><td class="p-3">{{ $p->size }}</td><td class="p-3">{{ $p->grade }}</td><td class="p-3">@include('admin.procurement._status', ['status' => $p->status])</td></tr>
    @empty<tr><td colspan="8" class="p-8 text-center text-mute">No pairs in this stage.</td></tr>@endforelse
    </tbody></table></div>
</form>
<div class="mt-4">{{ $pairs->links() }}</div>
@endsection
