@extends('layouts.app')
@section('title', $page->meta_title ?: $page->title)
@if($page->meta_description)@section('description', $page->meta_description)@endif
@include('partials.seo-model', ['m' => $page])

@section('content')
<div class="container-z max-w-3xl pt-10 lg:pt-16">
    <h1 class="text-4xl lg:text-5xl">{{ $page->title }}</h1>
    <div class="prose-z mt-8">{!! clean_html($page->content) !!}</div>
</div>
@endsection