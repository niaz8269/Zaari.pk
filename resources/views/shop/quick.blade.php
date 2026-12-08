<div class="grid gap-6 p-6 sm:grid-cols-2 sm:p-8" data-product>
    <div class="relative aspect-[4/5] overflow-hidden bg-white" x-data="{ i: 0, imgs: @js($product->images->map(fn ($i) => \App\Support\Media::url($i->path))->all()) }">
        <img :src="imgs[i]" alt="{{ $product->name }}" data-gallery-main x-effect="i; $el.classList.remove('is-swapping'); void $el.offsetWidth; $el.classList.add('is-swapping')" class="h-full w-full object-cover">
        <template x-if="imgs.length > 1">
            <div class="absolute inset-x-0 bottom-3 flex justify-center gap-1.5">
                <template x-for="(im, n) in imgs" :key="n"><button type="button" @click="i = n" class="h-1.5 w-5" :class="i === n ? 'bg-ink' : 'bg-line'" :aria-label="'Image ' + (n + 1)"></button></template>
            </div>
        </template>
    </div>
    <div>
        <p class="eyebrow">{{ $product->brand ?: 'ZAARI' }}@if($product->category) · {{ $product->category->name }}@endif</p>
        <h2 class="mt-2 text-3xl leading-tight">{{ $product->name }}</h2>
        <p class="mt-1 text-xs text-mute">SKU {{ $product->sku }}</p>
        @if($product->short_description)<p class="mt-3 text-sm leading-6 text-charcoal">{{ \Illuminate\Support\Str::limit($product->short_description, 180) }}</p>@endif
        <div class="mt-4">@include('shop._buybox')</div>
        <a href="{{ route('product.show', $product->slug) }}" class="link-u mt-4 inline-block text-xs uppercase tracking-widest">View full details</a>
    </div>
</div>
