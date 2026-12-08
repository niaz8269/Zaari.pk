@extends('layouts.app')
@section('title', 'Wishlist')
@section('noindex', '1')
@section('content')
<div class="container-z pt-10">
    <h1 class="text-5xl">Wishlist</h1>
    @guest
        <div class="mt-10 border border-line bg-white p-12 text-center"><p class="text-sm text-mute">Sign in to save your favourite pairs and find them on any device.</p><a href="{{ route('login') }}" class="btn-dark mt-5">Sign in</a> <a href="{{ route('register') }}" class="btn-line mt-5">Create account</a></div>
    @else
        @if($products->isEmpty())
            <div class="mt-10 border border-line bg-white p-12 text-center" data-reveal="scale"><svg class="empty-bag mx-auto mb-5 h-14 w-14 text-gold-deep" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width=".8" aria-hidden="true"><path d="M12 21s-8-5.2-8-11a4.6 4.6 0 0 1 8-3 4.6 4.6 0 0 1 8 3c0 5.8-8 11-8 11Z"/></svg><p class="text-sm text-mute">Nothing saved yet. Tap the heart on any product.</p><a href="{{ route('shop') }}" class="btn-dark mt-5">Shop all</a></div>
        @else
            <div class="mt-10 grid grid-cols-2 gap-x-4 gap-y-10 lg:grid-cols-4">@foreach($products as $p)@include('partials.product-card', ['p' => $p])@endforeach</div>
        @endif
    @endguest
</div>
@endsection
