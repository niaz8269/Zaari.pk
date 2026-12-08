@extends('layouts.app')
@section('title', 'Forgot password')
@section('noindex', '1')

@section('content')
<div class="container-z flex min-h-[70vh] items-center justify-center py-14">
    <div class="w-full max-w-md border border-line bg-white p-8 sm:p-10">
        <h1 class="text-4xl">Reset your password</h1>
        <p class="mt-2 text-sm text-mute">Enter your email and we will send you a reset link.</p>
        <form method="post" action="{{ route('password.email') }}" class="mt-7 space-y-4">
            @csrf
            <div><label class="label" for="email">Email</label><input id="email" name="email" type="email" class="field" value="{{ old('email') }}" required autofocus autocomplete="email">@error('email')<p class="err">{{ $message }}</p>@enderror</div>
            <button class="btn-dark w-full">Send reset link</button>
        </form>
        <p class="mt-6 text-center text-sm"><a href="{{ route('login') }}" class="underline">Back to sign in</a></p>
    </div>
</div>
@endsection