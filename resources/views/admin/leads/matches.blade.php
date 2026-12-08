@extends('admin.layout')
@section('title', 'Customers matching '.$product->name)
@section('content')
@php
    $p = $counts['profile']; $brands = config('leads.brands'); $cats = config('leads.categories'); $budgets = config('leads.budgets');
    $msg = fn ($l) => 'Hi '.explode(' ', $l->name)[0].', this is ZAARI. A pair you might like just arrived: '.$product->name.' (Rs. '.number_format($p['price']).') '.route('product.show', $product->slug);
@endphp
<a href="{{ route('admin.products.edit', $product->id) }}" class="text-xs underline">← {{ $product->name }}</a>
<h1 class="mt-2 text-4xl">{{ number_format($counts['total']) }} customer(s) match this product</h1>
<p class="mt-1 text-sm text-mute">Stated interest only, not orders. {{ number_format($counts['marketing']) }} of them agreed to WhatsApp updates and can be included in a campaign; the others may only be contacted about their own enquiry.</p>

<div class="mt-4 border border-line bg-white p-4 text-sm">
    <p class="label">How the match was made</p>
    <ul class="grid gap-1 sm:grid-cols-2">
        <li><span class="text-mute">In-stock sizes (UK):</span> {{ $p['sizes_uk'] ? implode(', ', $p['sizes_uk']) : 'none, so nobody can match' }}</li>
        <li><span class="text-mute">Price:</span> Rs. {{ number_format($p['price']) }} (fits {{ collect($p['bands'])->map(fn ($b) => $budgets[$b]['label'])->implode(' · ') ?: 'no budget band' }})</li>
        <li><span class="text-mute">Brand:</span> {{ $p['brand'] ? $brands[$p['brand']] : ($p['brand_text'] ?: 'unknown') }} @unless($p['brand'])<span class="text-mute">(leads who asked for a specific brand are skipped)</span>@endunless</li>
        <li><span class="text-mute">Category:</span> {{ $p['categories'] ? collect($p['categories'])->map(fn ($c) => $cats[$c])->implode(', ') : 'not recognised (leads who chose specific categories are skipped)' }}</li>
        <li><span class="text-mute">Gender:</span> {{ $p['gender'] ? ucfirst($p['gender']) : 'any' }}</li>
        <li><span class="text-mute">Same size, before other preferences:</span> {{ number_format($counts['same_size']) }} lead(s)</li>
    </ul>
    <p class="mt-2 text-xs text-mute">Leads with no stated preference for a field are never excluded by it. Leads marked not interested or inactive are never matched.</p>
</div>

<div class="mt-4 flex flex-wrap gap-2 text-sm">
    <a href="{{ route('admin.leads.matches', $product->id) }}" class="{{ $onlyMarketing ? 'btn-line' : 'btn-dark' }} !px-4 !py-2">All matches ({{ number_format($counts['total']) }})</a>
    <a href="{{ route('admin.leads.matches', [$product->id, 'reach' => 'marketing']) }}" class="{{ $onlyMarketing ? 'btn-dark' : 'btn-line' }} !px-4 !py-2">Agreed to marketing ({{ number_format($counts['marketing']) }})</a>
</div>

@if(auth()->user()->allows('leads_marketing') && $counts['marketing'])
<p class="mt-3"><a href="{{ route('admin.campaigns.create', ['product' => $product->id]) }}" class="btn-gold !px-5 !py-2.5">Start a campaign for the {{ number_format($counts['marketing']) }} who agreed</a></p>
@endif

<div class="mt-4 overflow-x-auto border border-line bg-white">
<table class="w-full min-w-[820px] text-sm"><thead class="bg-beige text-left text-xs uppercase tracking-wider"><tr><th class="p-3">Lead</th><th class="p-3">Name</th><th class="p-3">Size</th><th class="p-3">Brands</th><th class="p-3">Budget</th><th class="p-3">Marketing</th><th class="p-3">Contact</th></tr></thead>
<tbody>
@forelse($leads as $l)
<tr class="border-t border-line align-top"><td class="p-3"><a class="font-medium underline" href="{{ route('admin.leads.show', $l) }}">{{ $l->lead_code }}</a></td><td class="p-3">{{ $l->name }}</td><td class="p-3">UK {{ $l->size_uk }}</td>
    <td class="p-3">{{ $l->brands->map(fn ($b) => $brands[$b->key] ?? $b->key)->implode(', ') ?: '—' }}</td><td class="p-3">{{ $l->budget_label ?? '—' }}</td>
    <td class="p-3">@if($l->canReceiveMarketing())<span class="text-ok">Agreed</span>@elseif($l->opted_out_at)<span class="text-sale">Opted out</span>@else No @endif</td>
    <td class="p-3">@if($l->contact_consent_at)<a class="underline" target="_blank" rel="noopener" href="{{ $l->whatsapp_url }}?text={{ rawurlencode($msg($l)) }}">WhatsApp</a>@else — @endif</td></tr>
@empty
<tr><td colspan="7" class="p-8 text-center text-mute">No leads match this product yet.</td></tr>
@endforelse
</tbody></table></div>
<div class="mt-4">{{ $leads->links() }}</div>
@endsection
