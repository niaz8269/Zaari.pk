@extends('admin.layout')
@section('title', 'Inventory')
@section('content')
<div class="flex flex-wrap items-center justify-between gap-3"><h1 class="text-4xl">Inventory</h1>
    <div class="flex gap-2"><a href="{{ route('admin.inventory.history') }}" class="btn-line !py-2.5">History</a><a href="{{ route('admin.inventory.export', request()->query()) }}" class="btn-line !py-2.5">Export CSV</a></div></div>
<div class="mt-4 grid gap-3 sm:grid-cols-3 text-sm">
    <div class="border border-line bg-white p-4">Units in stock <strong class="block text-2xl font-display">{{ number_format($totals['units']) }}</strong></div>
    <a href="?filter=low" class="border border-line bg-white p-4">Low stock variants <strong class="block text-2xl font-display text-sale">{{ $totals['low'] }}</strong></a>
    <a href="?filter=out" class="border border-line bg-white p-4">Out of stock variants <strong class="block text-2xl font-display">{{ $totals['out'] }}</strong></a>
</div>
<form method="get" class="mt-5 flex flex-wrap gap-2 text-sm"><input name="q" value="{{ request('q') }}" placeholder="Product or SKU" class="field !w-64 !py-2"><select name="filter" class="field !w-auto !py-2"><option value="">All</option><option value="low" @selected(request('filter') === 'low')>Low stock</option><option value="out" @selected(request('filter') === 'out')>Out of stock</option></select><button class="btn-dark !py-2">Filter</button></form>

<form method="post" action="{{ route('admin.inventory.bulk') }}" class="mt-5">@csrf
    <div class="overflow-x-auto border border-line bg-white">
        <table class="w-full text-left text-sm"><thead class="bg-beige/50 text-xs uppercase tracking-wider text-mute"><tr><th class="px-4 py-3">Product</th><th>Variant</th><th>SKU</th><th>Stock</th><th>Set to</th><th></th></tr></thead>
        <tbody>@foreach($variants as $v)
            <tr class="border-t border-line"><td class="px-4 py-2"><a class="underline" href="{{ route('admin.products.edit', $v->product_id) }}">{{ $v->product->name }}</a></td><td>{{ $v->label }}</td><td class="text-xs">{{ $v->sku }}</td>
                <td class="{{ $v->stock <= 0 ? 'text-sale font-semibold' : ($v->isLow() ? 'text-sale' : '') }}">{{ $v->stock }}@if($v->isLow()) <span class="text-[10px] uppercase">low</span>@endif</td>
                <td><input type="number" min="0" name="stock[{{ $v->id }}]" class="field !w-24 !py-1.5" placeholder="{{ $v->stock }}"></td>
                <td class="pr-4 text-right"><details class="relative inline-block text-left"><summary class="cursor-pointer text-xs underline">Adjust ±</summary>
                    <div class="absolute right-0 z-10 mt-1 w-64 border border-line bg-white p-3 shadow" onclick="event.stopPropagation()"><input type="number" id="c{{ $v->id }}" class="field !py-1.5" placeholder="+10 or -2"><input type="text" id="n{{ $v->id }}" class="field !mt-2 !py-1.5" placeholder="Reason (required)">
                        <button type="button" class="btn-dark !mt-2 !w-full !py-2" onclick="adjust({{ $v->id }})">Apply</button></div></details></td></tr>
        @endforeach</tbody></table>
    </div>
    <div class="mt-4 flex flex-wrap items-center gap-3"><input name="note" placeholder="Note for this bulk update (optional)" class="field !w-72 !py-2"><button class="btn-dark">Save entered stock levels</button><span class="text-xs text-mute">Only rows where you typed a number are changed.</span></div>
</form>
{{ $variants->links() }}
<form id="adjustForm" method="post" class="hidden">@csrf<input name="change"><input name="note"></form>
<script>
function adjust(id){const c=document.getElementById('c'+id).value,n=document.getElementById('n'+id).value;if(!c||!n){alert('Enter a quantity change and a reason.');return}const f=document.getElementById('adjustForm');f.action='{{ url('/admin/inventory') }}/'+id+'/adjust';f.change.value=c;f.note.value=n;f.submit()}
</script>
@endsection
