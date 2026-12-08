@extends('account.layout')
@section('title', 'Addresses')
@section('heading', 'Addresses')
@section('account')
@php($provinces = config('zaari.provinces'))
@if($addresses->isEmpty())<p class="mb-6 text-sm text-mute">No saved addresses yet. Add one below and it will be ready at checkout.</p>@endif
<div class="grid gap-4 md:grid-cols-2">
    @foreach($addresses as $a)
    <div class="border border-line bg-white p-5 text-sm" x-data="{ edit: {{ old('_edit') == $a->id ? 'true' : 'false' }}, p: @js(old('_edit') == $a->id ? old('province') : $a->province) }">
        <div x-show="!edit">
            <p class="font-medium">{{ $a->label ?: 'Address' }} @if($a->is_default)<span class="ml-2 bg-beige px-2 py-0.5 text-[10px] uppercase">Default</span>@endif</p>
            <p class="mt-2 leading-6">{{ $a->name }}<br>{{ $a->address }}, {{ $a->city }}, {{ $a->province }}@if($a->postal_code) {{ $a->postal_code }}@endif<br>{{ $a->phone }}</p>
            <div class="mt-3 flex gap-5">
                <button type="button" class="-my-2 py-2 text-xs underline" @click="edit = true">Edit</button>
                <form method="post" action="{{ route('account.addresses.destroy', $a) }}" onsubmit="return confirm('Remove this address?')">@csrf @method('DELETE')<button class="-my-2 py-2 text-xs text-mute underline">Remove</button></form>
            </div>
        </div>
        <form x-show="edit" x-cloak method="post" action="{{ route('account.addresses.update', $a) }}" class="grid gap-3">
            @csrf @method('PUT')<input type="hidden" name="_edit" value="{{ $a->id }}">
            <div><label class="label">Label</label><input name="label" class="field !py-2" value="{{ old('_edit') == $a->id ? old('label') : $a->label }}"></div>
            <div><label class="label">Full name</label><input name="name" class="field !py-2" required value="{{ old('_edit') == $a->id ? old('name') : $a->name }}"></div>
            <div><label class="label">Mobile</label><input name="phone" class="field !py-2" required inputmode="tel" value="{{ old('_edit') == $a->id ? old('phone') : $a->phone }}">@if(old('_edit') == $a->id)@error('phone')<p class="err">{{ $message }}</p>@enderror @endif</div>
            <div><label class="label">Province</label><select name="province" class="field !py-2" x-model="p" required>@foreach($provinces as $k => $c)<option value="{{ $k }}">{{ $k }}</option>@endforeach</select></div>
            <div><label class="label">City</label><select name="city" class="field !py-2" required>@foreach($provinces as $k => $cities)@foreach($cities as $c)<option value="{{ $c }}" x-show="p === @js($k)" @selected(old('_edit') == $a->id ? old('city') === $c : $a->city === $c && $a->province === $k)>{{ $c }}</option>@endforeach @endforeach</select></div>
            <div><label class="label">Postal code</label><input name="postal_code" class="field !py-2" value="{{ old('_edit') == $a->id ? old('postal_code') : $a->postal_code }}"></div>
            <div><label class="label">Street address</label><textarea name="address" class="field !py-2" rows="2" required>{{ old('_edit') == $a->id ? old('address') : $a->address }}</textarea></div>
            <label class="flex items-center gap-2"><input type="checkbox" name="is_default" value="1" @checked($a->is_default)> Default address</label>
            <div class="flex gap-3"><button class="btn-dark !px-5 !py-2.5">Save</button><button type="button" class="btn-line !px-5 !py-2.5" @click="edit = false">Cancel</button></div>
        </form>
    </div>
    @endforeach
</div>
<h2 class="mt-10 text-2xl">Add an address</h2>
<form method="post" action="{{ route('account.addresses.store') }}" class="mt-4 grid max-w-2xl gap-4 sm:grid-cols-2" x-data="{ provinces: @js($provinces), p: '{{ old('_edit') ? '' : old('province') }}' }">
    @csrf
    <div><label class="label">Label</label><input name="label" class="field" placeholder="Home, Office" value="{{ old('_edit') ? '' : old('label') }}"></div>
    <div><label class="label">Full name</label><input name="name" class="field" required value="{{ old('_edit') ? '' : old('name') }}"></div>
    <div><label class="label">Mobile</label><input name="phone" class="field" required inputmode="tel" value="{{ old('_edit') ? '' : old('phone') }}">@unless(old('_edit'))@error('phone')<p class="err">{{ $message }}</p>@enderror @endunless</div>
    <div><label class="label">Province</label><select name="province" class="field" x-model="p" required><option value="">Select</option><template x-for="(c, k) in provinces" :key="k"><option :value="k" x-text="k"></option></template></select></div>
    <div><label class="label">City</label><select name="city" class="field" required><option value="">Select</option><template x-for="c in (provinces[p] || [])" :key="c"><option :value="c" x-text="c"></option></template></select></div>
    <div><label class="label">Postal code</label><input name="postal_code" class="field" value="{{ old('_edit') ? '' : old('postal_code') }}"></div>
    <div class="sm:col-span-2"><label class="label">Street address</label><textarea name="address" class="field" rows="2" required>{{ old('_edit') ? '' : old('address') }}</textarea></div>
    <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="is_default" value="1"> Make default</label>
    <div class="sm:col-span-2"><button class="btn-dark">Save address</button></div>
</form>
@endsection
