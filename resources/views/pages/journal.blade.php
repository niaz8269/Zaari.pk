@extends('layouts.app')
@section('title', 'Journal')
@section('description', 'Stories, guides and notes from the ZAARI studio.')

@section('content')
<div class="container-z pt-10 lg:pt-16">
    <h1 class="text-4xl lg:text-5xl">Journal</h1>
    <div class="mt-10 grid gap-x-4 gap-y-10 sm:grid-cols-2 lg:grid-cols-3 lg:gap-6">
        @forelse($posts as $p)
        <a href="{{ route('journal.show', $p->slug) }}" class="group block">
            <div class="aspect-[4/3] overflow-hidden bg-beige">@if($p->image)<img src="{{ $p->image_url }}" alt="" class="h-full w-full object-cover transition duration-700 group-hover:scale-105" loading="lazy">@endif</div>
            <p class="mt-4 text-[11px] uppercase tracking-widest text-mute">{{ $p->published_at->format('d M Y') }}</p>
            <h2 class="mt-1 text-2xl leading-snug group-hover:text-gold-deep">{{ $p->title }}</h2>
            <p class="mt-2 text-sm leading-6 text-mute">{{ $p->excerpt }}</p>
        </a>
        @empty
        <p class="col-span-full py-10 text-center text-mute">No stories yet.</p>
        @endforelse
    </div>
    {{ $posts->links() }}
</div>
@endsection