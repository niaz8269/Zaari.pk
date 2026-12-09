@extends('layouts.app')
@php $category = $category ?? null; $cats = \App\Models\PostCategory::where('is_active', true)->whereHas('posts', fn ($q) => $q->live())->orderBy('position')->orderBy('name')->get(); @endphp
@section('title', $category ? $category->name.' | Journal' : 'Journal')
@section('description', $category?->description ?: 'Stories, guides and notes from the ZAARI studio.')

@section('content')
<div class="container-z pt-10 lg:pt-16">
    <h1 class="text-4xl lg:text-5xl">{{ $category ? $category->name : 'Journal' }}</h1>
    @if($category?->description)<p class="mt-3 max-w-2xl text-charcoal">{{ $category->description }}</p>@endif
    @if($cats->isNotEmpty())
    <nav class="mt-6 flex flex-wrap gap-2 text-sm" aria-label="Journal topics">
        <a href="{{ route('journal') }}" class="border px-3 py-1.5 {{ $category ? 'border-line' : 'border-ink bg-ink text-ivory' }}" @if(!$category) aria-current="page" @endif>All</a>
        @foreach($cats as $c)<a href="{{ route('journal.category', $c->slug) }}" class="border px-3 py-1.5 {{ $category?->id === $c->id ? 'border-ink bg-ink text-ivory' : 'border-line' }}" @if($category?->id === $c->id) aria-current="page" @endif>{{ $c->name }}</a>@endforeach
    </nav>
    @endif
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