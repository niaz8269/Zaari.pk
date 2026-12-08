@extends('admin.layout')
@section('title', 'Customer leads')
@section('content')
@php
    $st = config('leads.statuses'); $brands = config('leads.brands'); $cats = config('leads.categories'); $budgets = config('leads.budgets');
    $cards = [
        ['Total leads', $overview['total'], []], ['New', $overview['by_status']['new'] ?? 0, ['status' => 'new']], ['Contacted', $overview['by_status']['contacted'] ?? 0, ['status' => 'contacted']],
        ['Interested', $overview['by_status']['interested'] ?? 0, ['status' => 'interested']], ['Follow-up required', $overview['by_status']['follow_up'] ?? 0, ['status' => 'follow_up']],
        ['Converted', $overview['by_status']['converted'] ?? 0, ['status' => 'converted']], ['Not interested', $overview['by_status']['not_interested'] ?? 0, ['status' => 'not_interested']],
        ['Registered today', $overview['today'], ['from' => today()->toDateString()]], ['This month', $overview['month'], ['from' => now()->startOfMonth()->toDateString()]],
    ];
@endphp
<div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-4xl">Customer leads</h1>
        <p class="mt-1 text-sm text-mute">People who joined through the website form. Their preferences are stated interest, not orders.</p></div>
    @if($canExport)<a href="{{ route('admin.leads.export', request()->query()) }}" class="btn-line !px-4 !py-2.5">Export CSV</a>@endif
</div>

<div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5 xl:grid-cols-9">
    @foreach($cards as [$label, $n, $q])
        <a href="{{ route('admin.leads.index', $q) }}" class="border border-line bg-white p-3 hover:border-ink"><p class="text-[11px] uppercase tracking-wider text-mute">{{ $label }}</p><p class="mt-1 text-2xl font-medium tabular-nums">{{ number_format($n) }}</p></a>
    @endforeach
</div>
<p class="mt-2 text-xs text-mute">{{ number_format($overview['marketing']) }} agreed to WhatsApp updates · {{ number_format($overview['follow_up_due']) }} follow-up(s) due today or overdue
    @if($overview['follow_up_due'])· <a class="underline" href="{{ route('admin.leads.index', ['follow_up' => 'due']) }}">show</a>@endif</p>

<form method="get" class="mt-5 grid gap-2 border border-line bg-white p-4 sm:grid-cols-2 lg:grid-cols-6">
    <input name="q" value="{{ request('q') }}" placeholder="Name, number or lead ID" class="field !py-2" aria-label="Search">
    <select name="status" class="field !py-2" aria-label="Status"><option value="">Any status</option>@foreach($st as $k => $s)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $s['label'] }}</option>@endforeach</select>
    <select name="assigned" class="field !py-2" aria-label="Assigned"><option value="">Anyone</option><option value="none" @selected(request('assigned') === 'none')>Unassigned</option>@foreach($staff as $id => $n)<option value="{{ $id }}" @selected(request('assigned') == $id)>{{ $n }}</option>@endforeach</select>
    <select name="size" class="field !py-2" aria-label="UK size"><option value="">Any size</option>@foreach(config('leads.uk_sizes') as $s)<option value="{{ $s }}" @selected(request('size') === $s)>UK {{ $s }}</option>@endforeach<option value="other" @selected(request('size') === 'other')>Other / not sure</option></select>
    <select name="brand" class="field !py-2" aria-label="Brand"><option value="">Any brand</option>@foreach($brands as $k => $l)<option value="{{ $k }}" @selected(request('brand') === $k)>{{ $l }}</option>@endforeach</select>
    <select name="category" class="field !py-2" aria-label="Category"><option value="">Any category</option>@foreach($cats as $k => $l)<option value="{{ $k }}" @selected(request('category') === $k)>{{ $l }}</option>@endforeach</select>
    <select name="budget" class="field !py-2" aria-label="Budget"><option value="">Any budget</option>@foreach($budgets as $k => $b)<option value="{{ $k }}" @selected(request('budget') === $k)>{{ $b['label'] }}</option>@endforeach</select>
    <select name="gender" class="field !py-2" aria-label="Gender"><option value="">Any gender</option>@foreach(config('leads.genders') as $k => $l)<option value="{{ $k }}" @selected(request('gender') === $k)>{{ $l }}</option>@endforeach</select>
    <select name="source" class="field !py-2" aria-label="Source"><option value="">Any source</option>@foreach($sources as $s)<option value="{{ $s }}" @selected(request('source') === $s)>{{ $s }}</option>@endforeach</select>
    <select name="consent" class="field !py-2" aria-label="Marketing consent"><option value="">Any consent</option><option value="yes" @selected(request('consent') === 'yes')>Agreed to marketing</option><option value="no" @selected(request('consent') === 'no')>Not agreed / opted out</option></select>
    <input type="date" name="from" value="{{ request('from') }}" class="field !py-2" aria-label="Registered from"><input type="date" name="to" value="{{ request('to') }}" class="field !py-2" aria-label="Registered to">
    <div class="flex gap-2 sm:col-span-2 lg:col-span-6"><button class="btn-dark !px-5 !py-2">Filter</button><a href="{{ route('admin.leads.index') }}" class="btn-line !px-5 !py-2">Reset</a><span class="self-center text-sm text-mute">{{ number_format($matching) }} lead(s) match</span></div>
