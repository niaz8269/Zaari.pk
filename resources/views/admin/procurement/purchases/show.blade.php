@extends('admin.layout')
@section('title', $purchase->lot_number)
@section('content')
@php($M = \App\Support\Money::class) @php($st = config('zaari.procurement.purchase_statuses')) @php($ps = config('zaari.procurement.payment_statuses'))
<a href="{{ route('admin.purchases.index') }}" class="text-xs underline">← Bulk purchases</a>
<div class="mt-2 flex flex-wrap items-start justify-between gap-3">
    <div><h1 class="text-4xl">{{ $purchase->lot_number }}</h1><p class="mt-1 text-sm text-mute">{{ $purchase->supplier->name }} · {{ $purchase->purchase_date->format('d M Y') }} · {{ $st[$purchase->status] ?? $purchase->status }} · {{ $ps[$purchase->payment_status] ?? $purchase->payment_status }}</p></div>
    <div class="flex flex-wrap gap-2"><a href="{{ route('admin.receiving.show', $purchase) }}" class="btn-dark !px-4 !py-2.5">Receiving and pairs</a><a href="{{ route('admin.allocation.show', $purchase) }}" class="btn-line !px-4 !py-2.5">Cost allocation</a><a href="{{ route('admin.purchases.edit', $purchase) }}" class="btn-line !px-4 !py-2.5">Edit costs and details</a>
        @foreach(['in_transit' => 'Mark in transit', 'cancelled' => 'Cancel lot', 'closed' => 'Close lot'] as $to => $label)
            @if(in_array($to, ['ordered' => ['in_transit', 'cancelled'], 'in_transit' => ['cancelled'], 'received' => ['closed']][$purchase->status] ?? [], true))<form method="post" action="{{ route('admin.purchases.status', $purchase) }}" @if($to === 'cancelled') onsubmit="return confirm('Cancel this lot?')" @endif>@csrf<input type="hidden" name="status" value="{{ $to }}"><button class="btn-line !px-4 !py-2.5">{{ $label }}</button></form>@endif
        @endforeach</div>
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-3">
    <section class="border border-line bg-white p-5 text-sm"><h2 class="text-xl font-display">Landed cost</h2>
        <dl class="mt-3 space-y-1.5"><div class="flex justify-between"><dt>Purchase price ({{ $purchase->currency }})</dt><dd class="tabular-nums">{{ number_format((float) $purchase->purchase_price, 2) }}</dd></div>
            @if($purchase->currency !== 'PKR')<div class="flex justify-between text-mute"><dt>× rate</dt><dd class="tabular-nums">{{ rtrim(rtrim($purchase->exchange_rate, '0'), '.') }}</dd></div>@endif
            <div class="flex justify-between"><dt>Price in PKR</dt><dd class="tabular-nums">{{ $M::format($purchase->purchase_price_pkr) }}</dd></div>
            <div class="flex justify-between"><dt>Transport</dt><dd class="tabular-nums">{{ $M::format($purchase->transport_cost) }}</dd></div>
            <div class="flex justify-between"><dt>Import / customs</dt><dd class="tabular-nums">{{ $M::format($purchase->customs_cost) }}</dd></div>
            <div class="flex justify-between"><dt>Other</dt><dd class="tabular-nums">{{ $M::format($purchase->other_cost) }}</dd></div>
            <div class="flex justify-between border-t border-line pt-2 text-base font-semibold"><dt>Total landed cost</dt><dd class="tabular-nums">{{ $M::format($purchase->landed_cost_pkr) }}</dd></div></dl>
    </section>
    <section class="border border-line bg-white p-5 text-sm"><h2 class="text-xl font-display">Payment</h2>
        <dl class="mt-3 space-y-1.5"><div class="flex justify-between"><dt>Paid</dt><dd class="tabular-nums">{{ $M::format($purchase->amount_paid_pkr) }}</dd></div><div class="flex justify-between"><dt>Balance due</dt><dd class="tabular-nums">{{ $M::format($purchase->balance_due_pkr) }}</dd></div><div class="flex justify-between"><dt>Status</dt><dd>{{ $ps[$purchase->payment_status] ?? $purchase->payment_status }}</dd></div></dl>
        <form method="post" action="{{ route('admin.purchases.payment', $purchase) }}" class="mt-4 space-y-2">@csrf
            <label class="label" for="amount_paid_pkr">Total paid so far (PKR)</label><input id="amount_paid_pkr" name="amount_paid_pkr" class="field !py-2" inputmode="decimal" value="{{ $purchase->amount_paid_pkr }}" required>
            <input name="note" class="field !py-2" placeholder="Note (e.g. bank transfer ref)" maxlength="160"><button class="btn-dark !px-4 !py-2">Update payment</button></form>
    </section>
    <section class="border border-line bg-white p-5 text-sm"><h2 class="text-xl font-display">Quantities</h2>
        <dl class="mt-3 space-y-1.5"><div class="flex justify-between"><dt>Bales expected</dt><dd>{{ $purchase->bales_expected }}</dd></div><div class="flex justify-between"><dt>Pairs expected</dt><dd>{{ number_format($purchase->pairs_expected) }}</dd></div><div class="flex justify-between"><dt>Pairs counted (bales)</dt><dd>{{ $purchase->bales->whereNotNull('pairs_received')->isEmpty() ? 'not counted yet' : number_format($purchase->bales->sum('pairs_received')) }}</dd></div>
            @if($purchase->pairs_expected > 0)<div class="flex justify-between text-mute"><dt>Cost per expected pair</dt><dd class="tabular-nums">{{ $M::format(bcdiv($purchase->landed_cost_pkr, (string) $purchase->pairs_expected, 2)) }}</dd></div>@endif</dl>
        @if($purchase->notes)<p class="mt-4 whitespace-pre-line border-t border-line pt-3 text-mute">{{ $purchase->notes }}</p>@endif
    </section>
