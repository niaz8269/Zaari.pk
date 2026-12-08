@extends('layouts.app')
@section('title', 'Sign in')
@section('noindex', '1')

@section('content')
<div class="container-z flex min-h-[70vh] items-center justify-center py-14">
    <div class="w-full max-w-md border border-line bg-white p-8 sm:p-10">
        <h1 class="text-4xl">Sign in</h1>
        <p class="mt-2 text-sm text-mute">Welcome back to ZAARI.</p>
        <form method="post" action="{{ route('login') }}" class="mt-7 space-y-4">
            @csrf
            @if(request('to'))<input type="hidden" name="to" value="{{ request('to') }}">@endif
            <div><label class="label" for="email">Email</label><input id="email" name="email" type="email" class="field" value="{{ old('email') }}" required autofocus autocomplete="email">@error('email')<p class="err">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="password">Password</label><input id="password" name="password" type="password" class="field" required autocomplete="current-password"></div>
            <div class="flex items-center justify-between text-sm"><label class="flex items-center gap-2"><input type="checkbox" name="remember" value="1"> Remember me</label><a href="{{ route('password.request') }}" class="underline">Forgot password?</a></div>
            <button class="btn-dark w-full">Sign in</button>
        </form>
        <p class="mt-6 text-center text-sm text-mute">New to ZAARI? <a href="{{ route('register') }}" class="text-ink underline">Create an account</a></p>
    </div>
</div>
@endsection