@extends('admin.layout')
@section('title', 'Campaigns')
@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-4xl">New-arrival campaigns</h1><p class="mt-1 text-sm text-mute">WhatsApp messages to customers who agreed to hear about matching pairs.</p></div>
    <a href="{{ route('admin.campaigns.create') }}" class="btn-dark !px-5 !py-2.5">New campaign</a>
</div>
@include('admin.campaigns._provider', ['sender' => $sender])
<div class="mt-5 overflow-x-auto border border-line bg-white">
<table class="w-full min-w-[760px] text-sm"><thead class="bg-beige text-left text-xs uppercase tracking-wider"><tr><th class="p-3">Campaign</th><th class="p-3">Product</th><th class="p-3">Mode</th><th class="p-3">Status</th><th class="p-3 text-right">Matched</th><th class="p-3 text-right">Messages</th><th class="p-3">Started</th></tr></thead><tbody>
@forelse($campaigns as $c)
<tr class="border-t border-line"><td class="p-3"><a class="font-medium underline" href="{{ route('admin.campaigns.show', $c) }}">{{ $c->name }}</a></td><td class="p-3">{{ $c->product?->name ?? '—' }}</td><td class="p-3">{{ $c->mode === 'api' ? 'Automatic' : 'By hand' }}</td><td class="p-3">{{ ucfirst($c->status) }}</td><td class="p-3 text-right">{{ $c->audience_total }}</td><td class="p-3 text-right">{{ $c->audience_reached }}</td><td class="p-3">{{ $c->launched_at?->format('d M Y H:i') ?? '—' }}</td></tr>
@empty
<tr><td colspan="7" class="p-8 text-center text-mute">No campaigns yet.</td></tr>
@endforelse
</tbody></table></div>
<div class="mt-4">{{ $campaigns->links() }}</div>
@endsection