</form>

<form method="post" action="{{ route('admin.leads.bulk') }}" x-data="{ all: false, n: 0 }">@csrf
<div class="mt-4 flex flex-wrap items-center gap-2 border border-line bg-white p-3 text-sm" x-show="n > 0" x-cloak>
    <span x-text="n + ' selected'"></span>
    <select name="status" class="field !w-auto !py-1.5"><option value="">Change status…</option>@foreach($st as $k => $s)<option value="{{ $k }}">{{ $s['label'] }}</option>@endforeach</select>
    <button name="action" value="status" class="btn-line !px-3 !py-1.5">Apply status</button>
    <select name="assigned_to" class="field !w-auto !py-1.5"><option value="">Unassigned</option>@foreach($staff as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
    <button name="action" value="assign" class="btn-line !px-3 !py-1.5">Assign</button>
</div>
<div class="mt-3 overflow-x-auto border border-line bg-white">
<table class="w-full min-w-[980px] text-sm"><thead class="bg-beige text-left text-xs uppercase tracking-wider"><tr>
    <th class="w-8 p-3"><input type="checkbox" x-model="all" @change="$root.querySelectorAll('.lead-cb').forEach(c => c.checked = all); n = all ? $root.querySelectorAll('.lead-cb').length : 0" aria-label="Select all"></th>
    <th class="p-3">Lead</th><th class="p-3">Name</th><th class="p-3">WhatsApp</th><th class="p-3">Size</th><th class="p-3">Brands</th><th class="p-3">Budget</th><th class="p-3">Registered</th><th class="p-3">Source</th><th class="p-3">Status</th><th class="p-3">Assigned</th></tr></thead>
<tbody>
@forelse($leads as $l)
<tr class="border-t border-line align-top hover:bg-ivory/50">
    <td class="p-3"><input type="checkbox" class="lead-cb" name="ids[]" value="{{ $l->id }}" @change="n = $root.querySelectorAll('.lead-cb:checked').length" aria-label="Select {{ $l->lead_code }}"></td>
    <td class="p-3 whitespace-nowrap"><a class="font-medium underline" href="{{ route('admin.leads.show', $l) }}">{{ $l->lead_code }}</a></td>
    <td class="p-3">{{ $l->name }}@if($l->user_id)<span class="ml-1 text-[10px] uppercase text-ok" title="Has an account">· customer</span>@endif
        @if($l->next_follow_up_at && $l->next_follow_up_at->lte(now()->endOfDay()) && ! in_array($l->status, ['converted','not_interested','inactive']))<span class="ml-1 text-[10px] uppercase text-sale">· follow-up due</span>@endif</td>
    <td class="p-3 whitespace-nowrap"><a href="{{ $l->whatsapp_url }}" target="_blank" rel="noopener" class="underline">{{ $l->phone_display }}</a></td>
    <td class="p-3">{{ $l->size_uk === 'other' ? 'Other' : ($l->size_uk ? 'UK '.$l->size_uk : '—') }}</td>
    <td class="p-3">{{ $l->brands->map(fn ($b) => $brands[$b->key] ?? $b->key)->implode(', ') ?: '—' }}</td>
    <td class="p-3 whitespace-nowrap">{{ $l->budget_label ?? '—' }}</td>
    <td class="p-3 whitespace-nowrap">{{ $l->created_at->format('d M Y') }}</td>
    <td class="p-3">{{ $l->source ?? '—' }}</td>
    <td class="p-3">@include('admin.leads._status', ['status' => $l->status])</td>
    <td class="p-3">{{ $l->assignee?->name ?? '—' }}</td>
</tr>
@empty
<tr><td colspan="11" class="p-8 text-center text-mute">No leads match. New sign-ups from the homepage popup appear here.</td></tr>
@endforelse
</tbody></table></div>
</form>
<div class="mt-4">{{ $leads->links() }}</div>
@endsection
