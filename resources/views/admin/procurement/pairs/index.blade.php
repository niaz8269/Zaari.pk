@extends('admin.layout')
@section('title', 'Individual pairs')
@section('content')
@php($labels = config('zaari.procurement.pair_statuses')) @php($M = \App\Support\Money::class)
<div class="flex flex-wrap items-end justify-between gap-3"><div><h1 class="text-4xl">Individual pairs</h1><p class="mt-1 text-sm text-mute">{{ $pairs->total() }} pair(s) match. Every pair has its own SKU, photographs and history.</p></div>
    <a href="{{ route('admin.pairs.export', request()->query()) }}" class="btn-line !px-4 !py-2.5">Export CSV</a></div>
<div class="mt-4 flex flex-wrap gap-2 text-xs">@foreach($labels as $k => [$l])<a href="{{ route('admin.pairs.index', ['status' => $k]) }}" class="border border-line bg-white px-3 py-1.5 hover:border-ink {{ request('status') === $k ? 'border-ink' : '' }}">{{ $l }} <strong>{{ $counts[$k] ?? 0 }}</strong></a>@endforeach</div>
<form method="get" class="mt-4 grid gap-2 border border-line bg-white p-4 sm:grid-cols-2 lg:grid-cols-6">
    <input name="q" value="{{ request('q') }}" placeholder="SKU, brand, model, colour, defect" class="field !py-2 lg:col-span-2" aria-label="Search">
    <select name="status" class="field !py-2" aria-label="Status"><option value="">Any status</option>@foreach($labels as $k => [$l])<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select>
    <select name="purchase_id" class="field !py-2" aria-label="Lot"><option value="">All lots</option>@foreach($lots as $id => $n)<option value="{{ $id }}" @selected(request('purchase_id') == $id)>{{ $n }}</option>@endforeach</select>
    <select name="grade" class="field !py-2" aria-label="Grade"><option value="">Any grade</option>@foreach(config('zaari.procurement.grades') as $k => $l)<option value="{{ $k }}" @selected(request('grade') === $k)>{{ $l }}</option>@endforeach</select>
    <select name="shoe_type" class="field !py-2" aria-label="Type"><option value="">Any type</option>@foreach(config('zaari.procurement.shoe_types') as $k => $l)<option value="{{ $k }}" @selected(request('shoe_type') === $k)>{{ $l }}</option>@endforeach</select>
    <select name="brand" class="field !py-2" aria-label="Brand"><option value="">Any brand</option>@foreach($brands as $b)<option @selected(request('brand') === $b)>{{ $b }}</option>@endforeach</select>
    <select name="size" class="field !py-2" aria-label="Size"><option value="">Any size</option>@foreach($sizes as $s)<option @selected(request('size') === (string) $s)>{{ $s }}</option>@endforeach</select>
    <select name="photos" class="field !py-2" aria-label="Photos"><option value="">Photos: any</option><option value="none" @selected(request('photos') === 'none')>No photos</option><option value="some" @selected(request('photos') === 'some')>Has photos</option></select>
    <select name="sort" class="field !py-2" aria-label="Sort"><option value="newest">Newest first</option><option value="oldest" @selected(request('sort') === 'oldest')>Oldest first</option><option value="sku" @selected(request('sort') === 'sku')>SKU</option><option value="size" @selected(request('sort') === 'size')>Size</option><option value="grade" @selected(request('sort') === 'grade')>Grade</option><option value="updated" @selected(request('sort') === 'updated')>Recently changed</option></select>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="unidentified" value="1" @checked(request('unidentified'))> Unidentified only</label>
    <div class="flex gap-2 lg:col-span-2"><button class="btn-dark !px-5 !py-2">Filter</button><a href="{{ route('admin.pairs.index') }}" class="btn-line !px-5 !py-2">Reset</a></div>
