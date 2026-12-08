@extends('admin.layout')
@section('title', 'Showroom 3D models')
@section('content')
<h1 class="text-4xl">3D models</h1>
<p class="mt-1 text-sm text-mute">Add a genuine 3D model to a product and visitors can open it in the showroom: rotate, zoom, pan and change the lighting. Products without a model simply show their photographs. A photograph is never presented as a 3D model.</p>
<div class="mt-5">@include('admin.showroom._nav')</div>

<form method="post" action="{{ route('admin.showroom.models.store') }}" enctype="multipart/form-data" class="grid gap-3 border border-line bg-white p-5 sm:grid-cols-[1fr_1fr_auto]">@csrf
    <div><label class="label" for="mp">Product</label><select id="mp" name="product_id" class="field" required><option value="">Choose a product…</option>@foreach($products as $p)<option value="{{ $p->id }}" @selected(old('product_id') == $p->id)>{{ $p->name }} ({{ $p->sku }})</option>@endforeach</select></div>
    <div><label class="label" for="mf">Model file (.glb)</label><input id="mf" type="file" name="model" accept=".glb,model/gltf-binary" class="field" required></div>
    <div class="flex items-end"><button class="btn-dark !px-5 !py-3">Upload</button></div>
    <p class="text-xs text-mute sm:col-span-3">Binary glTF 2.0 only, up to {{ $maxMb }} MB and {{ number_format($maxTriangles) }} triangles, self-contained (no external files), no Draco or Meshopt compression. The file is checked before it is stored; uploading again for the same product replaces the old model. See the asset guidelines document for how to export from Blender.</p>
</form>

<div class="mt-6 space-y-4">
@forelse($models as $m)
<form method="post" action="{{ route('admin.showroom.models.update', $m) }}" class="border border-line bg-white p-5">@csrf @method('PUT')
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div><h2 class="text-2xl">{{ $m->product?->name ?? 'Deleted product' }}</h2><p class="text-xs text-mute">{{ $m->original_name }} · {{ number_format($m->triangles) }} triangles · {{ round($m->size_bytes / 1048576, 2) }} MB · uploaded {{ $m->created_at->format('d M Y') }} · checksum {{ substr($m->checksum, 0, 10) }}…</p></div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($m->is_active)> Shown to visitors</label>
    </div>
    <p class="label mt-4">Hotspots (labelled points on the model)</p>
    @php $spots = old('hotspots', $m->hotspots ?? []); @endphp
    <div class="space-y-2">@for($i = 0; $i < 4; $i++)
        <div class="grid gap-2 sm:grid-cols-[1.4fr_repeat(3,1fr)]"><input name="hotspots[{{ $i }}][label]" class="field !py-2" maxlength="40" placeholder="Label, e.g. Leather upper" value="{{ $spots[$i]['label'] ?? '' }}" aria-label="Hotspot {{ $i + 1 }} label">
            @foreach(['x', 'y', 'z'] as $ax)<input name="hotspots[{{ $i }}][{{ $ax }}]" type="number" step="0.01" class="field !py-2" placeholder="{{ strtoupper($ax) }}" value="{{ $spots[$i][$ax] ?? '' }}" aria-label="Hotspot {{ $i + 1 }} {{ $ax }}">@endforeach</div>@endfor</div>
    <p class="mt-2 text-xs text-mute">Positions are in the model's own units, measured from its centre after it is scaled to fit (about −1 to +1 across its largest side). Leave a label empty to remove a hotspot. Open the model in the store to check where each one lands.</p>
    <div class="mt-4 flex gap-3"><button class="btn-dark !px-5 !py-2.5">Save</button><button form="del-{{ $m->id }}" class="text-sm text-sale underline">Delete model</button></div>
</form>
<form id="del-{{ $m->id }}" method="post" action="{{ route('admin.showroom.models.destroy', $m) }}" onsubmit="return confirm('Delete this 3D model? The product keeps its photos.')">@csrf @method('DELETE')</form>
@empty<p class="border border-line bg-white p-8 text-center text-mute">No 3D models yet. Everything in the showroom is shown with its real photographs until you add one.</p>@endforelse
</div>
@endsection
