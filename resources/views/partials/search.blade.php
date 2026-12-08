<div x-data="searchBox()" x-show="$store.ui.searchOpen" x-cloak class="fixed inset-0 z-50" role="dialog" aria-modal="true" aria-label="Search"
     @keydown.escape.window="$store.ui.searchOpen = false" x-effect="if ($store.ui.searchOpen) $nextTick(() => $refs.q.focus())"
     x-transition:enter="ov-t" x-transition:enter-start="ov-closed" x-transition:leave="ov-t" x-transition:leave-end="ov-closed">
    <div class="ov-backdrop absolute inset-0 bg-ink/40" @click="$store.ui.searchOpen = false"></div>
    <div class="ov-panel ov-top relative max-h-[100dvh] overflow-y-auto bg-ivory shadow-xl">
        <div class="container-z py-6">
            <form action="{{ route('search') }}" method="get" class="flex items-center gap-4 border-b border-ink pb-3">
                <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input x-ref="q" x-model="q" @input="type()" name="q" type="search" autocomplete="off" placeholder="Search shoes, categories or SKU"
                       class="w-full bg-transparent text-lg outline-none placeholder:text-mute" aria-label="Search products">
                <button type="button" @click="$store.ui.searchOpen = false" class="text-xs uppercase tracking-widest text-mute">Close</button>
            </form>

            <div class="min-h-24 py-6">
                <div x-show="loading && !results.length" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4" role="status" aria-label="Searching">@foreach([1,2,3,4] as $sk)<div class="flex items-center gap-3"><div class="shimmer h-16 w-16"></div><div class="flex-1 space-y-2"><div class="shimmer h-3 w-3/4"></div><div class="shimmer h-3 w-1/3"></div></div></div>@endforeach</div>
                <template x-if="results.length">
                    <ul class="search-results grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <template x-for="r in results" :key="r.url">
                            <li><a :href="r.url" class="flex items-center gap-3">
                                <span class="block h-16 w-16 shrink-0 overflow-hidden bg-white"><img :src="r.image" :alt="r.name" class="h-full w-full object-cover"></span>
                                <span><span class="block text-sm" x-text="r.name"></span><span class="block text-xs text-mute" x-text="r.category"></span><span class="block text-sm font-medium" x-text="r.price"></span></span>
                            </a></li>
                        </template>
                    </ul>
                </template>
                <p x-show="q.trim().length >= 2 && !results.length && !loading" class="text-sm text-mute">No matches for “<span x-text="q"></span>”. Try a different word, or browse <a class="underline" href="{{ route('shop') }}">all shoes</a>.</p>
                <div x-show="q.trim().length < 2 && popular.length">
                    <p class="eyebrow mb-3">Popular searches</p>
                    <div class="flex flex-wrap gap-2">
                        <template x-for="p in popular" :key="p"><a :href="'{{ route('search') }}?q=' + encodeURIComponent(p)" class="chip border border-line px-4 py-2 text-sm hover:border-ink" x-text="p"></a></template>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
