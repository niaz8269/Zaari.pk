@extends('account.layout')
@section('title', 'Profile')
@section('heading', 'Profile')
@section('account')
<form method="post" action="{{ route('account.profile.update') }}" class="max-w-lg space-y-4">
    @csrf
    <div><label class="label" for="name">Name</label><input id="name" name="name" class="field" value="{{ old('name', $user->name) }}" required autocomplete="name">@error('name')<p class="err">{{ $message }}</p>@enderror</div>
    <div><label class="label" for="email">Email</label><input id="email" class="field bg-beige/50" value="{{ $user->email }}" readonly aria-describedby="email-help"><p id="email-help" class="mt-1 text-xs text-mute">Your email is your sign-in. To change it, contact us{{ setting('support_email') ? ' at '.setting('support_email') : '' }}.</p></div>
    <div><label class="label" for="phone">Mobile</label><input id="phone" name="phone" class="field" value="{{ old('phone', $user->phone) }}" inputmode="tel" placeholder="0300 1234567" autocomplete="tel">@error('phone')<p class="err">{{ $message }}</p>@enderror</div>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="marketing_consent" value="1" @checked(old('marketing_consent', $user->marketing_consent))> Send me news and offers</label>
    <button class="btn-dark">Save profile</button>
</form>

<form method="post" action="{{ route('account.password.update') }}" class="mt-12 max-w-lg space-y-4 border-t border-line pt-8">
    @csrf
    <h2 class="text-2xl">Change password</h2>
    <div><label class="label" for="current_password">Current password</label><input id="current_password" name="current_password" type="password" class="field" required autocomplete="current-password">@error('current_password')<p class="err">{{ $message }}</p>@enderror</div>
    <div><label class="label" for="password">New password <span class="normal-case tracking-normal">(8+ characters)</span></label><input id="password" name="password" type="password" class="field" required minlength="8" autocomplete="new-password">@error('password')<p class="err">{{ $message }}</p>@enderror</div>
    <div><label class="label" for="password_confirmation">Confirm new password</label><input id="password_confirmation" name="password_confirmation" type="password" class="field" required autocomplete="new-password"></div>
    <button class="btn-dark">Change password</button>
</form>
@endsection
