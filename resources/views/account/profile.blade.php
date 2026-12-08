@extends('account.layout')
@section('title', 'Profile')
@section('heading', 'Profile')
@section('account')
<form method="post" action="{{ route('account.profile.update') }}" class="max-w-lg space-y-4">
    @csrf
    <div><label class="label" for="name">Name</label><input id="name" name="name" class="field" value="{{ old('name', $user->name) }}" required>@error('name')<p class="err">{{ $message }}</p>@enderror</div>
    <div><label class="label" for="email">Email</label><input id="email" name="email" type="email" class="field" value="{{ old('email', $user->email) }}" required>@error('email')<p class="err">{{ $message }}</p>@enderror</div>
    <div><label class="label" for="phone">Mobile</label><input id="phone" name="phone" class="field" value="{{ old('phone', $user->phone) }}">@error('phone')<p class="err">{{ $message }}</p>@enderror</div>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="marketing_consent" value="1" @checked(old('marketing_consent', $user->marketing_consent))> Send me news and offers</label>
    <h2 class="pt-4 text-2xl">Change password</h2>
    <div><label class="label" for="current_password">Current password</label><input id="current_password" name="current_password" type="password" class="field">@error('current_password')<p class="err">{{ $message }}</p>@enderror</div>
    <div><label class="label" for="password">New password</label><input id="password" name="password" type="password" class="field">@error('password')<p class="err">{{ $message }}</p>@enderror</div>
    <div><label class="label" for="password_confirmation">Confirm new password</label><input id="password_confirmation" name="password_confirmation" type="password" class="field"></div>
    <button class="btn-dark">Save changes</button>
</form>
@endsection
