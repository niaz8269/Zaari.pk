@extends('admin.layout')
@section('title', 'Abandoned carts')
@section('content')
<h1 class="text-4xl">Abandoned carts</h1>
<p class="mt-2 max-w-3xl text-sm text-mute">Carts with items and no activity for over an hour. Guest carts have no contact details; for signed-in customers you can reach out by WhatsApp or email only if they opted in to marketing.</p>
<div class="mt-4 overflow-x-auto border border-line bg-white"><table class="w-full text-left text-sm"><thead class="bg-beige/50 text-xs uppercase tracking-wider text-mute"><tr><th class="px-4 py-3">Customer</th><th>Items</th><th>Last activity</th><th>Contact</th></tr></thead>
<tbody>@forelse($carts as $c)<tr class="border-t border-line"><td class="px-4 py-3">{{ $c->user?->name ?? 'Guest' }}</td><td>{{ $c->items->sum('quantity') }}</td><td>{{ $c->last_activity_at?->diffForHumans() }}</td>
<td>@if($c->user && $c->user->marketing_consent && $c->user->phone)<a class="underline" target="_blank" href="{{ wa_link_to($c->user->phone, 'Hi '.$c->user->name.', you left something in your ZAARI bag. Need help with sizing?') }}">WhatsApp</a>@elseif($c->user)<span class="text-xs text-mute">No marketing consent</span>@else<span class="text-xs text-mute">No contact details</span>@endif</td></tr>@empty<tr><td colspan="4" class="px-4 py-10 text-center text-mute">None.</td></tr>@endforelse</tbody></table></div>
{{ $carts->links() }}
<h2 class="mt-10 text-3xl">Back-in-stock demand</h2>
<div class="mt-3 border border-line bg-white"><ul class="divide-y divide-line text-sm">@forelse($demand as $vid => $reqs)<li class="flex justify-between px-4 py-3"><span>{{ $reqs->first()->variant?->product?->name }} <span class="text-mute">({{ $reqs->first()->variant?->label }})</span></span><span>{{ $reqs->count() }} waiting</span></li>@empty<li class="px-4 py-6 text-mute">No pending requests.</li>@endforelse</ul></div>
@endsection
