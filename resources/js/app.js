import Alpine from 'alpinejs';
import { track } from './analytics';

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content;

window.zaari = {
    track,
    async post(url, data = {}) {
        const res = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(data),
            credentials: 'same-origin',
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) throw Object.assign(new Error(json.message || 'Something went wrong'), { status: res.status, json });
        // shop events that follow from a server-confirmed action (never fired for a failed request)
        try {
            if (url === '/wishlist/toggle' && json.active) window.zaari.track?.('add_to_wishlist', { items: [{ item_id: String(data.product_id) }] });
            else if (url === '/cart/remove') window.zaari.track?.('remove_from_cart', {});
        } catch (e) {}
        return json;
    },
    money: (n) => 'Rs. ' + Number(n).toLocaleString('en-PK'),
};

Alpine.store('ui', {
    cartOpen: false,
    searchOpen: false,
    menuOpen: false,
    cartCount: Number(document.body.dataset.cartCount || 0),
    toast: '',
    toastTimer: null,
    notify(msg) {
        this.toast = msg;
        clearTimeout(this.toastTimer);
        this.toastTimer = setTimeout(() => (this.toast = ''), 3500);
    },
});

Alpine.data('cartDrawer', () => ({
    loading: false,
    html: '',
    fresh: false, // true only while the drawer opens, so lines stagger in once and not on every quantity change
    skeleton: '<div class="space-y-5 p-6" role="status" aria-label="Loading your bag">' + '<div class="flex gap-4"><div class="shimmer h-24 w-20"></div><div class="flex-1 space-y-2 pt-1"><div class="shimmer h-3 w-3/4"></div><div class="shimmer h-3 w-1/3"></div><div class="shimmer h-3 w-1/4"></div></div></div>'.repeat(2) + '</div>',
    async open() {
        Alpine.store('ui').cartOpen = true;
        this.fresh = true;
        await this.load();
        setTimeout(() => (this.fresh = false), 900);
    },
    async load() {
        try {
            const r = await fetch('/cart/drawer', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!r.ok) throw new Error('Could not load your bag. Please try again.');
            this.html = await r.text();
        } catch (e) {
            Alpine.store('ui').notify(e.message);
        }
    },
    async act(url, data) {
        this.loading = true;
        try {
            const j = await window.zaari.post(url, data);
            Alpine.store('ui').cartCount = j.count;
            await this.load();
        } catch (e) {
            Alpine.store('ui').notify(e.message);
        } finally {
            this.loading = false;
        }
    },
}));

Alpine.data('buybox', (cfg) => ({
    variants: cfg.variants,
    colors: cfg.colors,
    color: cfg.colors.length ? cfg.colors[0].id : null,
    size: null,
    qty: 1,
    busy: false,
    done: false,     // true briefly after the server confirmed the add
    needSize: false, // true while we are asking for a size
    notifyEmail: '',
    notified: false,
    init() { this.$nextTick(() => this.$dispatch('color-change', { id: this.color })); },
    get sizes() {
        const seen = new Map();
        this.variants.filter((v) => this.color === null || v.color_id === this.color).forEach((v) => seen.set(v.size, v));
        return [...seen.values()].sort((a, b) => a.size_pos - b.size_pos);
    },
    get variant() {
        return this.variants.find((v) => v.size === this.size && (this.color === null || v.color_id === this.color));
    },
    get price() { return this.variant ? this.variant.price : cfg.price; },
    get original() { return this.variant ? this.variant.original : cfg.original; },
    pickColor(id) {
        this.color = id;
        if (!this.sizes.find((s) => s.size === this.size && s.stock > 0)) this.size = null;
        this.$dispatch('color-change', { id });
    },
    async add(buyNow = false) {
        if (!this.variant) {
            this.needSize = false;
            this.$nextTick(() => (this.needSize = true));
            this.$refs.sizes?.scrollIntoView({ block: 'center', behavior: 'smooth' });
            return;
        }
        if (this.busy) return;
        this.busy = true;
        try {
            // Everything below runs only after the server accepted the item.
            const j = await window.zaari.post('/cart/add', { variant_id: this.variant.id, quantity: this.qty });
            Alpine.store('ui').cartCount = j.count;
            if (cfg.item) window.zaari.track?.('add_to_cart', { value: this.price * this.qty, items: [{ ...cfg.item, item_variant: this.variant.size, price: this.price, quantity: this.qty }] });
            if (buyNow) { window.location = '/checkout'; return; }
            this.done = true;
            setTimeout(() => (this.done = false), 1800);
            const scope = this.$root.closest('[data-product]') || document;
            const from = scope.querySelector('[data-gallery-main]');
            const flies = from && window.innerWidth >= 1024 && window.matchMedia('(hover: hover) and (pointer: fine)').matches && !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            window.dispatchEvent(new CustomEvent('zaari:added', { detail: { image: from?.currentSrc || from?.src, from } }));
            window.dispatchEvent(new CustomEvent('quickview-close'));
            setTimeout(() => window.dispatchEvent(new CustomEvent('open-cart')), flies ? 520 : 0);
        } catch (e) {
            Alpine.store('ui').notify(e.message);
        } finally { this.busy = false; }
    },
    async notifyMe() {
        if (!this.variant) return;
        try {
            await window.zaari.post('/back-in-stock', { variant_id: this.variant.id, email: this.notifyEmail });
            this.notified = true;
        } catch (e) { Alpine.store('ui').notify(e.json?.message || e.message); }
    },
}));

Alpine.data('wishlistBtn', (productId, initial) => ({
    on: initial,
    busy: false,
    async toggle() {
        if (this.busy) return;
        this.busy = true;
        try {
            // The heart only changes once the server has saved or removed the item.
            const j = await window.zaari.post('/wishlist/toggle', { product_id: productId });
            this.on = j.active;
            Alpine.store('ui').notify(j.active ? 'Saved to wishlist' : 'Removed from wishlist');
        } catch (e) {
            if (e.status === 401) window.location = '/login';
            else Alpine.store('ui').notify(e.message);
        } finally { this.busy = false; }
    },
}));

Alpine.data('searchBox', () => ({
    q: '',
    results: [],
    popular: [],
    loading: false,
    timer: null,
    async init() {
        try { this.popular = (await (await fetch('/search/suggest')).json()).popular || []; } catch (e) {}
    },
    type() {
        clearTimeout(this.timer);
        if (this.q.trim().length < 2) { this.results = []; return; }
        this.timer = setTimeout(async () => {
            this.loading = true;
            try {
                const r = await fetch('/search/suggest?q=' + encodeURIComponent(this.q));
                this.results = (await r.json()).results || [];
            } catch (e) { this.results = []; }
            this.loading = false;
        }, 200);
    },
}));

import './components';
import './lead-popup';
import './motion';

window.Alpine = Alpine;
Alpine.start();
