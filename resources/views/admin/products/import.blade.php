@extends('admin.layout')
@section('title', 'Import products')
@section('content')
<a href="{{ route('admin.products.index') }}" class="text-xs underline">← Products</a>
<h1 class="mt-2 text-4xl">Import products (CSV)</h1>
<div class="mt-6 max-w-2xl space-y-4 border border-line bg-white p-6 text-sm">
    <p>One row per variant. Rows with the same <code>product_sku</code> belong to the same product. Existing products and variants (matched by SKU) are updated; new ones are created. Stock is set to the <code>stock</code> value and recorded in the inventory history.</p>
    <p>Required columns: <code>product_sku, name, price</code>. Optional: <code>category, gender, status, sale_price, variant_sku, size, color, stock</code>. Upload product photos afterwards from each product page.</p>
    <a href="{{ route('admin.products.template') }}" class="underline">Download template</a>
    <form method="post" action="{{ route('admin.products.import.run') }}" enctype="multipart/form-data" class="space-y-3">@csrf<input type="file" name="file" accept=".csv,text/csv" required class="field"><button class="btn-dark">Import</button></form>
</div>
@endsection
