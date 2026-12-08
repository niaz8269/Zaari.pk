@extends('admin.layout')
@section('title', 'Subscribers')
@section('content')
<div class="flex flex-wrap items-center justify-between gap-3"><h1 class="text-4xl">Newsletter subscribers</h1><a href="{{ route('admin.subscribers.export') }}" class="btn-line !py-2.5">Export active (CSV)</a></div>
<p class="mt-2 text-sm text-mute">{{ $counts['active'] }} active of {{ $counts['total'] }}. Every marketing email must include the unsubscribe link: <code>{{ url('/unsubscribe/{token}') }}</code>. Only export people with consent.</p>
<div class="mt-4 overflow-x-auto border border-line bg-white"><table class="w-full text-left text-sm"><thead class="bg-beige/50 text-xs uppercase tracking-wider text-mute"><tr><th class="px-4 py-3">Email</th><th>Source</th><th>Joined</th><th>Status</th></tr></thead>
<tbody>@forelse($subs as $s)<tr class="border-t border-line"><td class="px-4 py-2">{{ $s->email }}</td><td>{{ $s->source }}</td><td>{{ $s->created_at->format('d M Y') }}</td><td>{{ $s->unsubscribed_at ? 'Unsubscribed' : 'Active' }}</td></tr>@empty<tr><td colspan="4" class="px-4 py-10 text-center text-mute">No subscribers yet.</td></tr>@endforelse</tbody></table></div>
{{ $subs->links() }}
@endsection
