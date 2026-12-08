@extends('account.layout')
@section('title', 'My orders')
@section('heading', 'Orders')
@section('account')
@forelse($orders as $o)
<a href="{{ route('account.order', $o->number) }}" class="mb-3 flex items-center justify-between border border-line bg-white p-4 text-sm hover:border-ink"><span><strong>{{ $o->number }}</strong><br><span class="text-mute">{{ $o->placed_at?->format('d M Y') }} · {{ $o->items->sum('quantity') }} items</span></span><span class="text-right capitalize">{{ $o->status }}<br><span class="text-mute">{{ pkr($o->total) }}</span></span></a>
@empty
<p class="text-sm text-mute">You have not placed any orders yet.</p>
@endforelse
{{ $orders->links() }}
@endsection
