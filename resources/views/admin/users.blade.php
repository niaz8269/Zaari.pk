@extends('admin.layout')
@section('title', 'Staff & roles')
@section('content')
<h1 class="text-4xl">Staff & roles</h1>
<p class="mt-2 max-w-3xl text-sm text-mute"><strong>Admin</strong>: everything. <strong>Manager</strong>: products, inventory, orders, customers, marketing, CMS, returns, reviews (no settings or staff). <strong>Staff</strong>: orders, inventory, returns. Set a user to "customer" to remove their admin access.</p>
<div class="mt-5 space-y-2">
@foreach($users as $u)
<form method="post" action="{{ route('admin.users.update', $u) }}" class="flex flex-wrap items-center gap-4 border border-line bg-white px-4 py-3 text-sm">
    @csrf @method('PUT')
    <div class="min-w-48 flex-1"><strong>{{ $u->name }}</strong><p class="text-xs text-mute">{{ $u->email }}</p></div>
    <select name="role" class="field !w-auto !py-1.5" aria-label="Role" @disabled($u->id === auth()->id())>@foreach(array_merge(array_keys(config('zaari.roles')), ['customer']) as $r)<option value="{{ $r }}" @selected($u->role === $r)>{{ ucfirst($r) }}</option>@endforeach</select>
    <label class="flex items-center gap-1.5"><input type="checkbox" name="is_active" value="1" @checked($u->is_active) @disabled($u->id === auth()->id())> Active</label>
    @if($u->id !== auth()->id())<button class="underline">Save</button>@else<span class="text-xs text-mute">you</span>@endif
</form>
@endforeach
</div>
<h2 class="mt-10 text-3xl">Add staff user</h2>
<form method="post" action="{{ route('admin.users.store') }}" class="mt-3 grid max-w-2xl gap-3 border border-line bg-white p-5 sm:grid-cols-2">@csrf
    <input name="name" class="field" placeholder="Full name" required><input name="email" type="email" class="field" placeholder="Email" required>
    <select name="role" class="field">@foreach(array_keys(config('zaari.roles')) as $r)<option value="{{ $r }}">{{ ucfirst($r) }}</option>@endforeach</select><input name="password" type="password" class="field" placeholder="Password (min 10 chars)" required>
    <div class="sm:col-span-2"><button class="btn-dark">Create</button></div></form>
@endsection
