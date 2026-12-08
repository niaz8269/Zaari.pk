@extends('admin.layout')
@section('title', 'Settings')
@section('content')
<h1 class="text-4xl">Settings</h1>
<p class="mt-2 text-sm text-mute">Values marked as placeholders in the defaults (WhatsApp number, phone, address, bank details) must be replaced before launch.</p>
<form method="post" action="{{ route('admin.settings.update') }}" class="mt-6 max-w-3xl space-y-8">@csrf @method('PUT')
@foreach($schema as $group => $fields)
<section class="space-y-4 border border-line bg-white p-6"><h2 class="text-2xl">{{ $group }}</h2>
    @foreach($fields as $key => $def)
        @if($def[1] === 'checkbox')<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="{{ $key }}" value="1" @checked(setting($key))> {{ $def[0] }}</label>
        @else<div><label class="label" for="{{ $key }}">{{ $def[0] }}</label>
            @if($def[1] === 'textarea')<textarea id="{{ $key }}" name="{{ $key }}" rows="3" class="field">{{ setting($key) }}</textarea>
            @elseif($def[1] === 'select')<select id="{{ $key }}" name="{{ $key }}" class="field">@foreach($def[2] as $k => $l)<option value="{{ $k }}" @selected(setting($key) === $k)>{{ $l }}</option>@endforeach</select>
            @else<input id="{{ $key }}" type="{{ $def[1] === 'number' ? 'number' : 'text' }}" name="{{ $key }}" value="{{ setting($key) }}" class="field">@endif</div>@endif
    @endforeach
</section>
@endforeach
<button class="btn-dark">Save settings</button>
</form>
@endsection
