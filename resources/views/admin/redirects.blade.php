@extends('admin.layout')
@section('title', 'Redirects (301)')
@section('content')
<h1 class="text-4xl">Redirects</h1>
<p class="mt-1 max-w-3xl text-sm text-mute">When a page moves or is removed, send visitors (and Google) to its new address so no link breaks. A 301 means "moved for good" and passes its search ranking on. Use 302 only for a temporary move. Redirects run only when the old address is <strong>not found</strong>, and addresses are matched without capital letters, a trailing slash or a "?" part. When you change a product, category, collection, article or page address, the old one is redirected automatically.</p>

<form method="POST" action="{{ route('admin.redirects.store') }}" class="mt-5 grid gap-3 border border-line bg-white p-4 md:grid-cols-[1fr_1fr_7rem_1fr_auto] md:items-end">@csrf
    <div><label class="label" for="rd-from">Old address</label><input id="rd-from" name="from_path" value="{{ old('from_path') }}" class="field" placeholder="/product/old-name" required>@error('from_path')<p class="err">{{ $message }}</p>@enderror</div>
    <div><label class="label" for="rd-to">New address</label><input id="rd-to" name="to_url" value="{{ old('to_url') }}" class="field" placeholder="/shop or https://…" required>@error('to_url')<p class="err">{{ $message }}</p>@enderror</div>
    <div><label class="label" for="rd-code">Type</label><select id="rd-code" name="status_code" class="field"><option value="301">301 permanent</option><option value="302">302 temporary</option></select></div>
    <div><label class="label" for="rd-note">Note (optional)</label><input id="rd-note" name="note" value="{{ old('note') }}" class="field" maxlength="200"></div>
    <button class="btn-dark !py-3">Save redirect</button>
</form>

<form method="GET" class="mt-6 flex flex-wrap gap-2 text-sm"><input name="q" value="{{ request('q') }}" placeholder="Search addresses" class="field !w-64" aria-label="Search redirects"><select name="source" class="field !w-44" aria-label="Source"><option value="">All sources</option><option value="manual" @selected(request('source') === 'manual')>Added by hand</option><option value="auto" @selected(request('source') === 'auto')>Created automatically</option></select><button class="btn-line !py-2.5">Filter</button></form>

<div class="mt-4 overflow-x-auto border border-line bg-white"><table class="w-full min-w-[820px] text-sm"><thead class="bg-beige text-left text-xs uppercase tracking-wider"><tr><th class="p-3">Old address</th><th class="p-3">Goes to</th><th class="p-3">Type</th><th class="p-3">Source</th><th class="p-3">Used</th><th class="p-3">State</th><th class="p-3"></th></tr></thead><tbody>
@forelse($redirects as $r)
<tr class="border-t border-line"><td class="p-3 font-mono text-xs">{{ $r->from_path }}</td><td class="p-3 font-mono text-xs break-all">{{ $r->to_url }}@if($r->note)<span class="block font-sans text-[11px] text-mute">{{ $r->note }}</span>@endif</td><td class="p-3">{{ $r->status_code }}</td><td class="p-3">{{ $r->source === 'auto' ? 'Automatic' : 'By hand' }}</td><td class="p-3 tabular-nums">{{ $r->hits }}@if($r->last_hit_at)<span class="block text-[11px] text-mute">{{ $r->last_hit_at->diffForHumans() }}</span>@endif</td><td class="p-3">{{ $r->is_active ? 'On' : 'Off' }}</td>
<td class="p-3 whitespace-nowrap text-right"><form method="POST" action="{{ route('admin.redirects.toggle', $r) }}" class="inline">@csrf<button class="underline">{{ $r->is_active ? 'Switch off' : 'Switch on' }}</button></form>
<form method="POST" action="{{ route('admin.redirects.destroy', $r) }}" class="ml-3 inline" onsubmit="return confirm('Delete this redirect? Visitors to the old address will see a not-found page.')">@csrf @method('DELETE')<button class="text-sale underline">Delete</button></form></td></tr>
@empty<tr><td colspan="7" class="p-8 text-center text-mute">No redirects yet.</td></tr>@endforelse
</tbody></table></div>
<div class="mt-4">{{ $redirects->links() }}</div>
@endsection
