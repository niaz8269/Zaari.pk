@php($M = \App\Support\Money::class)
<section class="border border-line bg-white p-5 text-sm"><h2 class="text-xl font-display">Cost</h2>
    <dl class="mt-3 space-y-1.5"><div class="flex justify-between"><dt>Allocated acquisition</dt><dd class="tabular-nums">{{ $M::format($pair->allocated_cost) }}</dd></div><div class="flex justify-between"><dt>Cleaning, repair, other</dt><dd class="tabular-nums">{{ $M::format($pair->processing_cost) }}</dd></div><div class="flex justify-between border-t border-line pt-2 font-semibold"><dt>Cost basis</dt><dd class="tabular-nums">{{ $M::format($pair->cost_basis) }}</dd></div></dl>
    @if($pair->cost_locked_at)<p class="mt-3 text-xs text-mute">Sold: cost locked {{ $pair->cost_locked_at->format('d M Y') }}. Changes now are flagged post-sale adjustments.</p>@endif
    <h3 class="mt-5 text-xs font-semibold uppercase tracking-wider">Ledger</h3>
    <ul class="mt-2 space-y-2">@forelse($pair->costEntries as $e)
        <li class="border border-line p-2 {{ $e->voided_at ? 'bg-beige/60 text-mute' : '' }}"><div class="flex justify-between gap-2"><span class="{{ $e->voided_at ? 'line-through' : 'font-medium' }}">{{ ucfirst($e->kind) }}@if($e->post_sale) <span class="no-underline bg-amber-100 px-1 text-[10px] uppercase text-amber-900">post-sale</span>@endif</span><span class="tabular-nums {{ $e->voided_at ? 'line-through' : '' }}">{{ $M::format($e->amount) }}</span></div>
            <p class="text-xs">{{ $e->created_at->format('d M Y H:i') }}{{ $e->user ? ' · '.$e->user->name : '' }}@if($e->allocation_run_id) · run #{{ $e->allocation_run_id }}@endif</p>
            @if($e->reason)<p class="text-xs">{{ $e->reason }}</p>@endif
            @if($e->voided_at)<p class="text-xs">Voided {{ $e->voided_at->format('d M Y') }}: {{ $e->voided_reason }}</p>
            @elseif(! $e->allocation_run_id && ! $pair->cost_locked_at)<form method="post" action="{{ route('admin.pairs.costs.void', [$pair, $e]) }}" class="mt-1 flex gap-1">@csrf<input name="reason" required minlength="5" maxlength="255" placeholder="Reason to void" class="field !py-1 !text-xs" aria-label="Reason to void this line"><button class="text-xs underline">Void</button></form>@endif</li>
    @empty<li class="text-mute">No cost lines yet.</li>@endforelse</ul>
    <form method="post" action="{{ route('admin.pairs.costs.store', $pair) }}" class="mt-4 space-y-2 border-t border-line pt-4">@csrf
        <h3 class="text-xs font-semibold uppercase tracking-wider">{{ $pair->cost_locked_at ? 'Add a post-sale correction' : 'Add a cost' }}</h3>
        <select name="kind" class="field !py-2" aria-label="Cost type"><option value="cleaning">Cleaning</option><option value="repair">Repair</option><option value="other">Other</option><option value="acquisition">Acquisition (manual)</option></select>
        <input name="amount" class="field !py-2" inputmode="decimal" placeholder="Amount (Rs.), negative = correction" required aria-label="Amount">
        <input name="reason" class="field !py-2" maxlength="255" placeholder="{{ $pair->cost_locked_at ? 'Reason (required)' : 'Reason / note (required for corrections)' }}" aria-label="Reason">
        @error('kind')<p class="err">{{ $message }}</p>@enderror @error('amount')<p class="err">{{ $message }}</p>@enderror @error('reason')<p class="err">{{ $message }}</p>@enderror @error('entry')<p class="err">{{ $message }}</p>@enderror
        <button class="btn-dark !px-4 !py-2">Record</button></form>
</section>
