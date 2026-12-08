@extends('admin.layout')
@section('title', 'Allocate '.$purchase->lot_number)
@section('content')
@php($M = \App\Support\Money::class) @php($input = $input ?? []) @php($method = old('method', $input['method'] ?? ($purchase->currentAllocation->method ?? 'equal')))
<a href="{{ route('admin.allocation.index') }}" class="text-xs underline">← Cost allocation</a>
<div class="mt-2 flex flex-wrap items-start justify-between gap-3"><div><h1 class="text-4xl">{{ $purchase->lot_number }}</h1><p class="mt-1 text-sm text-mute">{{ $purchase->supplier->name }} · landed cost <strong>{{ $M::format($purchase->landed_cost_pkr) }}</strong></p></div>
    <a href="{{ route('admin.purchases.show', $purchase) }}" class="btn-line !px-4 !py-2.5">Lot details</a></div>
@if($errors->any())<div class="mt-4 border border-sale/30 bg-red-50 p-4 text-sm text-sale" role="alert"><ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
@if($locked)<p class="mt-4 border border-gold/40 bg-white p-3 text-sm" role="status">A pair from this lot is reserved or sold, so its costs are frozen. Corrections are made on the individual pair (a visible, reasoned entry in its ledger).</p>@endif
@if($purchase->allocation_stale)<p class="mt-4 border border-sale/30 bg-red-50 p-3 text-sm text-sale" role="alert">The lot's landed cost changed after the last allocation, so the saved split no longer adds up. Run the allocation again.</p>@endif
@if($unregistered > 0)<p class="mt-4 border border-amber-300 bg-amber-50 p-3 text-sm">{{ $unregistered }} pair(s) were counted into the bales but have no record yet. They cannot share the cost until they are registered (Receiving).</p>@endif
@if($withoutAllocation->isNotEmpty() && $purchase->current_allocation_run_id)<p class="mt-4 border border-amber-300 bg-amber-50 p-3 text-sm">{{ $withoutAllocation->count() }} pair(s) were registered after the last run and carry no acquisition cost yet: {{ $withoutAllocation->take(6)->pluck('sku')->implode(', ') }}{{ $withoutAllocation->count() > 6 ? ' …' : '' }}.</p>@endif

<section class="mt-6 border border-line bg-white p-5"><h2 class="text-xl font-display">Where the lot's cost sits</h2>
    <div class="mt-3 overflow-x-auto"><table class="w-full min-w-[640px] text-sm"><thead class="text-left text-xs uppercase tracking-wider text-mute"><tr><th class="py-2 pr-3">Group</th><th class="py-2 pr-3 text-right">Pairs</th><th class="py-2 pr-3 text-right">Acquisition</th><th class="py-2 pr-3 text-right">Processing</th><th class="py-2 text-right">Cost basis</th></tr></thead><tbody>
    @foreach(['sold' => 'Sold', 'on_sale' => 'Sellable, listed or reserved', 'in_process' => 'Being sorted, inspected, cleaned or repaired', 'written_off' => 'Unsellable (written off)', 'rejected' => 'Rejected (not allocated)'] as $k => $label)
        @php($g = $summary['groups'][$k])
        <tr class="border-t border-line {{ $k === 'written_off' && $g['pairs'] ? 'text-sale' : '' }}"><td class="py-2 pr-3">{{ $label }}</td><td class="py-2 pr-3 text-right">{{ $g['pairs'] }}</td><td class="py-2 pr-3 text-right tabular-nums">{{ $M::format($g['allocated']) }}</td><td class="py-2 pr-3 text-right tabular-nums">{{ $M::format($g['processing']) }}</td><td class="py-2 text-right tabular-nums">{{ $M::format($g['basis']) }}</td></tr>
    @endforeach
        <tr class="border-t border-line font-semibold"><td class="py-2 pr-3">Allocated in total</td><td></td><td class="py-2 pr-3 text-right tabular-nums">{{ $M::format($summary['allocated_total']) }}</td><td></td><td></td></tr>
        <tr><td class="py-1 pr-3">Landed cost not yet allocated</td><td></td><td class="py-1 pr-3 text-right tabular-nums {{ $M::isZero($summary['unallocated']) ? '' : 'text-sale' }}">{{ $M::format($summary['unallocated']) }}</td><td></td><td></td></tr>
    </tbody></table></div>
    <p class="mt-2 text-xs text-mute">Unsellable pairs keep their own share so the loss is visible. It is never silently added to the pairs that can be sold.</p>
</section>

