@extends('layouts.app')
@section('title', $post->meta_title ?: $post->title)
@section('description', $post->meta_description ?: $post->excerpt)
@section('og_type', 'article')
@if($post->image)@section('og_image', $post->image_url)@endif
@include('partials.seo-model', ['m' => $post])

@push('schema')
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => $post->title, 'datePublished' => $post->published_at?->toAtomString(), 'dateModified' => $post->updated_at->toAtomString(), 'publisher' => ['@type' => 'Organization', 'name' => 'ZAARI'], 'image' => $post->image ? [$post->image_url] : null, 'mainEntityOfPage' => url()->current()], JSON_UNESCAPED_SLASHES) !!}</script>
@endpush

@section('content')
<article class="container-z max-w-3xl pt-10 lg:pt-16">
    @include('partials.breadcrumbs', ['crumbs' => [['Home', route('home')], ['Journal', route('journal')], [$post->title, null]]])
    <p class="eyebrow mt-6">{{ $post->published_at?->format('d M Y') }}</p>
    <h1 class="mt-3 text-4xl leading-tight lg:text-5xl">{{ $post->title }}</h1>
    @if($post->excerpt)<p class="mt-4 text-lg leading-8 text-charcoal">{{ $post->excerpt }}</p>@endif
    @if($post->image)<img src="{{ $post->image_url }}" alt="" class="mt-8 w-full">@endif
    <div class="prose-z mt-8">{!! clean_html($post->content) !!}</div>
</article>
@endsection