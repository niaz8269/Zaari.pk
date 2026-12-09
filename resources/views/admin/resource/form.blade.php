@extends('admin.layout')
@section('title', ($row ? 'Edit ' : 'New ').$cfg['singular'])
@section('content')
<a href="{{ route('admin.resource.index', $cfg['key']) }}" class="text-xs underline">← {{ $cfg['title'] }}</a>
<h1 class="mt-2 text-4xl">{{ $row ? 'Edit' : 'New' }} {{ strtolower($cfg['singular']) }}</h1>
@if($row && !empty($cfg['preview']))<p class="mt-2 text-sm"><a href="{{ route('admin.preview', [$cfg['preview'], $row->id]) }}" target="_blank" rel="noopener" class="underline">Preview this {{ strtolower($cfg['singular']) }} ↗</a> <span class="text-mute">(saved version, visible to staff only, whatever its status)</span></p>@endif
<form method="post" enctype="multipart/form-data" class="mt-6 max-w-3xl space-y-5 border border-line bg-white p-6"
      action="{{ $row ? route('admin.resource.update', [$cfg['key'], $row->id]) : route('admin.resource.store', $cfg['key']) }}">
    @csrf @if($row) @method('PUT') @endif
    @foreach($cfg['fields'] as $name => $f)
        @php
            $id = 'f_'.str_replace('.', '_', $name);
            $cur = old(str_replace('.', '_', $name), data_get($row, $name, $f['default'] ?? null));
            if ($row && in_array($f['type'], ['list'])) $cur = implode(', ', (array) data_get($row, $name, []));
            if ($row && $f['type'] === 'grid') $cur = collect(data_get($row, $name, []))->map(fn ($r) => implode(', ', $r))->implode("\n");
            if ($f['type'] === 'json' && is_array($cur)) $cur = json_encode($cur, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($f['type'] === 'datetime' && $cur) $cur = \Illuminate\Support\Carbon::parse($cur)->format('Y-m-d\TH:i');
        @endphp
        <div>
            @if($f['type'] !== 'checkbox')<label class="label" for="{{ $id }}">{{ $f['label'] }}</label>@endif
            @switch($f['type'])
                @case('textarea')<textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $f['rows'] ?? 4 }}" class="field {{ !empty($f['html']) ? 'font-mono text-xs' : '' }}">{{ $cur }}</textarea>@break
                @case('json')<textarea id="{{ $id }}" name="{{ $name }}" rows="8" class="field font-mono text-xs">{{ $cur }}</textarea>@break
                @case('grid')<textarea id="{{ $id }}" name="{{ $name }}" rows="8" class="field font-mono text-xs">{{ $cur }}</textarea>@break
                @case('number')<input id="{{ $id }}" type="number" name="{{ $name }}" value="{{ $cur }}" class="field">@break
                @case('datetime')<input id="{{ $id }}" type="datetime-local" name="{{ $name }}" value="{{ $cur }}" class="field">@break
                @case('select')
                    <select id="{{ $id }}" name="{{ $name }}" class="field">
                        @if(isset($f['empty']))<option value="">{{ $f['empty'] }}</option>@endif
                        @foreach($options[$name] ?? [] as $k => $l)<option value="{{ $k }}" @selected((string) $cur === (string) $k)>{{ $l }}</option>@endforeach
                    </select>@break
                @case('multiselect')
                    <div class="flex flex-wrap gap-4">@foreach($options[$name] ?? [] as $k => $l)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="{{ $name }}[]" value="{{ $k }}" @checked(in_array($k, (array) ($cur ?? [])))> {{ $l }}</label>@endforeach</div>@break
                @case('checkbox')<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="{{ $name }}" value="1" @checked($cur)> {{ $f['label'] }}</label>@break
                @case('image')
                    @if($row && $row->{$name})<img src="{{ \App\Support\Media::url($row->{$name}) }}" alt="" class="mb-2 h-24 w-auto border border-line"><label class="mb-2 flex items-center gap-2 text-xs"><input type="checkbox" name="{{ $name }}_remove" value="1"> Remove current image</label>@endif
                    <input id="{{ $id }}" type="file" name="{{ $name }}" accept="image/*" class="field">@break
                @default<input id="{{ $id }}" type="text" name="{{ $name }}" value="{{ $cur }}" class="field">
            @endswitch
            @error(str_replace('.', '_', $name))<p class="err">{{ $message }}</p>@enderror
        </div>
    @endforeach
    @if(isset($cfg['fields']['meta_title']))
        @include('admin.partials.serp-preview', ['titleSel' => 'f_meta_title', 'descSel' => 'f_meta_description', 'fallbackSel' => isset($cfg['fields']['name']) ? 'f_name' : 'f_title', 'slugSel' => 'f_slug', 'path' => ['categories' => '/category/', 'collections' => '/collections/', 'pages' => '/page/', 'posts' => '/journal/'][$cfg['key']] ?? '/'])
    @endif
    <div class="flex gap-3 pt-2"><button class="btn-dark">Save</button><a href="{{ route('admin.resource.index', $cfg['key']) }}" class="btn-line">Cancel</a></div>
</form>
@endsection
