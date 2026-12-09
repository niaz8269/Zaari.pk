@extends('admin.layout')
@section('title', $section->exists ? 'Edit '.$section->title : 'New department')
@section('content')
@php $r = $section->rule ?? []; $type = old('rule_type', $r['type'] ?? 'none'); @endphp
<a href="{{ route('admin.showroom.sections') }}" class="text-xs underline">← Departments</a>
<h1 class="mt-2 text-4xl">{{ $section->exists ? 'Edit department' : 'New department' }}</h1>
<form method="post" action="{{ $section->exists ? route('admin.showroom.sections.update', $section) : route('admin.showroom.sections.store') }}" class="mt-5 grid gap-6 xl:grid-cols-[1.4fr_1fr]">@csrf @if($section->exists) @method('PUT') @endif
<div class="space-y-4 border border-line bg-white p-6">
    <div class="grid gap-4 sm:grid-cols-2">
        <div><label class="label" for="ti">Name on the sign</label><input id="ti" name="title" class="field" maxlength="80" value="{{ old('title', $section->title) }}" required></div>
        <div><label class="label" for="tg">Tagline</label><input id="tg" name="tagline" class="field" maxlength="120" value="{{ old('tagline', $section->tagline) }}"></div>
        <div><label class="label" for="ac">Accent colour</label><input id="ac" type="color" name="accent" class="field !h-11 !p-1" value="{{ old('accent', $section->accent) }}"></div>
        <div><label class="label" for="lk">Ordinary page for this department</label><input id="lk" name="link" class="field" maxlength="255" placeholder="/shop?q=nike" value="{{ old('link', $section->link) }}"><p class="mt-1 text-xs text-mute">A page on this site, starting with “/”. Shown as “Browse …” in the store.</p></div>
    </div>
    <fieldset class="border-t border-line pt-4"><legend class="label">How it is filled</legend>
        <select name="kind" class="field" aria-label="Filled by">@foreach(['rules' => 'By rule only', 'mixed' => 'Hand-picked products first, then the rule', 'manual' => 'Hand-picked products only'] as $k => $l)<option value="{{ $k }}" @selected(old('kind', $section->kind) === $k)>{{ $l }}</option>@endforeach</select>
        <div class="mt-3 grid gap-3 sm:grid-cols-2">
            <div><label class="label" for="rt">Rule</label><select id="rt" name="rule_type" class="field">@foreach(['none' => 'None', 'newest' => 'Newest products', 'premium' => 'Featured or Grade A', 'brand' => 'A brand', 'keywords' => 'Words in the category, name or type', 'sale' => 'On sale right now'] as $k => $l)<option value="{{ $k }}" @selected($type === $k)>{{ $l }}</option>@endforeach</select></div>
            <div><label class="label" for="rd">Newest: within the last (days)</label><input id="rd" type="number" name="rule_days" min="1" max="365" class="field" value="{{ old('rule_days', $r['days'] ?? 45) }}"></div>
            <div><label class="label" for="rb">Brand: exactly</label><input id="rb" name="rule_brand" class="field" maxlength="60" value="{{ old('rule_brand', $r['brand'] ?? '') }}" placeholder="Nike"></div>
            <div><label class="label" for="rw">Words (comma separated)</label><input id="rw" name="rule_words" class="field" maxlength="200" value="{{ old('rule_words', implode(', ', $r['words'] ?? [])) }}" placeholder="running, runner"></div>
        </div>
        <p class="mt-2 text-xs text-mute">Only products that are published and in stock are ever shown. Rules use real product data: they never invent brands or details.</p></fieldset>
    <fieldset class="border-t border-line pt-4"><legend class="label">Layout</legend>
        <div class="mt-2 grid gap-3 sm:grid-cols-3">@foreach(\App\Models\ShowroomSection::LAYOUTS as $k => [$name, $desc])
            <label class="flex cursor-pointer items-start gap-2 border border-line p-3 text-sm has-[:checked]:border-ink"><input type="radio" name="layout" value="{{ $k }}" class="mt-1" @checked(old('layout', $section->layout ?: 'standard') === $k)><span><strong>{{ $name }}</strong><br><span class="text-xs text-mute">{{ $desc }}</span></span></label>@endforeach</div>
        <p class="mt-2 text-xs text-mute">Ready-made arrangements only: you never type positions. "Display places" below caps how many products are used.</p></fieldset>
    <div class="grid gap-4 border-t border-line pt-4 sm:grid-cols-3">
        <div><label class="label" for="sl">Display places (1 to 13)</label><input id="sl" type="number" name="slot_limit" min="1" max="13" class="field" value="{{ old('slot_limit', $section->slot_limit) }}" required></div>
        <div><label class="label" for="po">Order in the store</label><input id="po" type="number" name="position" min="0" max="999" class="field" value="{{ old('position', $section->position) }}" required></div>
        <label class="flex items-center gap-2 pt-6 text-sm"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $section->is_active))> Department is on <span class="text-xs text-mute">(untick to keep it as a draft, then use "Preview" on the departments list to see it first)</span></label>
    </div>
    <button class="btn-dark !px-6 !py-2.5">Save department</button>
    @if($section->exists)<button form="del" class="ml-3 text-sm text-sale underline">Delete department</button>@endif
</div>
@if($section->exists)
<div class="border border-line bg-white p-6"><h2 class="text-2xl">Hand-picked products</h2>
    <p class="mt-1 text-xs text-mute">Pinned products come first, in this order, while they are in stock (the first one stands on the feature plinth).</p>
    <ul class="mt-3 divide-y divide-line text-sm">@forelse($section->products as $p)
        <li class="flex items-center gap-2 py-2"><input type="number" name="pins[{{ $p->id }}]" value="{{ $p->pivot->position }}" min="0" max="99" class="field !w-16 !py-1.5" aria-label="Position of {{ $p->name }}"><span class="flex-1">{{ $p->name }} <span class="text-mute">({{ $p->sku }})</span></span>
            <button form="unpin-{{ $p->id }}" class="text-xs text-sale underline">Remove</button></li>
        @empty<li class="py-2 text-mute">Nothing pinned yet.</li>@endforelse</ul>
    <div class="mt-4 border-t border-line pt-4"><label class="label" for="pp">Pin a product</label><div class="flex gap-2"><select id="pp" name="product_id" form="pin" class="field"><option value="">Choose a product…</option>@foreach($products as $p)<option value="{{ $p->id }}">{{ $p->name }} ({{ $p->sku }})</option>@endforeach</select><button form="pin" class="btn-line !px-4">Pin</button></div></div>
</div>
@endif
</form>
@if($section->exists)
<form id="pin" method="post" action="{{ route('admin.showroom.sections.pin', $section) }}">@csrf</form>
<form id="del" method="post" action="{{ route('admin.showroom.sections.destroy', $section) }}" onsubmit="return confirm('Delete this department? Products are not affected.')">@csrf @method('DELETE')</form>
@foreach($section->products as $p)<form id="unpin-{{ $p->id }}" method="post" action="{{ route('admin.showroom.sections.unpin', [$section, $p->id]) }}">@csrf @method('DELETE')</form>@endforeach
@endif
@endsection