@if(! $locked)
<form method="post" action="{{ route('admin.allocation.preview', $purchase) }}" class="mt-6 space-y-4 border border-line bg-white p-5" x-data="{ method: '{{ $method }}' }">@csrf
    <h2 class="text-xl font-display">{{ $purchase->current_allocation_run_id ? 'Run the allocation again' : 'Allocate the cost' }}</h2>
    <div class="grid gap-3 sm:grid-cols-3">
        @foreach(['equal' => ['Equal', 'Every accepted pair carries the same share.'], 'weighted' => ['Weighted by resale value', 'Shares follow each pair\'s estimated resale value (set on the pair).'], 'manual' => ['Manual', 'You type every amount; they must add up exactly.']] as $k => [$l, $d])
        <label class="cursor-pointer border p-4 text-sm" :class="method === '{{ $k }}' ? 'border-ink bg-ivory/60' : 'border-line'"><input type="radio" name="method" value="{{ $k }}" x-model="method" class="mr-2"><strong>{{ $l }}</strong><span class="mt-1 block text-xs text-mute">{{ $d }}</span></label>
        @endforeach
    </div>
    <div x-show="method !== 'manual'" x-cloak class="border-l-2 border-gold bg-ivory/60 p-3 text-sm"><label class="flex items-start gap-2"><input type="checkbox" name="exclude_unsellable" value="1" class="mt-1" @checked(old('exclude_unsellable', $input['exclude_unsellable'] ?? false))><span>Leave unsellable pairs out and spread their share over the other pairs. <span class="text-mute">Off by default: the loss then stays on the unsellable pairs where it can be seen. If you tick this, the run records exactly how much was moved.</span></span></label></div>
    @if($unregistered > 0)<label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirm_partial" value="1" class="mt-1" @checked(old('confirm_partial', $input['confirm_partial'] ?? false))><span>Allocate anyway, even though {{ $unregistered }} counted pair(s) have no record yet.</span></label>@endif
    <div x-show="method === 'manual'" x-cloak><p class="text-sm text-mute">Enter the amount each pair carries. Total so far: <strong x-data x-text="'Rs. ' + [...document.querySelectorAll('[data-amt]')].reduce((s, i) => s + (parseFloat(String(i.value).replace(/,/g, '')) || 0), 0).toLocaleString('en-PK', { minimumFractionDigits: 2 })"></strong> of {{ $M::format($purchase->landed_cost_pkr) }}</p>
        <div class="mt-2 max-h-96 overflow-auto border border-line"><table class="w-full text-sm"><thead class="sticky top-0 bg-beige text-left text-xs uppercase tracking-wider"><tr><th class="p-2">SKU</th><th class="p-2">Pair</th><th class="p-2">Status</th><th class="p-2">Amount (Rs.)</th></tr></thead><tbody>
        @foreach($pairs->where('status', '!=', 'rejected') as $pp)
            @php($planned = collect($plan['rows'] ?? [])->first(fn ($r) => $r['pair']->id === $pp->id))
            <tr class="border-t border-line"><td class="p-2">{{ $pp->sku }}</td><td class="p-2">{{ $pp->display_name }}</td><td class="p-2">@include('admin.procurement._status', ['status' => $pp->status])</td><td class="p-2"><input name="amounts[{{ $pp->id }}]" data-amt inputmode="decimal" class="field !w-36 !py-1.5" value="{{ old("amounts.{$pp->id}", $input['amounts'][$pp->id] ?? ($planned['amount'] ?? $pp->allocated_cost)) }}"></td></tr>
        @endforeach</tbody></table></div></div>
    <div><label class="label" for="note">Note (optional)</label><input id="note" name="note" class="field" maxlength="255" value="{{ old('note', $input['note'] ?? '') }}"></div>
    <div class="flex flex-wrap gap-2"><button class="btn-line !px-5 !py-2.5">Preview the split</button>
        @if($plan)<button formaction="{{ route('admin.allocation.store', $purchase) }}" class="btn-dark !px-5 !py-2.5" onclick="return confirm('Save this allocation? The previous allocation (if any) is kept in the history.')">Apply this allocation</button>@endif</div>
</form>
@endif

