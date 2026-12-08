@extends('layouts.app')
@section('title', 'Create account')
@section('noindex', '1')

@section('content')
<div class="container-z flex min-h-[70vh] items-center justify-center py-14">
    <div class="w-full max-w-md border border-line bg-white p-8 sm:p-10">
        <h1 class="text-4xl">Create account</h1>
        <p class="mt-2 text-sm text-mute">Save addresses, track orders and keep a wishlist.</p>
        <form method="post" action="{{ route('register') }}" class="mt-7 space-y-4">
            @csrf
            <div><label class="label" for="name">Full name</label><input id="name" name="name" class="field" value="{{ old('name') }}" required autofocus autocomplete="name">@error('name')<p class="err">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="email">Email</label><input id="email" name="email" type="email" class="field" value="{{ old('email') }}" required autocomplete="email">@error('email')<p class="err">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="phone">Mobile number (optional)</label><input id="phone" name="phone" class="field" value="{{ old('phone') }}" inputmode="tel" placeholder="0300 1234567" autocomplete="tel">@error('phone')<p class="err">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="password">Password (min 8 characters)</label><input id="password" name="password" type="password" class="field" required autocomplete="new-password">@error('password')<p class="err">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="password_confirmation">Confirm password</label><input id="password_confirmation" name="password_confirmation" type="password" class="field" required autocomplete="new-password"></div>
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="marketing_consent" value="1" class="mt-1" @checked(old('marketing_consent'))> Send me news and offers</label>
            <button class="btn-dark w-full">Create account</button>
        </form>
        <p class="mt-6 text-center text-sm text-mute">Already registered? <a href="{{ route('login') }}" class="text-ink underline">Sign in</a></p>
    </div>
</div>
@endsection