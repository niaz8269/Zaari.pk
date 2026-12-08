/**
 * ZAARI motion utilities. One small module instead of an animation library:
 * the site is server-rendered Blade + Alpine, so CSS transitions plus a few
 * observers cover everything (see ZAARI_MOTION_DESIGN_SYSTEM.md).
 *
 * Declarative hooks:
 *   data-reveal="up|left|right|scale|mask"   reveal when scrolled into view
 *   data-stagger                             children reveal one after another
 *   data-split                               headline words rise out of a mask
 *   data-parallax="0.12"                     depth parallax (desktop pointers only)
 *   data-tilt="4"                            3D tilt toward the pointer (desktop only)
 *   data-flash                               brief gold flash when its text changes
 *
 * Progressive enhancement: the `motion` class is only put on <html> when JS runs
 * and the visitor has not asked for reduced motion. Without it nothing is hidden.
 */
const mqReduce = window.matchMedia('(prefers-reduced-motion: reduce)');
const finePointer = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
const reduce = () => mqReduce.matches;
const root = document.documentElement;
const cleanups = [];

/* ---------- Reveal + split ---------- */
let io;
function splitWords(el) {
    if (el.dataset.splitDone) return;
    const text = el.textContent.trim();
    el.setAttribute('aria-label', text);
    el.textContent = '';
    text.split(/\s+/).forEach((word, i) => {
        const w = document.createElement('span');
        w.className = 'split-w';
        w.setAttribute('aria-hidden', 'true');
        const inner = document.createElement('span');
        inner.className = 'split-i';
        inner.style.setProperty('--i', i);
        inner.textContent = word;
        w.appendChild(inner);
        el.appendChild(w);
        el.appendChild(document.createTextNode(' '));
    });
    el.dataset.splitDone = '1';
    el.classList.add('split-ready');
}

function observeReveals(scope = document) {
    if (reduce() || !('IntersectionObserver' in window)) return;
    io ||= new IntersectionObserver((entries) => {
        entries.forEach((e) => {
            if (!e.isIntersecting) return;
            e.target.classList.add('is-in');
            io.unobserve(e.target);
        });
    }, { rootMargin: '0px 0px -6% 0px', threshold: 0.01 });

    // Product grids without an explicit hook still stagger. Page titles are left alone on purpose:
    // on bag, checkout, account and tracking pages the heading is information, not a moment.
    scope.querySelectorAll('main .grid:not([data-stagger])').forEach((g) => { if (g.children.length > 1 && [...g.children].every((c) => c.matches('article'))) g.setAttribute('data-stagger', ''); });

    scope.querySelectorAll('[data-stagger]').forEach((group) => {
        [...group.children].forEach((child, i) => {
            if (child.hasAttribute('data-reveal')) return;
            child.setAttribute('data-reveal', group.dataset.stagger || 'up');
            // stagger per visual row so long grids do not wait forever
            const cols = Math.max(1, Math.round(group.clientWidth / Math.max(1, child.clientWidth)));
            child.style.setProperty('--d', (i % cols) * 80 + 'ms');
        });
    });
    scope.querySelectorAll('[data-split]').forEach((el) => {
        splitWords(el);
        if (!el.hasAttribute('data-reveal') && !el.closest('[data-reveal]')) io.observe(el);
    });
    scope.querySelectorAll('[data-reveal]:not(.is-in)').forEach((el) => io.observe(el));
}

// Safety net: reveal anything already at or above the fold even if the observer is late
// (anchor jumps, restored scroll position, background tabs). Timer-based on purpose.
function sweep() {
    if (reduce()) return;
    const vh = window.innerHeight;
    document.querySelectorAll('.motion [data-reveal]:not(.is-in), .motion [data-split]:not(.is-in)').forEach((el) => {
        const r = el.getBoundingClientRect();
        if ((r.width || r.height) && r.top < vh * 0.94) { el.classList.add('is-in'); io?.unobserve(el); }
    });
}

/* ---------- Dialogs: move focus in, keep Tab inside, give focus back ---------- */
function dialogs() {
    const sel = '[aria-modal="true"]';
    const open = (el) => el.style.display !== 'none' && !el.hasAttribute('x-cloak');
    const state = new WeakMap();
    const mo = new MutationObserver((muts) => muts.forEach(({ target: el }) => {
        const was = state.get(el)?.open || false, now = open(el);
        if (was === now) return;
        if (now) {
            state.set(el, { open: true, prev: document.activeElement });
            setTimeout(() => { if (open(el) && !el.contains(document.activeElement)) el.querySelector('input:not([type="hidden"]), button, a[href]')?.focus({ preventScroll: true }); }, 80);
        } else {
            const prev = state.get(el)?.prev;
            state.set(el, { open: false });
            if (prev && document.contains(prev) && (document.activeElement === document.body || el.contains(document.activeElement))) prev.focus({ preventScroll: true });
        }
    }));
    document.querySelectorAll(sel).forEach((el) => mo.observe(el, { attributes: true, attributeFilter: ['style', 'x-cloak'] }));
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Tab') return;
        const top = [...document.querySelectorAll(sel)].filter(open).pop();
        if (!top) return;
        const f = [...top.querySelectorAll('a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), select, textarea, [tabindex]:not([tabindex="-1"])')].filter((n) => n.offsetParent !== null);
        if (!f.length) return;
        const first = f[0], last = f[f.length - 1], a = document.activeElement;
        if (!top.contains(a)) { e.preventDefault(); first.focus(); }
        else if (e.shiftKey && a === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && a === last) { e.preventDefault(); first.focus(); }
    });
}

