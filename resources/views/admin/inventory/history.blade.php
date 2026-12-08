@extends('admin.layout')
@section('title', 'Inventory history')
@section('content')
<a href="{{ route('admin.inventory.index') }}" class="text-xs underline">← Inventory</a>
<h1 class="mt-2 text-4xl">Inventory history</h1>
<form method="get" class="mt-4 flex gap-2 text-sm"><select name="type" class="field !w-auto !py-2"><option value="">All types</option>@foreach(['initial', 'adjustment', 'sale', 'cancel_restore', 'return_restock', 'import'] as $t)<option value="{{ $t }}" @selected(request('type') === $t)>{{ str_replace('_', ' ', $t) }}</option>@endforeach</select><button class="btn-dark !py-2">Filter</button></form>
<div class="mt-4 overflow-x-auto border border-line bg-white"><table class="w-full text-left text-sm"><thead class="bg-beige/50 text-xs uppercase tracking-wider text-mute"><tr><th class="px-4 py-3">When</th><th>Product / variant</th><th>Change</th><th>After</th><th>Type</th><th>Reference</th><th>By</th><th>Note</th></tr></thead>
<tbody>@foreach($movements as $m)<tr class="border-t border-line"><td class="px-4 py-2 whitespace-nowrap">{{ $m->created_at->format('d M H:i') }}</td><td>{{ $m->variant?->product?->name }} <span class="text-xs text-mute">{{ $m->variant?->sku }}</span></td><td class="{{ $m->change < 0 ? 'text-sale' : 'text-ok' }}">{{ $m->change > 0 ? '+' : '' }}{{ $m->change }}</td><td>{{ $m->stock_after }}</td><td>{{ str_replace('_', ' ', $m->type) }}</td><td>{{ $m->reference }}</td><td>{{ $m->user?->name }}</td><td class="text-xs">{{ $m->note }}</td></tr>@endforeach</tbody></table></div>
{{ $movements->links() }}
@endsection
