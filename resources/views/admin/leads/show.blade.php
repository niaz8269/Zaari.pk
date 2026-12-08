@extends('admin.layout')
@section('title', $lead->lead_code)
@section('content')
@php
    $st = config('leads.statuses'); $brands = config('leads.brands'); $cats = config('leads.categories'); $budgets = config('leads.budgets');
    $wa = $lead->whatsapp_url.'?text='.rawurlencode('Hi '.explode(' ', $lead->name)[0].', this is ZAARI. ');
@endphp
<a href="{{ route('admin.leads.index') }}" class="text-sm text-mute hover:text-ink">← All leads</a>
<div class="mt-2 flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-4xl">{{ $lead->name }}</h1>
        <p class="mt-1 text-sm text-mute">{{ $lead->lead_code }} · joined {{ $lead->created_at->format('d M Y, H:i') }} · {{ $lead->source ?? 'unknown source' }} @include('admin.leads._status', ['status' => $lead->status])</p></div>
    <div class="flex flex-wrap gap-2">
        @if($lead->contact_consent_at)<a href="{{ $wa }}" target="_blank" rel="noopener" class="btn-gold !px-5 !py-2.5">Open WhatsApp</a>@endif
        <form method="post" action="{{ route('admin.leads.contacted', $lead) }}">@csrf<button class="btn-line !px-4 !py-2.5" title="Records that you reached out. Nothing is sent.">I contacted them</button></form>
    </div>
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-[1.2fr_1fr]">
<div class="space-y-6">
    <form method="post" action="{{ route('admin.leads.update', $lead) }}" class="space-y-4 border border-line bg-white p-5">@csrf @method('PUT')
        <h2 class="text-2xl">Profile and preferences</h2>
        <div class="grid gap-3 sm:grid-cols-2">
            <div><label class="label">Full name</label><input name="name" value="{{ old('name', $lead->name) }}" class="field" required></div>
            <div><label class="label">WhatsApp number</label><input name="phone" value="{{ old('phone', $lead->phone_e164) }}" class="field" required></div>
            <div><label class="label">Gender</label><select name="gender" class="field"><option value="">—</option>@foreach(config('leads.genders') as $k => $l)<option value="{{ $k }}" @selected(old('gender', $lead->gender) === $k)>{{ $l }}</option>@endforeach</select></div>
            <div><label class="label">UK size</label><select name="size_uk" class="field"><option value="">—</option>@foreach(config('leads.uk_sizes') as $s)<option value="{{ $s }}" @selected(old('size_uk', $lead->size_uk) === $s)>UK {{ $s }}</option>@endforeach<option value="other" @selected(old('size_uk', $lead->size_uk) === 'other')>Other / not sure</option></select></div>
            <div class="sm:col-span-2"><label class="label">Budget</label><select name="budget_band" class="field"><option value="">—</option>@foreach($budgets as $k => $b)<option value="{{ $k }}" @selected(old('budget_band', $lead->budget_band) === $k)>{{ $b['label'] }}</option>@endforeach</select></div>
        </div>
        <fieldset><legend class="label">Categories</legend><div class="flex flex-wrap gap-x-4 gap-y-1.5 text-sm">@foreach($cats as $k => $l)<label class="flex items-center gap-1.5"><input type="checkbox" name="categories[]" value="{{ $k }}" @checked(in_array($k, old('categories', $lead->category_keys)))>{{ $l }}</label>@endforeach</div></fieldset>
        <fieldset><legend class="label">Favourite brands</legend><div class="flex flex-wrap gap-x-4 gap-y-1.5 text-sm">@foreach($brands as $k => $l)<label class="flex items-center gap-1.5"><input type="checkbox" name="brands[]" value="{{ $k }}" @checked(in_array($k, old('brands', $lead->brand_keys)))>{{ $l }}</label>@endforeach</div></fieldset>
        <div><label class="label">Internal notes (private)</label><textarea name="internal_notes" rows="3" class="field" maxlength="5000">{{ old('internal_notes', $lead->internal_notes) }}</textarea></div>
        <button class="btn-dark !px-6 !py-2.5">Save changes</button>
    </form>

    <div class="border border-line bg-white p-5">
        <h2 class="text-2xl">Activity</h2>
        <form method="post" action="{{ route('admin.leads.note', $lead) }}" class="mt-3 flex gap-2">@csrf<input name="note" class="field" placeholder="Add a note…" maxlength="2000" required><button class="btn-dark !px-5 !py-2.5">Add</button></form>
        <ol class="mt-4 space-y-3 text-sm">
        @foreach($lead->activities as $a)
            <li class="border-l-2 border-line pl-3"><p><span class="text-[11px] uppercase tracking-wider text-gold-deep">{{ str_replace('_', ' ', $a->type) }}</span> · <span class="text-mute">{{ $a->created_at->format('d M Y H:i') }} · {{ $a->user?->name ?? 'System' }}</span></p>
                <p class="mt-0.5 whitespace-pre-line">{{ $a->type === 'note' ? ($a->meta['text'] ?? $a->summary) : $a->summary }}</p></li>
        @endforeach
        </ol>
    </div>
</div>

