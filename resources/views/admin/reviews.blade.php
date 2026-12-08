@extends('admin.layout')
@section('title', 'Reviews')
@section('content')
<h1 class="text-4xl">Reviews</h1>
<form method="get" class="mt-4 flex gap-2 text-sm"><select name="status" class="field !w-auto !py-2"><option value="">All</option>@foreach(['pending', 'approved', 'rejected'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>@endforeach</select><button class="btn-dark !py-2">Filter</button></form>
<div class="mt-4 space-y-3">@forelse($reviews as $r)
<div class="border border-line bg-white p-5 text-sm"><div class="flex flex-wrap justify-between gap-2"><span><strong>{{ $r->product->name }}</strong> · <span class="text-gold">{{ str_repeat('★', $r->rating) }}</span> · {{ $r->author_name }} @if($r->is_verified_purchase)<span class="bg-beige px-1.5 text-[10px] uppercase">verified</span>@endif</span><span class="capitalize text-mute">{{ $r->status }}</span></div>
    @if($r->title)<p class="mt-1 font-medium">{{ $r->title }}</p>@endif<p class="mt-1">{{ $r->body }}</p>
    <div class="mt-3 flex gap-2"><form method="post" action="{{ route('admin.reviews.update', $r) }}">@csrf @method('PUT')<button name="status" value="approved" class="btn-dark !px-4 !py-1.5 !text-[11px]">Approve</button> <button name="status" value="rejected" class="btn-line !px-4 !py-1.5 !text-[11px]">Reject</button></form>
        <form method="post" action="{{ route('admin.reviews.destroy', $r) }}" onsubmit="return confirm('Delete review?')">@csrf @method('DELETE')<button class="px-3 py-1.5 text-xs text-sale underline">Delete</button></form></div></div>
@empty<p class="text-sm text-mute">No reviews yet.</p>@endforelse</div>
{{ $reviews->links() }}
@endsection
