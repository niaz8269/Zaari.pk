import Alpine from 'alpinejs';

const DAY = 86400000;
const store = {
    get: (k) => { try { return localStorage.getItem(k); } catch (e) { return null; } },
    set: (k, v) => { try { localStorage.setItem(k, v); } catch (e) {} },
};
const setCookie = (name, days) => { document.cookie = `${name}=1; max-age=${days * 86400}; path=/; SameSite=Lax${location.protocol === 'https:' ? '; Secure' : ''}`; };

Alpine.data('leadPopup', (cfg) => ({
    open: false, step: 1, busy: false, done: false, errors: {}, message: '',
    f: { name: '', country: 'PK', phone: '', gender: '', size_uk: '', categories: [], brands: [], budget_band: '', contact_consent: false, marketing_consent: false, website: '' },

    init() {
        // Never during a session that already saw it, after a dismissal in the last N days, or after joining.
        try { if (sessionStorage.getItem('zl_shown')) return; } catch (e) {}
        if (store.get('zl_done')) return;
        const dismissed = Number(store.get('zl_dismissed') || 0);
        if (dismissed && Date.now() - dismissed < cfg.dismissDays * DAY) return;
        this.tries = 0;
        setTimeout(() => this.tryOpen(), cfg.delay);
    },

    // Do not interrupt someone typing in another form, or with a drawer/search/menu open.
    busyElsewhere() {
        const a = document.activeElement;
        const typing = a && a !== document.body && ['INPUT', 'TEXTAREA', 'SELECT'].includes(a.tagName) && !this.$root.contains(a);
        const ui = Alpine.store('ui');
        return typing || ui.cartOpen || ui.searchOpen || ui.menuOpen || document.body.classList.contains('overflow-hidden');
    },
    tryOpen() {
        if (this.busyElsewhere()) { if (++this.tries < 6) setTimeout(() => this.tryOpen(), 2500); return; }
        try { sessionStorage.setItem('zl_shown', '1'); } catch (e) {}
        this.open = true;
        document.body.classList.add('overflow-hidden');
        this.$nextTick(() => this.$refs.first?.focus());
    },
    close() {
        if (!this.open) return;
        this.open = false;
        document.body.classList.remove('overflow-hidden');
        if (!this.done) { store.set('zl_dismissed', String(Date.now())); setCookie('zaari_lead_x', cfg.dismissDays); }
    },
    toggle(list, v) { const i = this.f[list].indexOf(v); i < 0 ? this.f[list].push(v) : this.f[list].splice(i, 1); },
    has(list, v) { return this.f[list].includes(v); },

    next() {
        this.errors = {};
        if (this.f.name.trim().length < 2) this.errors.name = ['Please enter your name.'];
        if (this.f.phone.replace(/\D/g, '').length < 7) this.errors.phone = ['Please enter your WhatsApp number.'];
        if (!this.f.size_uk) this.errors.size_uk = ['Please choose your usual shoe size.'];
        if (Object.keys(this.errors).length) return;
        this.step = 2;
        this.$nextTick(() => this.$refs.panel?.scrollTo({ top: 0 }));
    },

    async submit() {
        if (this.busy) return;
        if (!this.f.contact_consent) { this.errors = { contact_consent: ['Please tick the box so we can reply to you about your enquiry.'] }; return; }
        this.busy = true; this.errors = {}; this.message = '';
        const q = new URLSearchParams(location.search);
        try {
            await window.zaari.post('/leads', {
                ...this.f, ft: cfg.ft, landing_page: location.pathname,
                utm_source: q.get('utm_source') || '', utm_medium: q.get('utm_medium') || '', utm_campaign: q.get('utm_campaign') || '',
            });
            this.done = true;
            store.set('zl_done', '1'); setCookie('zaari_lead', 365);
            setTimeout(() => this.close(), 4500);
        } catch (e) {
            this.errors = e.json?.errors || {};
            this.message = e.status === 422 ? 'Please check the highlighted fields.' : e.message;
            if (this.errors.name || this.errors.phone || this.errors.size_uk) this.step = 1;
        } finally { this.busy = false; }
    },
}));
