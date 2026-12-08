@extends('admin.layout')
@section('title', 'Lead segments')
@section('content')
@php
    $brands = config('leads.brands'); $cats = config('leads.categories'); $budgets = config('leads.budgets'); $tiers = config('leads.budget_tiers'); $genders = config('leads.genders'); $statuses = config('leads.statuses');
    $sel = fn ($k) => (array) ($filters[$k] ?? []);
    $label = function ($k, $v) use ($brands, $cats, $budgets, $tiers, $genders, $statuses) {
        return match ($k) { 'size' => $v === 'other' ? 'Other size' : "UK $v", 'brand' => $brands[$v] ?? $v, 'category' => $cats[$v] ?? $v, 'budget' => $budgets[$v]['label'] ?? $v, 'tier' => $tiers[$v] ?? $v,
            'gender' => $genders[$v] ?? $v, 'status' => $statuses[$v]['label'] ?? $v, 'consent' => ['yes' => 'Agreed to marketing', 'no' => 'Not agreed / opted out'][$v] ?? $v, default => $v };
    };
    $names = ['size' => 'Size', 'brand' => 'Brand', 'category' => 'Category', 'budget' => 'Budget', 'tier' => 'Budget group', 'gender' => 'Gender', 'status' => 'Status', 'consent' => 'Consent'];
@endphp
<div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-4xl">Lead segments</h1><p class="mt-1 text-sm text-mute">Groups of leads by what they said they want. Interest is not a sale; counts update as leads change.</p></div>
    <a href="{{ route('admin.leads.index') }}" class="btn-line !px-4 !py-2.5">All leads</a>
</div>

{{-- Combine filters --}}
<form method="get" class="mt-5 space-y-4 border border-line bg-white p-5">
    <h2 class="text-2xl">Build a segment</h2>
    <p class="text-sm text-mute">Within one group any choice matches; different groups must all match. Example: Nike or Adidas, UK 8, Rs. 5,000–8,000.</p>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        <fieldset><legend class="label">UK size</legend><div class="flex flex-wrap gap-x-3 gap-y-1 text-sm">@foreach(array_merge(config('leads.uk_sizes'), ['other']) as $s)<label class="flex items-center gap-1"><input type="checkbox" name="size[]" value="{{ $s }}" @checked(in_array($s, $sel('size')))>{{ $s === 'other' ? 'Other' : $s }}</label>@endforeach</div></fieldset>
        <fieldset><legend class="label">Brand</legend><div class="space-y-1 text-sm">@foreach($brands as $k => $l)<label class="flex items-center gap-1.5"><input type="checkbox" name="brand[]" value="{{ $k }}" @checked(in_array($k, $sel('brand')))>{{ $l }}</label>@endforeach</div></fieldset>
        <fieldset><legend class="label">Category</legend><div class="space-y-1 text-sm">@foreach($cats as $k => $l)<label class="flex items-center gap-1.5"><input type="checkbox" name="category[]" value="{{ $k }}" @checked(in_array($k, $sel('category')))>{{ $l }}</label>@endforeach</div></fieldset>
        <fieldset><legend class="label">Budget</legend><div class="space-y-1 text-sm">@foreach($budgets as $k => $b)<label class="flex items-center gap-1.5"><input type="checkbox" name="budget[]" value="{{ $k }}" @checked(in_array($k, $sel('budget')))>{{ $b['label'] }}</label>@endforeach</div>
            <legend class="label mt-3">Gender</legend><div class="flex gap-3 text-sm">@foreach($genders as $k => $l)<label class="flex items-center gap-1"><input type="checkbox" name="gender[]" value="{{ $k }}" @checked(in_array($k, $sel('gender')))>{{ $l }}</label>@endforeach</div>
            <legend class="label mt-3">Marketing consent</legend><select name="consent" class="field !py-1.5 text-sm"><option value="">Any</option><option value="yes" @selected(($filters['consent'] ?? '') === 'yes')>Agreed to marketing</option><option value="no" @selected(($filters['consent'] ?? '') === 'no')>Not agreed / opted out</option></select></fieldset>
    </div>
    <div class="flex gap-2"><button class="btn-dark !px-5 !py-2.5">Show matching leads</button><a href="{{ route('admin.lead-segments.index') }}" class="btn-line !px-5 !py-2.5">Clear</a></div>
