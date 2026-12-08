<div x-data="cartDrawer()" @cart-open.window="open()" @open-cart.window="open()" @keydown.escape.window="$store.ui.cartOpen = false">
    <div x-show="$store.ui.cartOpen" x-cloak class="fixed inset-0 z-50" role="dialog" aria-modal="true" aria-label="Shopping bag"
         x-transition:enter="ov-t" x-transition:enter-start="ov-closed" x-transition:leave="ov-t" x-transition:leave-end="ov-closed">
        <div class="ov-backdrop absolute inset-0 bg-ink/40" @click="$store.ui.cartOpen = false"></div>
        <aside class="ov-panel ov-right absolute inset-y-0 right-0 flex w-full max-w-md flex-col bg-ivory shadow-2xl">
            <div class="flex items-center justify-between border-b border-line px-6 py-4">
                <h2 class="text-2xl">Your bag</h2>
                <button @click="$store.ui.cartOpen = false" class="p-2" aria-label="Close bag"><svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
            </div>
            <div class="flex-1 overflow-y-auto transition-opacity duration-200" :class="{ 'opacity-60': loading, 'is-fresh': fresh }" :aria-busy="loading" x-html="html || skeleton"></div>
        </aside>
    </div>
</div>
