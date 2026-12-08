@extends('layouts.app')
@section('title', 'Reset password')
@section('noindex', '1')

@section('content')
<div class="container-z flex min-h-[70vh] items-center justify-center py-14">
    <div class="w-full max-w-md border border-line bg-white p-8 sm:p-10">
        <h1 class="text-4xl">Choose a new password</h1>
        <p class="mt-2 text-sm text-mute"></p>
        <form method="post" action="{{ route('password.update') }}" class="mt-7 space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div><label class="label" for="email">Email</label><input id="email" name="email" type="email" class="field" value="{{ old('email', $email) }}" required autocomplete="email">@error('email')<p class="err">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="password">New password</label><input id="password" name="password" type="password" class="field" required autofocus autocomplete="new-password">@error('password')<p class="err">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="password_confirmation">Confirm password</label><input id="password_confirmation" name="password_confirmation" type="password" class="field" required autocomplete="new-password"></div>
            <button class="btn-dark w-full">Reset password</button>
        </form>
    </div>
</div>
@endsection