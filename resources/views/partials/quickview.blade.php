<div x-data="{ open: false, html: '', loading: false }"
     @quickview-close.window="open = false" @quickview.window="open = true; loading = true; html = ''; fetch($event.detail.url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(r => { if (!r.ok) throw new Error(); return r.text() }).then(t => { html = t; loading = false; $nextTick(() => window.zaariMotion?.refresh($el)) }).catch(() => { loading = false; open = false; $store.ui.notify('Could not load this product. Please try again.') })"
     @keydown.escape.window="open = false">
    <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-end justify-center p-0 md:items-center md:p-4" role="dialog" aria-modal="true" aria-label="Quick view"
         x-transition:enter="ov-t" x-transition:enter-start="ov-closed" x-transition:leave="ov-t" x-transition:leave-end="ov-closed">
        <div class="ov-backdrop absolute inset-0 bg-ink/50" @click="open = false"></div>
        <div class="ov-panel ov-sheet relative max-h-[92dvh] w-full max-w-4xl overflow-y-auto rounded-t-2xl bg-ivory shadow-2xl md:rounded-none">
            <div class="pt-3 md:hidden" aria-hidden="true"><div class="sheet-grip"></div></div>
            <button @click="open = false" class="absolute right-3 top-3 z-10 p-2" aria-label="Close quick view">✕</button>
            <div x-show="loading" class="grid gap-6 p-6 sm:grid-cols-2 sm:p-8" aria-label="Loading" role="status"><div class="shimmer aspect-[4/5]"></div><div class="space-y-4"><div class="shimmer h-4 w-1/3"></div><div class="shimmer h-9 w-4/5"></div><div class="shimmer h-4 w-full"></div><div class="shimmer h-4 w-2/3"></div><div class="shimmer mt-6 h-12 w-full"></div></div></div>
            <div x-html="html"></div>
        </div>
    </div>
</div>
