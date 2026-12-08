@extends('admin.layout')
@section('title', 'Receiving '.$purchase->lot_number)
@section('content')
<a href="{{ route('admin.receiving.index') }}" class="text-xs underline">← Receiving</a>
<h1 class="mt-2 text-4xl">Receive {{ $purchase->lot_number }}</h1>
<p class="mt-1 text-sm text-mute">{{ $purchase->supplier->name }} · {{ config('zaari.procurement.purchase_statuses')[$purchase->status] ?? $purchase->status }} · {{ number_format($purchase->pairs_expected) }} pairs expected in {{ $purchase->bales_expected }} bale(s)</p>
@if($errors->any())<div class="mt-4 border border-sale/30 bg-red-50 p-4 text-sm text-sale" role="alert"><ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

<div class="mt-5 grid gap-3 sm:grid-cols-4">
    @foreach([['Bales counted', $summary['counted'].' / '.$summary['total']], ['Expected (counted bales)', number_format($summary['expected'])], ['Received', number_format($summary['received'])], ['Difference', ($summary['difference'] > 0 ? '+' : '').$summary['difference']]] as [$l, $v])
    <div class="border border-line bg-white p-4"><p class="text-xs uppercase tracking-wider text-mute">{{ $l }}</p><p class="mt-1 text-2xl font-display {{ $l === 'Difference' && $summary['difference'] < 0 ? 'text-sale' : '' }}">{{ $v }}</p></div>
    @endforeach
</div>

<form method="post" action="{{ route('admin.receiving.store', $purchase) }}" class="mt-6 border border-line bg-white p-5">@csrf
    <div class="flex flex-wrap items-end justify-between gap-3"><h2 class="text-xl font-display">Count the bales</h2>
        <div><label class="label" for="received_at">Date received</label><input id="received_at" type="date" name="received_at" value="{{ old('received_at', now()->toDateString()) }}" class="field !py-2" required max="{{ now()->toDateString() }}"></div></div>
    <p class="mt-1 text-xs text-mute">Leave a bale empty if it has not been opened yet. If the count differs from the expected number you must say why.</p>
    <div class="mt-3 overflow-x-auto"><table class="w-full min-w-[760px] text-sm"><thead class="text-left text-xs uppercase tracking-wider text-mute"><tr><th class="py-2 pr-3">Bale</th><th class="py-2 pr-3">Expected</th><th class="py-2 pr-3">Counted</th><th class="py-2 pr-3">Difference</th><th class="py-2 pr-3">Weight kg</th><th class="py-2">Explanation of any difference</th></tr></thead><tbody>
    @foreach($purchase->bales as $b)
        @php($cur = old("rows.{$b->id}.received", $b->pairs_received))
        <tr class="border-t border-line align-top"><td class="py-2 pr-3 font-medium">{{ $b->code }}</td><td class="py-2 pr-3">{{ $b->pairs_expected }}</td>
            <td class="py-2 pr-3"><input type="number" min="{{ $b->registered }}" max="20000" name="rows[{{ $b->id }}][received]" value="{{ $cur }}" class="field !w-24 !py-1.5" aria-label="Pairs counted in {{ $b->code }}">@error("rows.{$b->id}.received")<p class="err">{{ $message }}</p>@enderror</td>
            <td class="py-2 pr-3 tabular-nums {{ $b->discrepancy < 0 ? 'text-sale' : ($b->discrepancy > 0 ? 'text-ok' : '') }}">{{ $b->discrepancy === null ? '' : (($b->discrepancy > 0 ? '+' : '').$b->discrepancy) }}</td>
            <td class="py-2 pr-3"><input type="number" step="0.01" min="0" name="rows[{{ $b->id }}][weight_kg]" value="{{ old("rows.{$b->id}.weight_kg", $b->weight_kg) }}" class="field !w-24 !py-1.5" aria-label="Weight of {{ $b->code }}"></td>
            <td class="py-2"><input name="rows[{{ $b->id }}][note]" value="{{ old("rows.{$b->id}.note", $b->discrepancy_note) }}" maxlength="1000" class="field !py-1.5" placeholder="e.g. 3 pairs water damaged, bale opened at the port" aria-label="Explanation for {{ $b->code }}">@error("rows.{$b->id}.note")<p class="err">{{ $message }}</p>@enderror</td></tr>
    @endforeach
    </tbody></table></div>
    @if(in_array($purchase->status, ['ordered', 'in_transit', 'received'], true))<button class="btn-dark mt-4">Record counts</button>@endif
</form>

<section class="mt-6 border border-line bg-white p-5"><h2 class="text-xl font-display">Create pair records</h2>
    <p class="mt-1 text-xs text-mute">As a bale is opened, create one record per pair. Each gets its own SKU and starts as “Received”. You cannot create more than were counted.</p>
    <div class="mt-3 overflow-x-auto"><table class="w-full min-w-[560px] text-sm"><thead class="text-left text-xs uppercase tracking-wider text-mute"><tr><th class="py-2 pr-3">Bale</th><th class="py-2 pr-3">Counted</th><th class="py-2 pr-3">Records created</th><th class="py-2 pr-3">Left to create</th><th class="py-2 pr-3">Bale status</th><th class="py-2"></th></tr></thead><tbody>
    @foreach($purchase->bales as $b)
        <tr class="border-t border-line"><td class="py-2 pr-3 font-medium">{{ $b->code }}</td><td class="py-2 pr-3">{{ $b->pairs_received ?? '—' }}</td><td class="py-2 pr-3">{{ $b->registered }}</td><td class="py-2 pr-3">{{ $b->pairs_received === null ? '—' : max(0, $b->pairs_received - $b->registered) }}</td><td class="py-2 pr-3 capitalize">{{ $b->status }}</td>
        <td class="py-2 text-right">@if($b->pairs_received !== null && $b->pairs_received > $b->registered)<form method="post" action="{{ route('admin.receiving.register', [$purchase, $b]) }}" class="flex items-center justify-end gap-2">@csrf<input type="number" name="count" min="1" max="{{ $b->pairs_received - $b->registered }}" value="{{ $b->pairs_received - $b->registered }}" class="field !w-24 !py-1.5" aria-label="How many pairs to create for {{ $b->code }}"><button class="btn-line !px-3 !py-1.5">Create</button></form>@endif</td></tr>
    @endforeach
    </tbody></table></div>
    @if($counts)<div class="mt-4 flex flex-wrap gap-2 border-t border-line pt-4 text-sm"><span class="text-mute">Pairs in this lot:</span>@foreach($counts as $status => $n)<span>@include('admin.procurement._status', ['status' => $status]) <strong>{{ $n }}</strong></span>@endforeach</div>@endif
</section>
@endsection
