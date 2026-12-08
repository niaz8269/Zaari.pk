@extends('layouts.app')
@section('noindex', '1')
@section('content')
<div class="container-z pt-10">
    <h1 class="text-5xl">@yield('heading', 'My account')</h1>
    <div class="mt-8 grid gap-10 lg:grid-cols-[220px_1fr]">
        <nav class="flex gap-5 overflow-x-auto border-b border-line pb-3 text-sm lg:flex-col lg:gap-1 lg:border-0 lg:pb-0" aria-label="Account">
            @foreach([['account.dashboard', 'Overview'], ['account.orders', 'Orders'], ['account.returns', 'Returns & exchanges'], ['wishlist', 'Wishlist'], ['account.addresses', 'Addresses'], ['account.profile', 'Profile & password']] as [$r, $l])
                <a href="{{ route($r) }}" class="whitespace-nowrap py-2 {{ request()->routeIs($r) ? 'font-semibold text-ink' : 'text-mute hover:text-ink' }}">{{ $l }}</a>
            @endforeach
            @if(auth()->user()->isStaff())<a href="{{ route('admin.dashboard') }}" class="whitespace-nowrap py-2 text-gold-deep">Admin panel</a>@endif
            <form method="post" action="{{ route('logout') }}">@csrf<button class="whitespace-nowrap py-2 text-mute hover:text-ink">Sign out</button></form>
        </nav>
        <div>@yield('account')</div>
    </div>
</div>
@endsection
