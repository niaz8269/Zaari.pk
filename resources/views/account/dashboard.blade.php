@extends('account.layout')
@section('title', 'My account')
@section('account')
<p class="text-lg">Welcome back, {{ explode(' ', $user->name)[0] }}.</p>
<h2 class="mt-8 text-2xl">Recent orders</h2>
@forelse($orders as $o)
<a href="{{ route('account.order', $o->number) }}" class="mt-3 flex items-center justify-between border border-line bg-white p-4 text-sm hover:border-ink"><span><strong>{{ $o->number }}</strong><br><span class="text-mute">{{ $o->placed_at?->format('d M Y') }}</span></span><span class="text-right capitalize">{{ $o->status }}<br><span class="text-mute">{{ pkr($o->total) }}</span></span></a>
@empty
<p class="mt-3 text-sm text-mute">No orders yet. <a href="{{ route('shop') }}" class="underline">Start shopping</a>.</p>
@endforelse
@endsection
