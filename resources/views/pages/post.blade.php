@extends('layouts.app')
@section('title', $post->meta_title ?: $post->title)
@section('description', $post->meta_description ?: $post->excerpt)
@section('og_type', 'article')
@if($post->image)@section('og_image', $post->image_url)@endif
@include('partials.seo-model', ['m' => $post])

@push('schema')
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => $post->title, 'datePublished' => $post->published_at?->toAtomString(), 'dateModified' => $post->updated_at->toAtomString(), 'author' => $post->author_name ? ['@type' => 'Person', 'name' => $post->author_name] : ['@type' => 'Organization', 'name' => 'ZAARI'], 'publisher' => ['@type' => 'Organization', 'name' => 'ZAARI'], 'image' => $post->image ? [$post->image_url] : null, 'mainEntityOfPage' => url()->current()], JSON_UNESCAPED_SLASHES) !!}</script>
@endpush

@section('content')
<article class="container-z max-w-3xl pt-10 lg:pt-16">
    @include('partials.breadcrumbs', ['crumbs' => [['Home', route('home')], ['Journal', route('journal')], [$post->title, null]]])
    <p class="eyebrow mt-6">{{ $post->published_at?->format('d M Y') }} · By {{ $post->by_line }}@if($post->category && $post->category->is_active) · <a href="{{ route('journal.category', $post->category->slug) }}" class="underline-offset-4 hover:underline">{{ $post->category->name }}</a>@endif</p>
    <h1 class="mt-3 text-4xl leading-tight lg:text-5xl">{{ $post->title }}</h1>
    @if($post->excerpt)<p class="mt-4 text-lg leading-8 text-charcoal">{{ $post->excerpt }}</p>@endif
    @if($post->image)<img src="{{ $post->image_url }}" alt="" class="mt-8 w-full">@endif
    <div class="prose-z mt-8">{!! clean_html($post->content) !!}</div>
</article>
@php $shop = $post->relatedProducts(); @endphp
@if($shop->isNotEmpty())
<section class="container-z mt-16 pb-4" aria-labelledby="shop-story"><h2 id="shop-story" class="text-3xl">Shop the story</h2>
    <div class="mt-6 grid grid-cols-2 gap-x-4 gap-y-10 lg:grid-cols-4">@foreach($shop as $p)@include('partials.product-card', ['p' => $p])@endforeach</div></section>
@endif
@endsection