/* ---------- Lazy image fade ---------- */
function fadeImages(scope = document) {
    if (reduce()) return;
    scope.querySelectorAll('img[loading="lazy"]:not(.img-fade)').forEach((img) => {
        if (img.complete && img.naturalWidth) return;
        img.classList.add('img-fade');
        const done = () => img.classList.add('is-loaded');
        img.addEventListener('load', done, { once: true });
        img.addEventListener('error', done, { once: true });
    });
}

/* ---------- Parallax (desktop, in-view only, one rAF loop) ---------- */
function parallax() {
    if (reduce() || !finePointer) return;
    const items = [...document.querySelectorAll('[data-parallax]')].map((el) => ({ el, speed: parseFloat(el.dataset.parallax) || 0.1, on: false }));
    if (!items.length) return;
    const vis = new IntersectionObserver((es) => es.forEach((e) => { const it = items.find((i) => i.el === e.target); if (it) it.on = e.isIntersecting; }), { rootMargin: '10% 0px' });
    items.forEach((i) => vis.observe(i.el));
    let ticking = false;
    const update = () => {
        ticking = false;
        const vh = window.innerHeight;
        items.forEach(({ el, speed, on }) => {
            if (!on) return;
            const r = el.parentElement.getBoundingClientRect();
            const offset = (r.top + r.height / 2 - vh / 2) * -speed;
            el.style.translate = `0 ${offset.toFixed(1)}px`;
        });
    };
    const onScroll = () => { if (!ticking && !document.hidden) { ticking = true; requestAnimationFrame(update); } };
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll, { passive: true });
    cleanups.push(() => { window.removeEventListener('scroll', onScroll); window.removeEventListener('resize', onScroll); vis.disconnect(); });
    requestAnimationFrame(() => { items.forEach((i) => (i.on = true)); update(); });
}

/* ---------- Tilt (desktop only, delegated, rAF-throttled) ---------- */
function tilt() {
    if (reduce() || !finePointer) return;
    let frame = 0, current = null;
    const reset = (el) => {
        const target = el.querySelector('.card-media') || el;
        target.classList.remove('tilt');
        target.style.setProperty('--rx', '0deg');
        target.style.setProperty('--ry', '0deg');
    };
    const move = (e) => {
        const el = e.target.closest?.('[data-tilt]');
        if (current && current !== el) reset(current);
        current = el;
        if (!el || frame) return;
        frame = requestAnimationFrame(() => {
            frame = 0;
            const max = parseFloat(el.dataset.tilt) || 4;
            const r = el.getBoundingClientRect();
            const x = (e.clientX - r.left) / r.width - 0.5;
            const y = (e.clientY - r.top) / r.height - 0.5;
            const target = el.querySelector('.card-media') || el;
            target.classList.add('tilt');
            target.style.setProperty('--ry', (x * max * 2).toFixed(2) + 'deg');
            target.style.setProperty('--rx', (-y * max * 2).toFixed(2) + 'deg');
        });
    };
    const leave = () => { if (current) { reset(current); current = null; } };
    document.addEventListener('pointermove', move, { passive: true });
    document.documentElement.addEventListener('pointerleave', leave);
    cleanups.push(() => { document.removeEventListener('pointermove', move); document.documentElement.removeEventListener('pointerleave', leave); });
}

/* ---------- Header: shadow on scroll, bag-count bump ---------- */
function header() {
    const el = document.querySelector('header.sticky');
    if (el) {
        const onScroll = () => el.classList.toggle('is-scrolled', window.scrollY > 8);
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });
    }
    const badge = document.querySelector('[data-cart-badge]');
    if (badge) {
        new MutationObserver(() => {
            badge.classList.remove('bump');
            void badge.offsetWidth;
            badge.classList.add('bump');
        }).observe(badge, { childList: true, characterData: true, subtree: true });
    }
}

/* ---------- Value flash (subtotals, counts) ---------- */
function flashValues() {
    const mo = new MutationObserver((muts) => {
        muts.forEach((m) => {
            const el = (m.target.nodeType === 1 ? m.target : m.target.parentElement)?.closest?.('[data-flash]');
            if (!el) return;
            el.classList.remove('value-flash');
            void el.offsetWidth;
            el.classList.add('value-flash');
        });
    });
    document.querySelectorAll('[data-flash]').forEach((el) => mo.observe(el, { childList: true, characterData: true, subtree: true }));
}

