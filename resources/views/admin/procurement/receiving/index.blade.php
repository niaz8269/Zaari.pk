@extends('admin.layout')
@section('title', 'Receiving')
@section('content')
<h1 class="text-4xl">Receiving</h1>
<p class="mt-1 text-sm text-mute">Record what actually arrived, bale by bale. Differences from the expected count are kept with an explanation.</p>
<div class="mt-4 flex flex-wrap gap-2 text-sm">
    @foreach(['open' => 'Needs counting', 'discrepancies' => 'With differences', 'all' => 'All lots'] as $k => $l)<a href="{{ route('admin.receiving.index', ['show' => $k]) }}" class="border px-4 py-2 {{ $show === $k ? 'border-ink bg-ink text-ivory' : 'border-line bg-white hover:border-ink' }}">{{ $l }}</a>@endforeach
</div>
<div class="mt-5 overflow-x-auto border border-line bg-white"><table class="w-full min-w-[720px] text-sm"><thead class="bg-beige text-left text-xs uppercase tracking-wider"><tr><th class="p-3">Lot</th><th class="p-3">Supplier</th><th class="p-3">Date</th><th class="p-3">Status</th><th class="p-3 text-right">Bales counted</th><th class="p-3 text-right">Pairs expected</th><th class="p-3"></th></tr></thead><tbody>
@forelse($purchases as $p)
<tr class="border-t border-line"><td class="p-3 font-medium">{{ $p->lot_number }}</td><td class="p-3">{{ $p->supplier->name }}</td><td class="p-3">{{ $p->purchase_date->format('d M Y') }}</td><td class="p-3">{{ config('zaari.procurement.purchase_statuses')[$p->status] ?? $p->status }}</td><td class="p-3 text-right">{{ $p->counted_bales_count }} / {{ $p->bales_count }}</td><td class="p-3 text-right">{{ number_format($p->pairs_expected) }}</td><td class="p-3 text-right"><a class="underline" href="{{ route('admin.receiving.show', $p) }}">Open</a></td></tr>
@empty<tr><td colspan="7" class="p-8 text-center text-mute">Nothing here.</td></tr>@endforelse
</tbody></table></div><div class="mt-4">{{ $purchases->links() }}</div>
@endsection
