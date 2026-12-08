@extends('admin.layout')
@section('title', 'Products')
@section('content')
<div class="flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-4xl">Products</h1>
    <div class="flex flex-wrap gap-2"><a href="{{ route('admin.products.import') }}" class="btn-line !py-2.5">Import CSV</a><a href="{{ route('admin.products.export') }}" class="btn-line !py-2.5">Export CSV</a><a href="{{ route('admin.products.create') }}" class="btn-dark !py-2.5">Add product</a></div>
</div>

<form method="get" class="mt-5 flex flex-wrap gap-2 text-sm">
    <input name="q" value="{{ request('q') }}" placeholder="Search name or SKU" class="field !w-64 !py-2">
    <select name="status" class="field !w-auto !py-2">@foreach(['all' => 'All', 'active' => 'Active', 'draft' => 'Draft', 'archived' => 'Archived'] as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach</select>
    <select name="category" class="field !w-auto !py-2"><option value="">All categories</option>@foreach($categories as $id => $n)<option value="{{ $id }}" @selected(request('category') == $id)>{{ $n }}</option>@endforeach</select>
    <select name="stock" class="field !w-auto !py-2"><option value="">Any stock</option><option value="low" @selected(request('stock') === 'low')>Low stock</option><option value="out" @selected(request('stock') === 'out')>Out of stock</option></select>
    <button class="btn-dark !py-2">Filter</button>
</form>

<form method="post" action="{{ route('admin.products.bulk') }}" x-data="{ all: false }">
    @csrf
    <div class="mt-5 flex flex-wrap items-center gap-2 text-sm">
        <select name="action" class="field !w-auto !py-2" required>
            <option value="">Bulk action…</option>
            <option value="activate">Publish</option><option value="draft">Set to draft</option>
            <option value="feature">Mark featured</option><option value="unfeature">Remove featured</option>
            <option value="bestseller">Mark best seller</option><option value="unbestseller">Remove best seller</option>
            <option value="sale_percent">Apply sale % (enter below)</option><option value="clear_sale">Clear sale price</option>
            <option value="archive">Archive</option><option value="restore">Restore</option>
        </select>
        <input type="number" name="percent" min="1" max="90" placeholder="Sale %" class="field !w-24 !py-2">
        <button class="btn-line !py-2" onclick="return confirm('Apply to selected products?')">Apply</button>
    </div>
    <div class="mt-3 overflow-x-auto border border-line bg-white">
        <table class="w-full text-left text-sm">
            <thead class="bg-beige/50 text-xs uppercase tracking-wider text-mute"><tr><th class="w-10 px-4 py-3"><input type="checkbox" x-model="all" @change="document.querySelectorAll('.pick').forEach(c => c.checked = all)" aria-label="Select all"></th><th></th><th class="py-3">Product</th><th>Category</th><th>Price</th><th>Stock</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($products as $p)
            @php $stock = $p->variants->where('is_active', true)->sum('stock'); @endphp
            <tr class="border-t border-line {{ $p->trashed() ? 'opacity-50' : '' }}">
                <td class="px-4 py-3"><input type="checkbox" name="ids[]" value="{{ $p->id }}" class="pick" aria-label="Select {{ $p->name }}"></td>
                <td class="w-14 py-2"><img src="{{ $p->primary_image_url }}" alt="" class="h-14 w-12 object-cover"></td>
                <td class="py-3"><a href="{{ route('admin.products.edit', $p->id) }}" class="font-medium underline">{{ $p->name }}</a><p class="text-xs text-mute">{{ $p->sku }} · {{ $p->variants->count() }} variants</p></td>
                <td>{{ $p->category?->name }}</td>
                <td>{{ pkr($p->current_price) }}@if($p->onSale())<span class="block text-xs text-mute line-through">{{ pkr($p->price) }}</span>@endif</td>
                <td class="{{ $stock <= 0 ? 'text-sale' : '' }}">{{ $stock }}</td>
                <td class="capitalize">{{ $p->trashed() ? 'archived' : $p->status }}@if($p->is_featured) <span class="text-gold-deep">★</span>@endif</td>
            </tr>
            @empty<tr><td colspan="7" class="px-4 py-10 text-center text-mute">No products found.</td></tr>@endforelse
            </tbody>
        </table>
    </div>
</form>
{{ $products->links() }}
@endsection
