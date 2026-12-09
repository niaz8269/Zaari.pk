@extends('admin.layout')
@section('title', $cfg['title'])

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <p class="eyebrow">Manage</p>
        <h1 class="mt-1 text-3xl">{{ $cfg['title'] }}</h1>
        @if(!empty($cfg['help']))<p class="mt-1 max-w-2xl text-xs leading-5 text-mute">{{ $cfg['help'] }}</p>@endif
    </div>
    <a href="{{ route('admin.resource.create', $cfg['key']) }}" class="btn-dark !py-2.5">Add {{ strtolower($cfg['singular']) }}</a>
</div>

@if(!empty($cfg['sortable']))<p id="sort-status" class="mt-4 text-xs text-mute" aria-live="polite">Drag the ⋮⋮ handle (or use ▲ ▼) to change the order. It saves as soon as you drop.</p>@endif
<div class="mt-6 overflow-x-auto border border-line bg-white">
    <table class="w-full text-left text-sm">
        <thead class="bg-beige/50 text-xs uppercase tracking-wider text-mute">
            <tr>
                @if(!empty($cfg['sortable']))<th class="w-20 px-3 py-2.5 font-medium"><span class="sr-only">Move</span></th>@endif
                @foreach($cfg['columns'] as $c => $l)<th class="px-3 py-2.5 font-medium">{{ $l }}</th>@endforeach
                <th class="px-3 py-2.5 text-right font-medium">Actions</th>
            </tr>
        </thead>
        <tbody @if(!empty($cfg['sortable'])) data-sortable @endif>
            @forelse($rows as $row)
            <tr class="border-t border-line" data-id="{{ $row->id }}" @if(!empty($cfg['sort_group'])) data-group="{{ data_get($row, $cfg['sort_group']) }}" @endif>
                @if(!empty($cfg['sortable']))<td class="px-3 py-2.5 whitespace-nowrap"><span data-handle class="cursor-grab select-none px-1 text-mute" title="Drag to reorder" aria-hidden="true">⋮⋮</span><button type="button" data-move="up" class="px-1 text-xs" aria-label="Move up">▲</button><button type="button" data-move="down" class="px-1 text-xs" aria-label="Move down">▼</button></td>@endif
                @foreach($cfg['columns'] as $c => $l)
                    @php $val = data_get($row, $c); @endphp
                    <td class="px-3 py-2.5">
                        @if(is_bool($val))
                            <span class="{{ $val ? 'text-ok' : 'text-mute' }}">{{ $val ? 'Yes' : 'No' }}</span>
                        @elseif($val instanceof \Carbon\Carbon)
                            {{ $val->format('d M Y H:i') }}
                        @elseif($c === 'hex' && $val)
                            <span class="inline-block h-4 w-4 rounded-full border border-line align-middle" style="background: {{ $val }}"></span> <span class="font-mono text-xs">{{ $val }}</span>
                        @elseif(is_array($val))
                            <span class="font-mono text-xs">{{ \Illuminate\Support\Str::limit(json_encode($val), 60) }}</span>
                        @else
                            {{ \Illuminate\Support\Str::limit((string) $val, 70) }}
                        @endif
                    </td>
                @endforeach
                <td class="px-3 py-2.5 text-right whitespace-nowrap">
                    @if(!empty($cfg['preview']))<a href="{{ route('admin.preview', [$cfg['preview'], $row->id]) }}" target="_blank" rel="noopener" class="mr-3 text-xs uppercase tracking-widest underline underline-offset-4">Preview</a>@endif
                    <a href="{{ route('admin.resource.edit', [$cfg['key'], $row->id]) }}" class="text-xs uppercase tracking-widest underline underline-offset-4">Edit</a>
                    @if(!empty($cfg['duplicate']))<form method="post" action="{{ route('admin.resource.duplicate', [$cfg['key'], $row->id]) }}" class="ml-3 inline">@csrf<button class="text-xs uppercase tracking-widest underline underline-offset-4">Duplicate</button></form>@endif
                    <form method="post" action="{{ route('admin.resource.destroy', [$cfg['key'], $row->id]) }}" class="ml-3 inline" onsubmit="return confirm('Delete this {{ strtolower($cfg['singular']) }}?')">
                        @csrf @method('DELETE')
                        <button class="text-xs uppercase tracking-widest text-sale underline underline-offset-4">Delete</button>
                    </form>
                </td>
            </tr>
            @empty
            <tr><td colspan="{{ count($cfg['columns']) + 2 }}" class="px-3 py-12 text-center text-mute">Nothing here yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-6">{{ $rows->links() }}</div>
@if(!empty($cfg['sortable']))@include('admin.partials.sortable', ['url' => route('admin.resource.reorder', $cfg['key'])])@endif
@endsection
