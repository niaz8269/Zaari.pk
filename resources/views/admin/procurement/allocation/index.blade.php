@extends('admin.layout')
@section('title', 'Cost allocation')
@section('content')
@php($M = \App\Support\Money::class)
<h1 class="text-4xl">Cost allocation</h1>
<p class="mt-1 text-sm text-mute">Spread each lot's landed cost over its pairs, to the paisa. Costs freeze when a pair from the lot is reserved or sold.</p>
<div class="mt-4 flex flex-wrap gap-2 text-sm">@foreach(['all' => 'All lots with pairs', 'needs' => 'Not allocated yet', 'stale' => 'Needs re-allocation', 'done' => 'Allocated'] as $k => $l)<a href="{{ route('admin.allocation.index', ['show' => $k]) }}" class="border px-4 py-2 {{ $filter === $k ? 'border-ink bg-ink text-ivory' : 'border-line bg-white hover:border-ink' }}">{{ $l }}</a>@endforeach</div>
<div class="mt-5 overflow-x-auto border border-line bg-white"><table class="w-full min-w-[800px] text-sm"><thead class="bg-beige text-left text-xs uppercase tracking-wider"><tr><th class="p-3">Lot</th><th class="p-3">Supplier</th><th class="p-3 text-right">Pairs</th><th class="p-3 text-right">Landed cost</th><th class="p-3">Allocation</th><th class="p-3"></th></tr></thead><tbody>
@forelse($purchases as $p)
<tr class="border-t border-line"><td class="p-3 font-medium">{{ $p->lot_number }}</td><td class="p-3">{{ $p->supplier->name }}</td><td class="p-3 text-right">{{ $p->accepted_pairs_count }} / {{ $p->pairs_count }}</td><td class="p-3 text-right tabular-nums">{{ $M::format($p->landed_cost_pkr) }}</td>
<td class="p-3">@if($p->locked)<span class="bg-beige px-2 py-0.5 text-xs">Frozen (reserved or sold)</span>@elseif(! $p->current_allocation_run_id)<span class="bg-amber-100 px-2 py-0.5 text-xs text-amber-900">Not allocated</span>@elseif($p->allocation_stale)<span class="bg-red-100 px-2 py-0.5 text-xs text-red-900">Cost changed: re-allocate</span>@else<span class="bg-green-100 px-2 py-0.5 text-xs text-green-900">{{ ucfirst($p->currentAllocation->method) }}</span>@endif</td>
<td class="p-3 text-right"><a class="underline" href="{{ route('admin.allocation.show', $p) }}">Open</a></td></tr>
@empty<tr><td colspan="6" class="p-8 text-center text-mute">No lots with pairs yet.</td></tr>@endforelse
</tbody></table></div><div class="mt-4">{{ $purchases->links() }}</div>
@endsection
