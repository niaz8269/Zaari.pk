@extends('layouts.app')
@section('title', 'Track your order')
@section('content')
<div class="container-z max-w-md pt-14">
    <h1 class="text-5xl">Track order</h1>
    <p class="mt-2 text-sm text-mute">Enter your order number and the mobile number used at checkout.</p>
    <form method="post" class="mt-8 space-y-4">
        @csrf
        <div><label class="label" for="number">Order number</label><input id="number" name="number" class="field uppercase" value="{{ old('number') }}" required placeholder="ZR261208ABCD">@error('number')<p class="err">{{ $message }}</p>@enderror</div>
        <div><label class="label" for="phone">Mobile number</label><input id="phone" name="phone" class="field" value="{{ old('phone') }}" required placeholder="0300 1234567"></div>
        <button class="btn-dark w-full">Track</button>
    </form>
</div>
@endsection
