@extends('admin.layout')
@section('title', $product ? 'Edit '.$product->name : 'New product')
@section('content')
@php
    $p = $product;
    $v = fn ($k, $d = null) => old($k, $p?->{$k} ?? $d);
    $specsText = $p ? collect($p->specs ?? [])->map(fn ($val, $k) => "$k: $val")->implode("\n") : '';
    $dt = fn ($d) => $d ? $d->format('Y-m-d\TH:i') : '';
@endphp
<a href="{{ route('admin.products.index') }}" class="text-xs underline">← Products</a>
<div class="mt-2 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-4xl">{{ $p ? 'Edit product' : 'New product' }}</h1>
    @if($p)<div class="flex gap-2 text-sm">@if($p->status === 'active' && !$p->trashed())<a href="{{ route('product.show', $p->slug) }}" target="_blank" class="btn-line !py-2">View on site ↗</a>@endif
        <form method="post" action="{{ route('admin.products.destroy', $p->id) }}" onsubmit="return confirm('{{ $p->trashed() ? 'Restore' : 'Archive' }} this product?')">@csrf @method('DELETE')<button class="btn-line !py-2">{{ $p->trashed() ? 'Restore' : 'Archive' }}</button></form></div>@endif
</div>

@if($p && isset($matchCounts))@include('admin.products._interest')@endif

