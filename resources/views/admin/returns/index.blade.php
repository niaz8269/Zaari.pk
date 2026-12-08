@extends('admin.layout')
@section('title', 'Returns & exchanges')
@section('content')
<h1 class="text-4xl">Returns & exchanges</h1>
<form method="get" class="mt-4 flex gap-2 text-sm"><select name="status" class="field !w-auto !py-2"><option value="">All</option>@foreach(['requested', 'approved', 'rejected', 'received', 'completed'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>@endforeach</select><button class="btn-dark !py-2">Filter</button></form>
<div class="mt-4 overflow-x-auto border border-line bg-white"><table class="w-full text-left text-sm"><thead class="bg-beige/50 text-xs uppercase tracking-wider text-mute"><tr><th class="px-4 py-3">Request</th><th>Order</th><th>Type</th><th>Reason</th><th>Status</th><th>Date</th></tr></thead>
<tbody>@forelse($requests as $r)<tr class="border-t border-line"><td class="px-4 py-3"><a class="font-medium underline" href="{{ route('admin.returns.show', $r) }}">{{ $r->number }}</a></td><td>{{ $r->order->number }}</td><td class="capitalize">{{ $r->type }}</td><td>{{ $r->reason }}</td><td class="capitalize">{{ $r->status }}</td><td>{{ $r->created_at->format('d M') }}</td></tr>@empty<tr><td colspan="6" class="px-4 py-10 text-center text-mute">No requests.</td></tr>@endforelse</tbody></table></div>
{{ $requests->links() }}
@endsection