</form>
<form method="post" x-data="{ n: 0, all: false, count() { this.n = document.querySelectorAll('input[name=\'ids[]\']:checked').length } }">@csrf
    <details class="mt-4 border border-line bg-white" :open="n > 0"><summary class="cursor-pointer p-3 text-sm font-medium"><span x-text="n + ' selected'"></span>: bulk actions</summary>
        <div class="grid gap-3 border-t border-line p-3 sm:grid-cols-2 lg:grid-cols-4">
            <div><label class="label" for="to">Move to status</label><select id="to" name="to" class="field !py-2"><option value="">Choose…</option>@foreach(\App\Services\PairService::WORKFLOW as $t)<option value="{{ $t }}">{{ $labels[$t][0] }}</option>@endforeach</select></div>
            <div><label class="label" for="note">Note (needed for unsellable or rejected)</label><input id="note" name="note" class="field !py-2" maxlength="255"></div>
            <div class="flex items-end"><button class="btn-dark !px-4 !py-2.5" formaction="{{ route('admin.pairs.bulk') }}" :disabled="n === 0">Move status</button></div><div></div>
            <div><label class="label" for="b_grade">Set grade</label><select id="b_grade" name="grade" class="field !py-2"><option value="">no change</option>@foreach(config('zaari.procurement.grades') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            <div><label class="label" for="b_type">Set type</label><select id="b_type" name="shoe_type" class="field !py-2"><option value="">no change</option>@foreach(config('zaari.procurement.shoe_types') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            <div><label class="label" for="b_col">Set colour</label><input id="b_col" name="colour" class="field !py-2" maxlength="60"></div>
            @if($money)<div><label class="label" for="b_price">Set selling price (Rs.)</label><input id="b_price" type="number" min="0" name="selling_price" class="field !py-2"></div>@endif
            <div class="flex items-end"><button class="btn-dark !px-4 !py-2.5" formaction="{{ route('admin.pairs.bulk-edit') }}" :disabled="n === 0">Apply changes</button></div>
            @if($money)<div class="flex flex-wrap items-end gap-2 sm:col-span-2"><button name="action" value="publish" class="btn-dark !px-4 !py-2.5" formaction="{{ route('admin.pairs.bulk-listing') }}" :disabled="n === 0">Publish selected</button><button name="action" value="unpublish" class="btn-line !px-4 !py-2.5" formaction="{{ route('admin.pairs.bulk-listing') }}" :disabled="n === 0">Take selected off sale</button></div>@endif
        </div></details>
    <div class="mt-3 overflow-x-auto border border-line bg-white"><table class="w-full min-w-[900px] text-sm"><thead class="bg-beige text-left text-xs uppercase tracking-wider"><tr><th class="p-3"><input type="checkbox" aria-label="Select all" x-model="all" @change="document.querySelectorAll('input[name=\'ids[]\']').forEach(c => c.checked = all); count()"></th><th class="p-3"></th><th class="p-3">SKU</th><th class="p-3">Pair</th><th class="p-3">Size</th><th class="p-3">Grade</th><th class="p-3">Status</th>@if($money)<th class="p-3 text-right">Cost basis</th><th class="p-3 text-right">Price</th>@endif</tr></thead><tbody>
    @forelse($pairs as $p)
        <tr class="border-t border-line hover:bg-ivory/50"><td class="p-3"><input type="checkbox" name="ids[]" value="{{ $p->id }}" @change="count()" aria-label="Select {{ $p->sku }}"></td>
            <td class="p-2">@if($p->primary_photo)<img src="{{ $p->primary_photo->url }}" alt="" class="h-12 w-12 object-cover" loading="lazy">@else<span class="flex h-12 w-12 items-center justify-center bg-beige text-[10px] text-mute">no photo</span>@endif</td>
            <td class="p-3 font-medium"><a class="underline" href="{{ route('admin.pairs.show', $p) }}">{{ $p->sku }}</a><span class="block text-xs font-normal text-mute">{{ $p->purchase->lot_number }}</span></td>
            <td class="p-3">{{ $p->display_name }}<span class="block text-xs text-mute">{{ collect([$p->shoe_type, $p->colour])->filter()->implode(' · ') }}</span></td><td class="p-3">{{ $p->size ? $p->size.' '.$p->size_system : '' }}</td><td class="p-3">{{ $p->grade }}</td><td class="p-3">@include('admin.procurement._status', ['status' => $p->status])</td>
            @if($money)<td class="p-3 text-right tabular-nums">{{ $M::format($p->cost_basis) }}</td><td class="p-3 text-right tabular-nums">{{ $p->selling_price ? 'Rs. '.number_format($p->selling_price) : '' }}</td>@endif</tr>
    @empty<tr><td colspan="9" class="p-8 text-center text-mute">No pairs match.</td></tr>@endforelse
    </tbody></table></div>
</form>
<div class="mt-4">{{ $pairs->links() }}</div>
@endsection