/* ---------- Fly to bag (desktop only, after the server confirmed the add) ---------- */
window.addEventListener('zaari:added', (e) => {
    const src = e.detail?.image;
    const bag = document.querySelector('[aria-label="Open bag"]');
    const from = e.detail?.from;
    if (reduce() || !finePointer || window.innerWidth < 1024 || !src || !bag || !from || !from.getBoundingClientRect) return;
    const a = from.getBoundingClientRect();
    const b = bag.getBoundingClientRect();
    if (!a.width) return;
    const img = document.createElement('img');
    img.src = src; img.alt = ''; img.className = 'fly-img';
    const w = Math.min(a.width, 220), h = w * 1.25;
    Object.assign(img.style, { left: a.left + (a.width - w) / 2 + 'px', top: Math.max(8, a.top) + 'px', width: w + 'px', height: h + 'px' });
    document.body.appendChild(img);
    const dx = b.left + b.width / 2 - (a.left + a.width / 2);
    const dy = b.top + b.height / 2 - (Math.max(8, a.top) + h / 2);
    img.animate([
        { transform: 'translate3d(0,0,0) scale(1)', opacity: 1 },
        { transform: `translate3d(${dx * 0.55}px, ${dy * 0.9 - 40}px, 0) scale(.45)`, opacity: 0.95, offset: 0.6 },
        { transform: `translate3d(${dx}px, ${dy}px, 0) scale(.08)`, opacity: 0.2 },
    ], { duration: 720, easing: 'cubic-bezier(.65,0,.35,1)' }).finished.finally(() => img.remove());
});

/* ---------- Navigation progress + shared product image ---------- */
function navigation() {
    const bar = document.getElementById('nav-progress');
    const start = () => bar && bar.classList.add('is-on');
    const stop = () => bar && bar.classList.remove('is-on');
    document.addEventListener('click', (e) => {
        const a = e.target.closest?.('a[href]');
        if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || a.target === '_blank' || a.hasAttribute('download')) return;
        const url = new URL(a.href, location.href);
        if (url.origin !== location.origin || (url.pathname === location.pathname && url.search === location.search)) return;
        // shared-element transition: the clicked card image morphs into the product gallery
        const cardImg = a.closest('article')?.querySelector('.card-media img');
        if (cardImg && url.pathname.startsWith('/product/') && !reduce()) {
            // a view-transition-name must be unique on the page, so hand it over from the gallery
            document.querySelectorAll('[data-gallery-main]').forEach((n) => (n.style.viewTransitionName = 'none'));
            cardImg.style.viewTransitionName = 'product-hero';
        }
        start();
    });
    document.addEventListener('submit', (e) => { if (!e.defaultPrevented && e.target.method?.toLowerCase() === 'get') start(); });
    window.addEventListener('pageshow', () => { stop(); document.querySelectorAll('.card-media img, [data-gallery-main]').forEach((n) => (n.style.viewTransitionName = '')); });
}

/* ---------- Submit feedback for classic (non-AJAX) forms ---------- */
function forms() {
    document.addEventListener('submit', (e) => {
        if (e.defaultPrevented) return;
        const form = e.target;
        const btn = e.submitter || form.querySelector('button[type="submit"], button:not([type])');
        if (!btn || btn.tagName !== 'BUTTON' || form.dataset.noBusy !== undefined || form.method?.toLowerCase() === 'get') return;
        // defer so the button's own name/value still gets submitted
        setTimeout(() => {
            btn.setAttribute('aria-busy', 'true');
            btn.style.minWidth = btn.offsetWidth + 'px';
            btn.dataset.label = btn.innerHTML;
            btn.innerHTML = '<span class="spinner" aria-hidden="true"></span><span class="sr-only">Please wait</span>';
            btn.disabled = true;
        }, 0);
    });
    window.addEventListener('pageshow', (e) => {
        if (!e.persisted) return;
        document.querySelectorAll('button[aria-busy="true"]').forEach((b) => { b.disabled = false; b.removeAttribute('aria-busy'); if (b.dataset.label) b.innerHTML = b.dataset.label; });
    });
}

/* ---------- Pause continuous motion when the tab is hidden ---------- */
document.addEventListener('visibilitychange', () => root.classList.toggle('is-paused', document.hidden));

function setup() {
    if (!reduce()) root.classList.add('motion');
    header();
    flashValues();
    navigation();
    forms();
    fadeImages();
    observeReveals();
    dialogs();
    let sweepTimer;
    window.addEventListener('scroll', () => { clearTimeout(sweepTimer); sweepTimer = setTimeout(sweep, 140); }, { passive: true });
    window.addEventListener('pageshow', () => setTimeout(sweep, 250));
    parallax();
    tilt();
}

// If the visitor switches reduced motion on mid-session, stop everything immediately.
mqReduce.addEventListener?.('change', () => {
    if (!reduce()) return;
    root.classList.remove('motion');
    cleanups.splice(0).forEach((fn) => fn());
    document.querySelectorAll('[data-parallax]').forEach((el) => (el.style.translate = ''));
});

// Content injected later (cart drawer, quick view) gets the same treatment.
window.zaariMotion = { refresh: (scope) => { fadeImages(scope); observeReveals(scope); } };

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', setup);
else setup();
