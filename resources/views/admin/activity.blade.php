@extends('admin.layout')
@section('title', 'Activity log')
@section('content')
<h1 class="text-4xl">Activity log</h1>
<div class="mt-4 overflow-x-auto border border-line bg-white"><table class="w-full text-left text-sm"><thead class="bg-beige/50 text-xs uppercase tracking-wider text-mute"><tr><th class="px-4 py-3">When</th><th>User</th><th>Action</th><th>Details</th><th>IP</th></tr></thead>
<tbody>@foreach($logs as $l)<tr class="border-t border-line"><td class="px-4 py-2 whitespace-nowrap">{{ $l->created_at->format('d M H:i') }}</td><td>{{ $l->user?->name }}</td><td>{{ str_replace('_', ' ', $l->action) }}</td><td>{{ $l->description }}</td><td class="text-xs text-mute">{{ $l->ip }}</td></tr>@endforeach</tbody></table></div>
{{ $logs->links() }}
@endsection
