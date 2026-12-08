@extends('layouts.app')
@section('title', 'Unsubscribed')
@section('noindex', '1')

@section('content')
<div class="container-z max-w-xl pt-20 text-center">
    <h1 class="text-4xl">You are unsubscribed</h1>
    <p class="mt-3 text-sm text-mute">You will no longer receive marketing messages from ZAARI. Order updates will still be sent.</p>
    <a href="{{ route('home') }}" class="btn-dark mt-8">Back to shop</a>
</div>
@endsection