@if($plan)
<section class="mt-6 border-2 border-gold bg-white p-5"><h2 class="text-xl font-display">Preview: {{ ucfirst($plan['method']) }} allocation (not saved yet)</h2>
    <p class="mt-1 text-sm">{{ $M::format($plan['landed']) }} over {{ count($plan['rows']) }} pair(s) = <strong>{{ $M::format($plan['total']) }}</strong> {!! $M::cmp($plan['total'], $plan['landed']) === 0 ? '<span class="text-ok">(adds up exactly)</span>' : '<span class="text-sale">(does not add up)</span>' !!}</p>
    @if($plan['exclude_unsellable'])<p class="mt-2 text-sm text-sale">Unsellable pairs are left out: {{ $M::format($plan['moved_writeoff']) }} that they would have carried moves onto the other pairs.</p>@endif
    @if($plan['excluded']->isNotEmpty())<p class="mt-2 text-xs text-mute">Not allocated: {{ $plan['excluded']->count() }} pair(s) ({{ $plan['excluded']->pluck('status')->countBy()->map(fn ($n, $s) => "$n $s")->implode(', ') }}).</p>@endif
    <div class="mt-3 max-h-80 overflow-auto border border-line"><table class="w-full text-sm"><thead class="sticky top-0 bg-beige text-left text-xs uppercase tracking-wider"><tr><th class="p-2">SKU</th><th class="p-2">Pair</th><th class="p-2">Status</th><th class="p-2 text-right">Resale est.</th><th class="p-2 text-right">Share</th></tr></thead><tbody>
    @foreach($plan['rows'] as $r)<tr class="border-t border-line"><td class="p-2">{{ $r['pair']->sku }}</td><td class="p-2">{{ $r['pair']->display_name }}</td><td class="p-2">@include('admin.procurement._status', ['status' => $r['pair']->status])</td><td class="p-2 text-right tabular-nums">{{ $r['pair']->estimated_value ? $M::format($r['pair']->estimated_value) : '' }}</td><td class="p-2 text-right tabular-nums">{{ $M::format($r['amount']) }}</td></tr>@endforeach
    </tbody></table></div></section>
@endif

<section class="mt-6 border border-line bg-white p-5"><h2 class="text-xl font-display">Allocation history</h2>
    <ul class="mt-3 divide-y divide-line text-sm">@forelse($runs as $r)
        <li class="py-2"><strong>Run #{{ $r->id }}</strong> · {{ ucfirst($r->method) }} · {{ $M::format($r->total_allocated) }} over {{ $r->pairs_count }} pair(s) · {{ $r->created_at?->format('d M Y H:i') }}{{ $r->creator ? ' · '.$r->creator->name : '' }}
            @if($r->is_current)<span class="ml-1 bg-green-100 px-1.5 py-0.5 text-xs text-green-900">Current</span>@else<span class="ml-1 bg-beige px-1.5 py-0.5 text-xs">Replaced {{ $r->superseded_at?->format('d M Y') }} by #{{ $r->superseded_by }}</span>@endif
            @if($r->excluded_unsellable)<span class="block text-xs text-sale">Unsellable pairs left out; {{ $M::format($r->moved_writeoff) }} moved onto the others.</span>@endif @if($r->note)<span class="block text-xs text-mute">{{ $r->note }}</span>@endif</li>
    @empty<li class="py-2 text-mute">No allocation has been run for this lot.</li>@endforelse</ul></section>

<section class="mt-6 border border-line bg-white p-5"><h2 class="text-xl font-display">Pairs and their costs</h2>
    <div class="mt-3 max-h-[28rem] overflow-auto"><table class="w-full min-w-[720px] text-sm"><thead class="sticky top-0 bg-white text-left text-xs uppercase tracking-wider text-mute"><tr><th class="py-2 pr-3">SKU</th><th class="py-2 pr-3">Pair</th><th class="py-2 pr-3">Status</th><th class="py-2 pr-3 text-right">Acquisition</th><th class="py-2 pr-3 text-right">Processing</th><th class="py-2 text-right">Cost basis</th></tr></thead><tbody>
    @foreach($pairs as $pp)<tr class="border-t border-line"><td class="py-2 pr-3"><a class="underline" href="{{ route('admin.pairs.show', $pp) }}">{{ $pp->sku }}</a></td><td class="py-2 pr-3">{{ $pp->display_name }}</td><td class="py-2 pr-3">@include('admin.procurement._status', ['status' => $pp->status])</td><td class="py-2 pr-3 text-right tabular-nums">{{ $M::format($pp->allocated_cost) }}</td><td class="py-2 pr-3 text-right tabular-nums">{{ $M::format($pp->processing_cost) }}</td><td class="py-2 text-right tabular-nums">{{ $M::format($pp->cost_basis) }}</td></tr>@endforeach
    </tbody></table></div></section>
@endsection