</form>

@if($builder)
<div class="mt-5 border border-line bg-white p-5">
    <h2 class="text-2xl">{{ number_format($builder['total']) }} matching lead(s)</h2>
    <p class="mt-1 text-sm text-mute">{{ number_format($builder['marketing']) }} of them agreed to WhatsApp marketing and could be messaged in a campaign. The rest can only be contacted about their own enquiry.</p>
    <p class="mt-2 text-sm">@foreach($builder['filters'] as $k => $v)<span class="mr-2 inline-block bg-beige px-2 py-0.5 text-xs">{{ $names[$k] ?? $k }}: {{ collect((array) $v)->map(fn ($x) => $label($k, $x))->implode(' / ') }}</span>@endforeach</p>
    @if($builder['sample']->count())
    <ul class="mt-3 divide-y divide-line text-sm">@foreach($builder['sample'] as $l)<li class="flex flex-wrap justify-between gap-2 py-1.5"><a class="underline" href="{{ route('admin.leads.show', $l) }}">{{ $l->lead_code }} · {{ $l->name }}</a><span class="text-mute">{{ $l->size_uk ? 'UK '.$l->size_uk : '' }} · {{ $l->brands->map(fn ($b) => $brands[$b->key] ?? $b->key)->implode(', ') }} · {{ $l->budget_label }}</span></li>@endforeach</ul>
    @endif
    <div class="mt-4 flex flex-wrap items-end gap-3">
        <a href="{{ route('admin.leads.index', $builder['filters']) }}" class="btn-line !px-4 !py-2.5">Open full list</a>
        <form method="post" action="{{ route('admin.lead-segments.store') }}" class="flex flex-wrap items-end gap-2">@csrf
            @foreach($builder['filters'] as $k => $v)@foreach((array) $v as $x)<input type="hidden" name="filters[{{ $k }}]{{ is_array($v) ? '[]' : '' }}" value="{{ $x }}">@endforeach @endforeach
            <div><label class="label">Save as segment</label><input name="name" class="field !py-2" placeholder="e.g. Nike UK 8 mid-range" maxlength="120" required></div>
            <button class="btn-dark !px-4 !py-2.5">Save</button>
        </form>
    </div>
</div>
@endif

@if($saved->count())
<div class="mt-5 border border-line bg-white p-5"><h2 class="text-2xl">Saved segments</h2>
    <ul class="mt-3 divide-y divide-line text-sm">@foreach($saved as $s)<li class="flex flex-wrap items-center justify-between gap-2 py-2">
        <a class="font-medium underline" href="{{ route('admin.lead-segments.index', $s->filters) }}">{{ $s->name }}</a>
        <span class="text-mute">{{ number_format($s->count) }} lead(s) now</span>
        <form method="post" action="{{ route('admin.lead-segments.destroy', $s) }}" onsubmit="return confirm('Delete this saved segment? The leads in it are not affected.')">@csrf @method('DELETE')<button class="text-xs text-sale underline">Delete</button></form></li>@endforeach</ul></div>
@endif

<div class="mt-5 grid gap-5 md:grid-cols-2 xl:grid-cols-3">
@foreach($breakdown as $title => $rows)
    <div class="border border-line bg-white p-5"><h2 class="text-2xl">{{ $title }}</h2>
        <ul class="mt-3 divide-y divide-line text-sm">@foreach($rows as $r)<li class="flex items-center justify-between py-1.5"><a class="hover:underline" href="{{ route('admin.lead-segments.index', $r['filter']) }}">{{ $r['label'] }}</a><span class="tabular-nums {{ $r['n'] ? 'font-medium' : 'text-mute' }}">{{ number_format($r['n']) }}</span></li>@endforeach</ul></div>
@endforeach
</div>
@endsection