</div>

<section class="mt-6 border border-line bg-white p-5"><h2 class="text-xl font-display">Bales</h2>
    <div class="mt-3 overflow-x-auto"><table class="w-full min-w-[640px] text-sm"><thead class="text-left text-xs uppercase tracking-wider text-mute"><tr><th class="py-2 pr-3">Bale</th><th class="py-2 pr-3">Expected pairs</th><th class="py-2 pr-3">Received</th><th class="py-2 pr-3">Weight kg</th><th class="py-2 pr-3">Status</th><th class="py-2"></th></tr></thead><tbody>
    @forelse($purchase->bales as $b)
        <tr class="border-t border-line"><form method="post" action="{{ route('admin.purchases.bales.update', [$purchase, $b]) }}">@csrf @method('PUT')
            <td class="py-2 pr-3 font-medium">{{ $b->code }}</td>
            <td class="py-2 pr-3"><input type="number" min="0" name="pairs_expected" value="{{ $b->pairs_expected }}" class="field !w-24 !py-1.5" aria-label="Expected pairs for {{ $b->code }}"></td>
            <td class="py-2 pr-3">{{ $b->pairs_received ?? 'not counted' }}@if($b->discrepancy) <span class="{{ $b->discrepancy < 0 ? 'text-sale' : 'text-ok' }}">({{ $b->discrepancy > 0 ? '+' : '' }}{{ $b->discrepancy }})</span>@endif</td>
            <td class="py-2 pr-3"><input type="number" step="0.01" min="0" name="weight_kg" value="{{ $b->weight_kg }}" class="field !w-24 !py-1.5" aria-label="Weight for {{ $b->code }}"></td>
            <td class="py-2 pr-3 capitalize">{{ $b->status }}</td>
            <td class="py-2 text-right"><button class="text-xs underline">Save</button></td></form>
        </tr>
    @empty<tr><td colspan="6" class="py-4 text-mute">No bales yet.</td></tr>@endforelse
    </tbody></table></div>
    <form method="post" action="{{ route('admin.purchases.bales.store', $purchase) }}" class="mt-4 flex flex-wrap items-end gap-2 border-t border-line pt-4">@csrf
        <div><label class="label" for="nb_pairs">Add a bale: expected pairs</label><input id="nb_pairs" type="number" min="0" name="pairs_expected" value="0" class="field !w-32 !py-2" required></div>
        <div><label class="label" for="nb_w">Weight kg</label><input id="nb_w" type="number" step="0.01" min="0" name="weight_kg" class="field !w-28 !py-2"></div><button class="btn-line !px-4 !py-2.5">Add bale</button></form>
</section>

<section class="mt-6 border border-line bg-white p-5"><h2 class="text-xl font-display">Supplier invoice and documents</h2>
    <ul class="mt-3 divide-y divide-line text-sm">@forelse($purchase->documents as $d)
        <li class="flex flex-wrap items-center justify-between gap-2 py-2"><span><strong>{{ config('zaari.procurement.document_types')[$d->type] ?? $d->type }}</strong> · <a class="underline" href="{{ route('admin.purchases.documents.show', [$purchase, $d]) }}">{{ $d->original_name }}</a> <span class="text-xs text-mute">{{ number_format($d->size / 1024) }} KB · {{ $d->created_at->format('d M Y') }}{{ $d->uploader ? ' · '.$d->uploader->name : '' }}</span></span>
            <form method="post" action="{{ route('admin.purchases.documents.destroy', [$purchase, $d]) }}" onsubmit="return confirm('Remove this document?')">@csrf @method('DELETE')<button class="text-xs text-mute underline">Remove</button></form></li>
    @empty<li class="py-2 text-mute">No documents uploaded yet.</li>@endforelse</ul>
    <form method="post" action="{{ route('admin.purchases.documents.store', $purchase) }}" enctype="multipart/form-data" class="mt-4 flex flex-wrap items-end gap-2 border-t border-line pt-4">@csrf
        <div><label class="label" for="doc_type">Type</label><select id="doc_type" name="type" class="field !py-2">@foreach(config('zaari.procurement.document_types') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div><label class="label" for="doc_file">File (PDF, image, spreadsheet, up to 8 MB)</label><input id="doc_file" type="file" name="file" class="field !py-1.5" required></div><button class="btn-line !px-4 !py-2.5">Upload</button></form>
</section>
@endsection
