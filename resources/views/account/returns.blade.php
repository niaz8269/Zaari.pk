@extends('account.layout')
@section('title', 'Returns & exchanges')
@section('heading', 'Returns & exchanges')
@section('account')
@forelse($requests as $r)
<div class="mb-3 border border-line bg-white p-5 text-sm">
    <p class="flex justify-between"><strong>{{ $r->number }}</strong><span class="capitalize">{{ $r->type }} · <strong>{{ $r->status }}</strong></span></p>
    <p class="mt-1 text-mute">Order {{ $r->order->number }} · {{ $r->reason }}</p>
    <ul class="mt-2">@foreach($r->items as $i)<li>{{ $i->orderItem->name }} ({{ $i->orderItem->size }}) × {{ $i->quantity }}</li>@endforeach</ul>
    @if($r->admin_note)<p class="mt-2">Note from ZAARI: {{ $r->admin_note }}</p>@endif
</div>
@empty
<p class="text-sm text-mute">No requests yet. Open a delivered order to start a return or exchange.</p>
@endforelse
{{ $requests->links() }}
@endsection
