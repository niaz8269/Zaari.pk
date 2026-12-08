@extends('layouts.app')
@section('title', 'FAQs')
@section('description', 'Answers to common questions about ZAARI orders, delivery, Cash on Delivery, sizing, returns and exchanges.')

@section('content')
<div class="container-z max-w-3xl pt-10 lg:pt-16">
    <h1 class="text-4xl lg:text-5xl">Frequently asked questions</h1>
    @foreach($faqs as $group => $items)
    <section class="mt-10">
        <h2 class="eyebrow mb-3">{{ $group }}</h2>
        <div class="divide-y divide-line border-y border-line">
            @foreach($items as $f)
            <details class="group py-4">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-4 text-[15px] font-medium">{{ $f->question }} <span class="group-open:hidden">+</span><span class="hidden group-open:inline">−</span></summary>
                <p class="mt-3 text-sm leading-7 text-charcoal">{{ $f->answer }}</p>
            </details>
            @endforeach
        </div>
    </section>
    @endforeach
</div>
@endsection