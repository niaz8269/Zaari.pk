@extends('admin.layout')
@section('title', 'Settings')
@section('content')
<h1 class="text-4xl">Settings</h1>
<p class="mt-2 text-sm text-mute">Values marked as placeholders in the defaults (WhatsApp number, phone, address, bank details) must be replaced before launch.</p>
<form method="post" action="{{ route('admin.settings.update') }}" class="mt-6 max-w-3xl space-y-8" enctype="multipart/form-data">@csrf @method('PUT')
@if($errors->any())<div class="border border-sale/30 bg-red-50 p-4 text-sm text-sale" role="alert"><p class="font-medium">Some settings were not saved:</p><ul class="mt-1 list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
@foreach($schema as $group => $fields)
<section class="space-y-4 border border-line bg-white p-6"><h2 class="text-2xl">{{ $group }}</h2>
    @foreach($fields as $key => $def)
        @if($def[1] === 'checkbox')<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="{{ $key }}" value="1" @checked(setting($key))> {{ $def[0] }}</label>
        @else<div><label class="label" for="{{ $key }}">{{ $def[0] }}</label>
            @if($def[1] === 'textarea')<textarea id="{{ $key }}" name="{{ $key }}" rows="3" class="field">{{ setting($key) }}</textarea>
            @elseif($def[1] === 'select')<select id="{{ $key }}" name="{{ $key }}" class="field">@foreach($def[2] as $k => $l)<option value="{{ $k }}" @selected(setting($key) === $k)>{{ $l }}</option>@endforeach</select>
            @elseif($def[1] === 'image')@if(setting($key))<img src="{{ \App\Support\Media::url(setting($key)) }}" alt="" class="mb-2 h-24 w-auto border border-line object-cover">@endif<input id="{{ $key }}" type="file" name="{{ $key }}" accept="image/jpeg,image/png,image/webp" class="field">
            @else<input id="{{ $key }}" type="{{ $def[1] === 'number' ? 'number' : 'text' }}" name="{{ $key }}" value="{{ old($key, setting($key)) }}" class="field">@endif</div>@endif
    @endforeach
</section>
@endforeach
<button class="btn-dark">Save settings</button>
</form>
@endsection
