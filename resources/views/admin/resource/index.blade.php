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

<div class="mt-6 overflow-x-auto border border-line bg-white">
    <table class="w-full text-left text-sm">
        <thead class="bg-beige/50 text-xs uppercase tracking-wider text-mute">
            <tr>
                @foreach($cfg['columns'] as $c => $l)<th class="px-3 py-2.5 font-medium">{{ $l }}</th>@endforeach
                <th class="px-3 py-2.5 text-right font-medium">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
            <tr class="border-t border-line">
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
                    <a href="{{ route('admin.resource.edit', [$cfg['key'], $row->id]) }}" class="text-xs uppercase tracking-widest underline underline-offset-4">Edit</a>
                    <form method="post" action="{{ route('admin.resource.destroy', [$cfg['key'], $row->id]) }}" class="ml-3 inline" onsubmit="return confirm('Delete this {{ strtolower($cfg['singular']) }}?')">
                        @csrf @method('DELETE')
                        <button class="text-xs uppercase tracking-widest text-sale underline underline-offset-4">Delete</button>
                    </form>
                </td>
            </tr>
            @empty
            <tr><td colspan="{{ count($cfg['columns']) + 1 }}" class="px-3 py-12 text-center text-mute">Nothing here yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-6">{{ $rows->links() }}</div>
@endsection
