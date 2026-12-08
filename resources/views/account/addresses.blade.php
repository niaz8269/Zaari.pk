@extends('account.layout')
@section('title', 'Addresses')
@section('heading', 'Addresses')
@section('account')
<div class="grid gap-4 md:grid-cols-2">
    @foreach($addresses as $a)
    <div class="border border-line bg-white p-5 text-sm"><p class="font-medium">{{ $a->label ?: 'Address' }} @if($a->is_default)<span class="ml-2 bg-beige px-2 py-0.5 text-[10px] uppercase">Default</span>@endif</p><p class="mt-2 leading-6">{{ $a->name }}<br>{{ $a->address }}, {{ $a->city }}, {{ $a->province }}<br>{{ $a->phone }}</p>
        <form method="post" action="{{ route('account.addresses.destroy', $a) }}" class="mt-3">@csrf @method('DELETE')<button class="text-xs text-mute underline">Remove</button></form></div>
    @endforeach
</div>
<h2 class="mt-10 text-2xl">Add an address</h2>
<form method="post" action="{{ route('account.addresses.store') }}" class="mt-4 grid max-w-2xl gap-4 sm:grid-cols-2" x-data="{ provinces: @js(config('zaari.provinces')), p: '{{ old('province') }}' }">
    @csrf
    <div><label class="label">Label</label><input name="label" class="field" placeholder="Home, Office" value="{{ old('label') }}"></div>
    <div><label class="label">Full name</label><input name="name" class="field" required value="{{ old('name') }}"></div>
    <div><label class="label">Mobile</label><input name="phone" class="field" required value="{{ old('phone') }}">@error('phone')<p class="err">{{ $message }}</p>@enderror</div>
    <div><label class="label">Province</label><select name="province" class="field" x-model="p" required><option value="">Select</option><template x-for="(c, k) in provinces" :key="k"><option :value="k" x-text="k"></option></template></select></div>
    <div><label class="label">City</label><select name="city" class="field" required><option value="">Select</option><template x-for="c in (provinces[p] || [])" :key="c"><option :value="c" x-text="c"></option></template></select></div>
    <div><label class="label">Postal code</label><input name="postal_code" class="field" value="{{ old('postal_code') }}"></div>
    <div class="sm:col-span-2"><label class="label">Street address</label><textarea name="address" class="field" rows="2" required>{{ old('address') }}</textarea></div>
    <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="is_default" value="1"> Make default</label>
    <div class="sm:col-span-2"><button class="btn-dark">Save address</button></div>
</form>
@endsection
