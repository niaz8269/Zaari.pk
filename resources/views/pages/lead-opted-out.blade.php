@extends('layouts.app')
@section('title', 'Unsubscribed')
@section('noindex', '1')

@section('content')
<div class="container-z max-w-xl pt-20 text-center">
    <h1 class="text-4xl">You're opted out</h1>
    <p class="mt-3 text-sm text-mute">We will no longer send you promotional WhatsApp messages. If you have an open order or enquiry we may still reply about that.</p>
    <a href="{{ route('home') }}" class="btn-dark mt-8">Back to shop</a>
</div>
@endsection