<form method="post" enctype="multipart/form-data" action="{{ $p ? route('admin.products.update', $p->id) : route('admin.products.store') }}" class="mt-6 grid gap-6 xl:grid-cols-[2fr_1fr] [&>*]:min-w-0">
    @csrf @if($p) @method('PUT') @endif

    <div class="space-y-6">
        <section class="space-y-4 border border-line bg-white p-6">
            <h2 class="text-2xl">Details</h2>
            <div><label class="label" for="name">Name</label><input id="name" name="name" class="field" value="{{ $v('name') }}" required></div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div><label class="label" for="sku">Product SKU</label><input id="sku" name="sku" class="field" value="{{ $v('sku') }}" required></div>
                <div><label class="label" for="slug">URL slug (auto if empty)</label><input id="slug" name="slug" class="field" value="{{ $v('slug') }}"></div>
            </div>
            <div><label class="label" for="short_description">Short description</label><textarea id="short_description" name="short_description" rows="2" class="field">{{ $v('short_description') }}</textarea></div>
            <div><label class="label" for="description">Full description (HTML allowed)</label><textarea id="description" name="description" rows="7" class="field font-mono text-xs">{{ $v('description') }}</textarea></div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div><label class="label" for="specs">Specs (one per line, "Material: Leather")</label><textarea id="specs" name="specs" rows="4" class="field">{{ old('specs', $specsText) }}</textarea></div>
                <div><label class="label" for="fit_note">Fit note (shown on product + size guide)</label><textarea id="fit_note" name="fit_note" rows="4" class="field">{{ $v('fit_note') }}</textarea></div>
            </div>
        </section>

        <section class="space-y-4 border border-line bg-white p-6">
            <h2 class="text-2xl">Pricing (PKR)</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div><label class="label" for="price">Regular price</label><input id="price" type="number" min="0" name="price" class="field" value="{{ $v('price') }}" required></div>
                <div><label class="label" for="sale_price">Sale price</label><input id="sale_price" type="number" min="0" name="sale_price" class="field" value="{{ $v('sale_price') }}"></div>
                <div><label class="label" for="sale_starts_at">Sale starts</label><input id="sale_starts_at" type="datetime-local" name="sale_starts_at" class="field" value="{{ old('sale_starts_at', $dt($p?->sale_starts_at)) }}"></div>
                <div><label class="label" for="sale_ends_at">Sale ends</label><input id="sale_ends_at" type="datetime-local" name="sale_ends_at" class="field" value="{{ old('sale_ends_at', $dt($p?->sale_ends_at)) }}"></div>
            </div>
        </section>

        <section class="space-y-4 border border-line bg-white p-6">
            <h2 class="text-2xl">Images</h2>
            <p class="text-xs text-mute">Use consistent 4:5 portrait photos (min 900×1125). Tag each image with its colour so the gallery switches with the colour swatch. The lowest position number is the main image.</p>
            @if($p && $p->images->isNotEmpty())
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">
                @foreach($p->images as $img)
                <div class="border border-line p-2 text-xs">
                    <img src="{{ \App\Support\Media::url($img->path) }}" alt="" class="aspect-[4/5] w-full object-cover">
                    <input name="images[{{ $img->id }}][alt]" value="{{ $img->alt }}" class="field !mt-2 !py-1.5 !text-xs" placeholder="Alt text">
                    <div class="mt-1 flex gap-1"><input type="number" name="images[{{ $img->id }}][position]" value="{{ $img->position }}" class="field !py-1.5 !text-xs" aria-label="Position">
                        <select name="images[{{ $img->id }}][color]" class="field !py-1.5 !text-xs" aria-label="Colour"><option value="">Any</option>@foreach($colors as $c)<option value="{{ $c->id }}" @selected($img->color_value_id === $c->id)>{{ $c->value }}</option>@endforeach</select></div>
                    <label class="mt-1 flex items-center gap-1"><input type="checkbox" name="images[{{ $img->id }}][delete]" value="1"> Delete</label>
                </div>
                @endforeach
            </div>
            @endif
            <div class="grid gap-3 sm:grid-cols-[1fr_200px]">
                <div><label class="label" for="new_images">Upload images (JPG/PNG/WebP, max 6 MB each)</label><input id="new_images" type="file" name="new_images[]" multiple accept="image/*" class="field"></div>
                <div><label class="label" for="new_image_color">Colour of these images</label><select id="new_image_color" name="new_image_color" class="field"><option value="">Any / all colours</option>@foreach($colors as $c)<option value="{{ $c->id }}">{{ $c->value }}</option>@endforeach</select></div>
            </div>
            <div><label class="label" for="video_url">Video URL (optional)</label><input id="video_url" name="video_url" class="field" value="{{ $v('video_url') }}" placeholder="https://"></div>
        </section>

        <section class="space-y-4 border border-line bg-white p-6">
            <h2 class="text-2xl">Variants & stock</h2>
            <p class="text-xs text-mute">Each size/colour combination is a variant with its own SKU and stock. Changing a stock number here is recorded in the inventory history.</p>
            @if($p && $p->variants->isNotEmpty())
            <div class="overflow-x-auto"><table class="w-full text-left text-xs">
                <thead class="uppercase tracking-wider text-mute"><tr><th class="py-2">Variant</th><th>SKU</th><th>Price override</th><th>Sale override</th><th>Stock</th><th>Alert at</th><th>Active</th><th>Delete</th></tr></thead>
                <tbody>@foreach($p->variants->sortBy(fn ($x) => [$x->color, $x->option('size')?->position]) as $x)
                <tr class="border-t border-line"><td class="py-2 pr-2 whitespace-nowrap">{{ $x->label }}</td>
                    <td><input name="variants[{{ $x->id }}][sku]" value="{{ $x->sku }}" class="field !w-44 !py-1.5 !text-xs"></td>
                    <td><input type="number" name="variants[{{ $x->id }}][price]" value="{{ $x->price }}" class="field !w-24 !py-1.5 !text-xs" placeholder="—"></td>
                    <td><input type="number" name="variants[{{ $x->id }}][sale_price]" value="{{ $x->sale_price }}" class="field !w-24 !py-1.5 !text-xs" placeholder="—"></td>
                    <td><input type="number" min="0" name="variants[{{ $x->id }}][stock]" value="{{ $x->stock }}" class="field !w-20 !py-1.5 !text-xs {{ $x->stock <= 0 ? '!border-sale' : '' }}"></td>
                    <td><input type="number" min="0" name="variants[{{ $x->id }}][threshold]" value="{{ $x->low_stock_threshold }}" class="field !w-16 !py-1.5 !text-xs"></td>
                    <td><input type="checkbox" name="variants[{{ $x->id }}][active]" value="1" @checked($x->is_active)></td>
                    <td><input type="checkbox" name="variants[{{ $x->id }}][delete]" value="1"></td></tr>@endforeach</tbody></table></div>
            @endif
            <div class="border-t border-line pt-4">
                <h3 class="!font-sans text-sm font-semibold">Generate variants</h3>
                <p class="text-xs text-mute">Tick sizes (and colours); missing combinations are created with auto SKUs. Existing ones are kept.</p>
                <div class="mt-3"><p class="label">Sizes</p><div class="flex flex-wrap gap-3">@foreach($sizes as $s)<label class="flex items-center gap-1 text-sm"><input type="checkbox" name="gen_sizes[]" value="{{ $s->id }}"> {{ $s->value }}</label>@endforeach</div></div>
                <div class="mt-3"><p class="label">Colours</p><div class="flex flex-wrap gap-4">@foreach($colors as $c)<label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="gen_colors[]" value="{{ $c->id }}"><span class="h-3.5 w-3.5 rounded-full border border-line" style="background: {{ $c->hex }}"></span> {{ $c->value }}</label>@endforeach</div></div>
                <div class="mt-3 max-w-[200px]"><label class="label" for="gen_stock">Starting stock each</label><input id="gen_stock" type="number" min="0" name="gen_stock" value="0" class="field"></div>
            </div>
        </section>

        <section class="space-y-4 border border-line bg-white p-6">
            <h2 class="text-2xl">SEO</h2>
            <div><label class="label" for="meta_title">Title</label><input id="meta_title" name="meta_title" class="field" value="{{ $v('meta_title') }}" maxlength="160"></div>
            <div><label class="label" for="meta_description">Description</label><textarea id="meta_description" name="meta_description" rows="2" class="field" maxlength="320">{{ $v('meta_description') }}</textarea></div>
            @include('admin.partials.serp-preview', ['titleSel' => 'meta_title', 'descSel' => 'meta_description', 'fallbackSel' => 'name', 'slugSel' => 'slug', 'path' => '/product/'])
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="seo_noindex" value="1" class="mt-1" @checked(old('seo_noindex', $p?->seo_noindex))><span>Hide from search engines (noindex, and left out of the sitemap). Sold-out pairs are hidden automatically.</span></label>
            <div><label class="label" for="canonical_url">Canonical URL (leave empty unless this page duplicates another)</label><input id="canonical_url" name="canonical_url" type="url" class="field" maxlength="500" value="{{ $v('canonical_url') }}">@error('canonical_url')<p class="err">{{ $message }}</p>@enderror</div>
        </section>
    </div>

    <aside class="space-y-6">
        <section class="space-y-4 border border-line bg-white p-6">
            <h2 class="text-2xl">Publish</h2>
            <div><label class="label" for="status">Status</label><select id="status" name="status" class="field"><option value="draft" @selected($v('status', 'draft') === 'draft')>Draft</option><option value="active" @selected($v('status') === 'active')>Active (visible)</option></select></div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $p?->is_featured))> Featured</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_best_seller" value="1" @checked(old('is_best_seller', $p?->is_best_seller))> Best seller</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_trending" value="1" @checked(old('is_trending', $p?->is_trending))> Trending</label>
            <button class="btn-dark w-full">Save product</button>
        </section>
        <section class="space-y-4 border border-line bg-white p-6">
            <h2 class="text-2xl">Organise</h2>
            <div><label class="label" for="category_id">Category</label><select id="category_id" name="category_id" class="field"><option value="">None</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected((int) $v('category_id') === $c->id)>{{ $c->parent_id ? '— ' : '' }}{{ $c->name }}</option>@endforeach</select></div>
            <div><label class="label" for="gender">For</label><select id="gender" name="gender" class="field"><option value="">—</option>@foreach(['men', 'women', 'unisex', 'kids'] as $g)<option value="{{ $g }}" @selected($v('gender') === $g)>{{ ucfirst($g) }}</option>@endforeach</select></div>
            <div><label class="label" for="brand">Brand</label><input id="brand" name="brand" class="field" value="{{ $v('brand', 'ZAARI') }}"></div>
            <div><label class="label" for="size_guide_id">Size guide (default: category's)</label><select id="size_guide_id" name="size_guide_id" class="field"><option value="">Use category default</option>@foreach($guides as $id => $n)<option value="{{ $id }}" @selected((int) $v('size_guide_id') === $id)>{{ $n }}</option>@endforeach</select></div>
            <div><label class="label" for="badges">Badges (comma separated)</label><input id="badges" name="badges" class="field" value="{{ old('badges', implode(', ', $p?->badges ?? [])) }}" placeholder="New, Limited"></div>
            <div><p class="label">Collections</p>@foreach($collections as $id => $n)<label class="flex items-center gap-2 py-0.5 text-sm"><input type="checkbox" name="collections[]" value="{{ $id }}" @checked(in_array($id, old('collections', $p?->collections->pluck('id')->all() ?? [])))> {{ $n }}</label>@endforeach</div>
        </section>
    </aside>
</form>
@endsection
