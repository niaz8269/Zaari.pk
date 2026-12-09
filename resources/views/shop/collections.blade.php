@extends('layouts.app')
@section('title', 'Collections')
@section('description', 'Explore ZAARI footwear collections: new arrivals, everyday essentials, occasion wear and more.')

@section('content')
<div class="container-z pt-10">
    <h1 class="text-4xl lg:text-5xl">Collections</h1>
    <div class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 lg:gap-6">
        @forelse($collections as $c)
        <a href="{{ route('collections.show', $c->slug) }}" class="group relative block aspect-[4/5] overflow-hidden bg-beige sm:aspect-[4/3]">
            @if($c->image)<img src="{{ $c->image_url }}" {!! \App\Support\Media::set($c->image, '(min-width:1024px) 33vw, 100vw') !!} alt="" class="absolute inset-0 h-full w-full object-cover transition duration-700 group-hover:scale-105" loading="lazy">@endif
            <div class="absolute inset-0 bg-gradient-to-t from-ink/70 via-transparent"></div>
            <div class="absolute inset-x-0 bottom-0 p-6 text-ivory">
                <h2 class="text-3xl">{{ $c->name }}</h2>
                <p class="mt-1 max-w-sm text-sm text-ivory/80">{{ $c->description }}</p>
                <span class="mt-3 inline-block text-[10px] uppercase tracking-[.2em] text-ivory/70">{{ $c->products_count }} {{ Str::plural('style', $c->products_count) }}</span>
            </div>
        </a>
        @empty
        <p class="col-span-full py-10 text-center text-mute">No collections yet.</p>
        @endforelse
    </div>
</div>
@endsection