<div class="space-y-6">
    <div class="space-y-4 border border-line bg-white p-5">
        <h2 class="text-2xl">Manage</h2>
        <form method="post" action="{{ route('admin.leads.status', $lead) }}" class="flex gap-2">@csrf
            <select name="status" class="field" aria-label="Status">@foreach($st as $k => $s)<option value="{{ $k }}" @selected($lead->status === $k)>{{ $s['label'] }}</option>@endforeach</select><button class="btn-line !px-4 !py-2.5">Set</button></form>
        <form method="post" action="{{ route('admin.leads.assign', $lead) }}" class="flex gap-2">@csrf
            <select name="assigned_to" class="field" aria-label="Assigned to"><option value="">Unassigned</option>@foreach($staff as $id => $n)<option value="{{ $id }}" @selected($lead->assigned_to == $id)>{{ $n }}</option>@endforeach</select><button class="btn-line !px-4 !py-2.5">Assign</button></form>
        <form method="post" action="{{ route('admin.leads.follow-up', $lead) }}" class="space-y-2">@csrf
            <label class="label">Next follow-up</label>
            <div class="flex gap-2"><input type="date" name="next_follow_up_at" value="{{ $lead->next_follow_up_at?->toDateString() }}" min="{{ today()->toDateString() }}" class="field"><button class="btn-line !px-4 !py-2.5">Save</button></div>
            <input name="note" class="field" placeholder="Reason (optional)" maxlength="500">
            <p class="text-xs text-mute">Leave the date empty and save to clear it.</p></form>
        <p class="text-sm text-mute">Last contacted: {{ $lead->last_contacted_at?->format('d M Y H:i') ?? 'never' }}</p>
    </div>

    @php($conv = app(\App\Services\LeadConversionService::class)->stats($lead))
    <div class="border border-line bg-white p-5 text-sm">
        <h2 class="text-2xl">Conversion</h2>
        <dl class="mt-3 grid grid-cols-[130px_1fr] gap-y-1.5">
            <dt class="text-mute">Signed up</dt><dd>{{ $lead->created_at->format('d M Y') }}</dd>
            <dt class="text-mute">Account</dt><dd>{{ $lead->user ? 'Linked: '.$lead->user->email : 'No account linked' }}</dd>
            <dt class="text-mute">First purchase</dt><dd>@if($conv['first'])<a class="underline" href="{{ route('admin.orders.show', $conv['first']) }}">Order {{ $conv['first']->number }}</a> on {{ $conv['first']->created_at->format('d M Y') }} ({{ $lead->conversion_basis === 'account' ? 'matched by account' : 'matched by phone number' }})@else Not yet @endif</dd>
            <dt class="text-mute">Orders counted</dt><dd>{{ $conv['orders'] }}</dd>
            <dt class="text-mute">Total spent</dt><dd>Rs. {{ number_format($conv['spend']) }}</dd>
            <dt class="text-mute">Days to buy</dt><dd>{{ $conv['days'] ?? '—' }}</dd>
        </dl>
        <p class="mt-2 text-xs text-mute">Only orders on the linked account or with this WhatsApp number, placed after sign-up and not cancelled or returned, are counted.</p>
    </div>

    @php($messages = $lead->messages()->with('campaign:id,name')->latest('id')->limit(15)->get())
    @if($messages->count())
    <div class="border border-line bg-white p-5 text-sm">
        <h2 class="text-2xl">Campaign messages</h2>
        <ul class="mt-3 space-y-1.5">@foreach($messages as $m)<li class="border-l-2 border-line pl-3">{{ $m->campaign?->name }} · <strong>{{ ['manual_pending' => 'waiting (by hand)', 'manual_sent' => 'sent by hand'][$m->status] ?? $m->status }}</strong> <span class="text-mute">{{ ($m->sent_at ?? $m->created_at)->format('d M Y H:i') }}{{ $m->skip_reason ? ' · '.$m->skip_reason : '' }}</span></li>@endforeach</ul>
    </div>
    @endif

    <div class="border border-line bg-white p-5 text-sm">
        <h2 class="text-2xl">Consent and source</h2>
        <dl class="mt-3 grid grid-cols-[130px_1fr] gap-y-1.5">
            <dt class="text-mute">Contact about enquiry</dt><dd>{{ $lead->contact_consent_at ? 'Yes, '.$lead->contact_consent_at->format('d M Y') : 'No' }}</dd>
            <dt class="text-mute">WhatsApp marketing</dt><dd>@if($lead->opted_out_at)<span class="text-sale">Opted out {{ $lead->opted_out_at->format('d M Y') }}</span>@elseif($lead->marketing_consent)<span class="text-ok">Agreed {{ $lead->marketing_consent_at?->format('d M Y') }}</span> ({{ $lead->consent_version }})@else No @endif</dd>
            <dt class="text-mute">Source</dt><dd>{{ $lead->source ?? '—' }}</dd>
            <dt class="text-mute">Campaign</dt><dd>{{ $lead->utm_campaign ?? '—' }}</dd>
            <dt class="text-mute">Landing page</dt><dd>{{ $lead->landing_page ?? '—' }}</dd>
            <dt class="text-mute">Account</dt><dd>{{ $lead->user ? $lead->user->name.' ('.$lead->user->email.')' : 'Not linked' }}</dd>
            <dt class="text-mute">Converted</dt><dd>{{ $lead->converted_at?->format('d M Y') ?? '—' }}</dd>
        </dl>
    </div>

    <div class="border border-line bg-white p-5 text-sm">
        <h2 class="text-2xl">Form submissions ({{ $lead->submissions->count() }})</h2>
        <ul class="mt-3 space-y-2">@foreach($lead->submissions as $s)<li class="border-l-2 border-line pl-3"><span class="text-mute">{{ $s->created_at->format('d M Y H:i') }} · {{ $s->page ?? '/' }}</span><br>
            UK {{ $s->payload['size_uk'] ?? '—' }} · {{ collect($s->payload['brands'] ?? [])->map(fn ($b) => $brands[$b] ?? $b)->implode(', ') ?: 'no brands' }} · {{ $budgets[$s->payload['budget_band'] ?? '']['label'] ?? 'no budget' }}</li>@endforeach</ul>
    </div>
</div>
</div>
@endsection
