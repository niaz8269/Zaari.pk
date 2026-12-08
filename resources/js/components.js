import Alpine from 'alpinejs';

/** Hero carousel */
Alpine.data('heroSlider', (count) => ({
    i: 0,
    count,
    timer: null,
    init() { this.resume(); },
    // Slow, and never while the visitor is reading, the tab is hidden or reduced motion is on.
    resume() {
        clearInterval(this.timer);
        if (this.count < 2 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        this.timer = setInterval(() => { if (!document.hidden) this.next(); }, 7000);
    },
    pause() { clearInterval(this.timer); },
    next() { this.i = (this.i + 1) % this.count; },
    go(n) { this.i = n; this.resume(); },
    destroy() { clearInterval(this.timer); },
}));

/** Horizontal snap slider with previous / next controls. Never auto-plays. */
Alpine.data('slider', () => ({
    atStart: true,
    atEnd: false,
    canScroll: false,
    init() {
        this.$nextTick(() => this.sync());
        this._r = () => this.sync();
        window.addEventListener('resize', this._r, { passive: true });
    },
    destroy() { window.removeEventListener('resize', this._r); },
    sync() {
        const t = this.$refs.track;
        if (!t) return;
        this.canScroll = t.scrollWidth > t.clientWidth + 4;
        this.atStart = t.scrollLeft < 4;
        this.atEnd = t.scrollLeft + t.clientWidth > t.scrollWidth - 4;
    },
    move(dir) {
        const t = this.$refs.track;
        const step = (t.firstElementChild?.offsetWidth || t.clientWidth) + 16;
        t.scrollBy({ left: dir * step, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    },
}));

/** Free-shipping progress in the cart */
Alpine.data('shipProgress', () => ({
    pct(subtotal, freeOver) {
        if (!freeOver) return 0;
        return Math.min(100, Math.round((subtotal / freeOver) * 100));
    },
}));

/** Product gallery: colour-aware image list, swipe, hover zoom and lightbox */
Alpine.data('gallery', (images) => ({
    all: images || [],
    color: null,
    i: 0,
    zoom: false,
    zx: 50,
    zy: 50,
    lightbox: false,
    touchX: null,
    init() {
        this.$watch('i', () => this.swap());
        this.$watch('color', () => this.swap());
        this.$watch('lightbox', (open) => { document.documentElement.style.overflow = open ? 'hidden' : ''; });
    },
    // Restart the short cross-fade each time the visible image changes.
    swap() {
        const el = this.$refs.main;
        if (!el) return;
        el.classList.remove('is-swapping');
        void el.offsetWidth;
        el.classList.add('is-swapping');
    },
    get list() {
        if (this.color === null) return this.all;
        const own = this.all.filter((im) => im.color_id === this.color || im.color_id === null);
        return own.some((im) => im.color_id === this.color) ? own : this.all;
    },
    setColor(id) { this.color = id; this.i = 0; },
    go(n) { if (n >= 0 && n < this.list.length) this.i = n; },
    next() { if (this.list.length) this.go((this.i + 1) % this.list.length); },
    prev() { if (this.list.length) this.go((this.i - 1 + this.list.length) % this.list.length); },
    ts(e) { this.touchX = e.touches[0].clientX; this.touchY = e.touches[0].clientY; this.swiped = false; },
    te(e) {
        if (this.touchX === null) return;
        const dx = e.changedTouches[0].clientX - this.touchX;
        const dy = e.changedTouches[0].clientY - this.touchY;
        // horizontal intent only, so vertical page scrolling is never hijacked
        if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy) * 1.4) { dx < 0 ? this.next() : this.prev(); this.swiped = true; }
        this.touchX = null;
    },
    openLightbox() { if (this.swiped) { this.swiped = false; return; } this.lightbox = true; },
}));

/** Newsletter sign-up (footer and homepage) */
Alpine.data('newsletterForm', (source) => ({
    email: '',
    consent: source === 'footer',
    busy: false,
    msg: '',
    ok: false,
    async submit() {
        this.busy = true;
        this.msg = '';
        try {
            const j = await window.zaari.post('/newsletter', { email: this.email, consent: this.consent, source });
            this.ok = true;
            this.msg = j.message || 'Thank you for subscribing.';
            this.email = '';
        } catch (e) {
            this.ok = false;
            const errs = e.json?.errors;
            this.msg = errs ? (errs.consent ? 'Please tick the box to agree.' : Object.values(errs)[0][0]) : e.message;
        } finally { this.busy = false; }
    },
}));

/** Sticky mobile buy bar visibility */
Alpine.data('stickyBar', () => ({
    show: false,
    init() {
        // Appears once the real Add to bag button is above the viewport. Position is measured on
        // scroll (not with an observer) so anchor jumps and restored scroll positions are handled too.
        const target = document.querySelector('main [data-buy-anchor]');
        if (!target) return;
        let queued = false;
        const check = () => { queued = false; this.show = target.getBoundingClientRect().bottom < 0; };
        this._on = () => { if (!queued) { queued = true; setTimeout(check, 90); } };
        window.addEventListener('scroll', this._on, { passive: true });
        window.addEventListener('pageshow', this._on);
        check();
    },
    destroy() { window.removeEventListener('scroll', this._on); window.removeEventListener('pageshow', this._on); },
}));

/** Product card: hovering (or swiping on touch) browses the product's other angles. */
Alpine.data('cardViews', (count) => ({
    v: 0,
    count,
    active: false,
    timer: null,
    loaded: false,
    // Extra angles are only downloaded once someone shows interest in this card.
    load() {
        if (this.loaded) return;
        this.loaded = true;
        this.$el.querySelectorAll('img[data-src]').forEach((img) => { img.src = img.dataset.src; });
    },
    show(n) {
        const img = this.$el.querySelectorAll('.card-view')[n];
        // never fade to an image that has not arrived yet
        if (n === 0 || (img && img.complete && img.naturalWidth)) this.v = n;
        else if (img) img.addEventListener('load', () => { if (this.active) this.v = n; }, { once: true });
    },
    enter() {
        if (this.count < 2 || !window.matchMedia('(hover: hover)').matches) return;
        this.load();
        this.active = true;
        this.show(1);
        clearInterval(this.timer);
        if (this.count > 2 && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            this.timer = setInterval(() => this.show((this.v + 1) % this.count), 1300);
        }
    },
    leave() { clearInterval(this.timer); this.active = false; this.v = 0; },
    ts(e) { this.x = e.touches[0].clientX; this.y = e.touches[0].clientY; this.load(); },
    te(e) {
        if (this.count < 2 || this.x == null) return;
        const dx = e.changedTouches[0].clientX - this.x, dy = e.changedTouches[0].clientY - this.y;
        this.x = null;
        if (Math.abs(dx) < 40 || Math.abs(dx) < Math.abs(dy) * 1.4) return;
        e.preventDefault(); // a swipe browses angles, it does not open the product
        this.active = true;
        this.show((this.v + (dx < 0 ? 1 : -1) + this.count) % this.count);
    },
    destroy() { clearInterval(this.timer); },
}));
