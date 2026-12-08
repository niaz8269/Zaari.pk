@extends('admin.layout')
@section('title', 'Bales')
@section('content')
<h1 class="text-4xl">Bales</h1><p class="mt-1 text-sm text-mute">Every bale from every lot: what was expected, what was counted and how far sorting has got.</p>
<form method="get" class="mt-4 grid gap-2 border border-line bg-white p-4 sm:grid-cols-2 lg:grid-cols-5"><input name="q" value="{{ request('q') }}" placeholder="Bale code" class="field !py-2" aria-label="Search">
    <select name="purchase_id" class="field !py-2" aria-label="Lot"><option value="">All lots</option>@foreach($lots as $id => $n)<option value="{{ $id }}" @selected(request('purchase_id') == $id)>{{ $n }}</option>@endforeach</select>
    <select name="status" class="field !py-2" aria-label="Status"><option value="">Any status</option>@foreach(['expected' => 'Expected', 'received' => 'Received', 'sorting' => 'Sorting', 'sorted' => 'Sorted'] as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="differences" value="1" @checked(request('differences'))> Only bales with a difference</label>
    <div class="flex gap-2"><button class="btn-dark !px-5 !py-2">Filter</button><a href="{{ route('admin.bales.index') }}" class="btn-line !px-5 !py-2">Reset</a></div></form>
<div class="mt-5 overflow-x-auto border border-line bg-white"><table class="w-full min-w-[800px] text-sm"><thead class="bg-beige text-left text-xs uppercase tracking-wider"><tr><th class="p-3">Bale</th><th class="p-3">Supplier</th><th class="p-3 text-right">Expected</th><th class="p-3 text-right">Counted</th><th class="p-3 text-right">Difference</th><th class="p-3 text-right">Pair records</th><th class="p-3">Status</th><th class="p-3">Note</th></tr></thead><tbody>
@forelse($bales as $b)
<tr class="border-t border-line align-top"><td class="p-3 font-medium"><a class="underline" href="{{ route('admin.receiving.show', $b->purchase_id) }}">{{ $b->code }}</a></td><td class="p-3">{{ $b->purchase->supplier->name }}</td><td class="p-3 text-right">{{ $b->pairs_expected }}</td><td class="p-3 text-right">{{ $b->pairs_received ?? '—' }}</td><td class="p-3 text-right {{ $b->discrepancy < 0 ? 'text-sale' : ($b->discrepancy > 0 ? 'text-ok' : '') }}">{{ $b->discrepancy === null ? '' : (($b->discrepancy > 0 ? '+' : '').$b->discrepancy) }}</td><td class="p-3 text-right">{{ $b->pairs_count }}</td><td class="p-3 capitalize">{{ $b->status }}</td><td class="p-3 text-xs text-mute">{{ $b->discrepancy_note }}</td></tr>
@empty<tr><td colspan="8" class="p-8 text-center text-mute">No bales match.</td></tr>@endforelse</tbody></table></div>
<div class="mt-4">{{ $bales->links() }}</div>
@endsection
