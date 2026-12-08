import { fetchAvailability, money } from './data.js';
import { track } from './analytics.js';

/**
 * Product panel. Everything shown is the real product record from Laravel; price, sizes and availability are refreshed
 * from the live availability endpoint when the panel opens and every 30 seconds while it stays open.
 */
export function bindPanel({ root, nav, displays, availUrl, reducedMotion }) {
    const $ = (s) => root.querySelector(s);
    const panel = $('#sr-panel'), closeBtn = $('#sr-p-close'), img = $('#sr-p-img'), thumbs = $('#sr-p-thumbs'), prev = $('#sr-p-prev'), next = $('#sr-p-next'), count = $('#sr-p-count');
    const brand = $('#sr-p-brand'), name = $('#sr-p-name'), price = $('#sr-p-price'), orig = $('#sr-p-orig'), chips = $('#sr-p-chips'), colours = $('#sr-p-colours'), sizes = $('#sr-p-sizes'), status = $('#sr-p-status'), view = $('#sr-p-view'), live = $('#sr-live'), card = $('#sr-card');
    const addBtn = $('#sr-p-add'), wishBtn = $('#sr-p-wish'), msg = $('#sr-p-msg'), after = $('#sr-p-after'), bagCount = $('#sr-bag-count'), bagLink = $('#sr-bag');
    const photos = $('#sr-p-photos'), host3d = $('#sr-p-3d-host'), btn3d = $('#sr-p-3d'), bar3d = $('#sr-p-3dbar');
    let viewer = null;
    const addUrl = root.dataset.cartAddUrl, wishUrl = root.dataset.wishlistUrl, loginUrl = root.dataset.loginUrl;
    let product = null, idx = 0, timer = null, opener = null, colour = null, variant = null, busy = false;
    const cleanups = [];

    const say = (text, kind = 'info') => { msg.textContent = text; msg.className = 'mt-2 text-sm ' + (kind === 'error' ? 'text-sale' : kind === 'ok' ? 'text-ok' : 'text-ivory/80'); msg.classList.toggle('hidden', !text); };
    const setBag = (n) => {
        if (typeof n !== 'number') return;
        bagCount.textContent = n; bagCount.classList.toggle('hidden', n < 1); bagLink.setAttribute('aria-label', `Shopping bag, ${n} item(s)`);
        document.body.dataset.cartCount = n; try { window.Alpine?.store('ui') && (window.Alpine.store('ui').cartCount = n); } catch (e) {}   // keeps the normal site's bag count in step
    };
    const listen = (el, ev, fn) => { el.addEventListener(ev, fn); cleanups.push(() => el.removeEventListener(ev, fn)); };

    const chip = (text, title) => { const s = document.createElement('span'); s.className = 'inline-block border border-ivory/30 px-2 py-0.5 text-[10px] uppercase tracking-[.14em] text-ivory/85'; s.textContent = text; if (title) s.title = title; return s; };

    function showImage(i) {
        const list = product.images || [];
        if (!list.length) { img.removeAttribute('src'); img.alt = ''; count.textContent = ''; prev.classList.add('hidden'); next.classList.add('hidden'); return; }
        idx = (i + list.length) % list.length;
        img.src = list[idx].url; img.alt = list[idx].alt || product.name;
        count.textContent = list.length > 1 ? `${idx + 1} / ${list.length}` : '';
        prev.classList.toggle('hidden', list.length < 2); next.classList.toggle('hidden', list.length < 2);
        thumbs.querySelectorAll('button').forEach((b, k) => b.setAttribute('aria-current', k === idx ? 'true' : 'false'));
    }

    /* ---- full-screen photo viewer: tap to zoom, scroll/drag to move, arrows for the next photo ---- */
    const lb = $('#sr-lb'), lbImg = $('#sr-lb-img'), lbCount = $('#sr-lb-count'), lbScroll = $('#sr-lb-scroll');
    let lbZoom = 1, lbOpener = null;
    const lbOpen = () => lb && !lb.classList.contains('hidden');
    function lbApply(z) {
        lbZoom = Math.max(1, Math.min(4, z));
        lbImg.style.width = (lbZoom * 100) + '%';
        lbImg.style.maxHeight = lbZoom === 1 ? '100%' : 'none'; lbImg.style.objectFit = 'contain';
        lbImg.classList.toggle('cursor-zoom-in', lbZoom === 1); lbImg.classList.toggle('cursor-zoom-out', lbZoom > 1);
        if (lbZoom === 1) { lbScroll.scrollLeft = 0; lbScroll.scrollTop = 0; }
        else requestAnimationFrame(() => { lbScroll.scrollLeft = (lbScroll.scrollWidth - lbScroll.clientWidth) / 2; lbScroll.scrollTop = (lbScroll.scrollHeight - lbScroll.clientHeight) / 2; });
    }
    function lbShow(i) {
        const list = (product && product.images) || []; if (!list.length) return;
        const k = (i + list.length) % list.length; idx = k; showImage(k);
        lbImg.src = list[k].url; lbImg.alt = list[k].alt || product.name;
        lbCount.textContent = list.length > 1 ? `Photo ${k + 1} of ${list.length}` : ''; lbApply(1);
    }
    function lbOpenAt() { if (!lb || !product || !(product.images || []).length) return; lbOpener = document.activeElement; lb.classList.remove('hidden'); lb.classList.add('flex'); lbShow(idx); lb.querySelector('[data-lb="close"]').focus(); }
    function lbClose() { if (!lbOpen()) return; lb.classList.add('hidden'); lb.classList.remove('flex'); lbImg.removeAttribute('src'); lbOpener && lbOpener.focus && lbOpener.focus(); }
    if (lb) {
        listen($('#sr-p-enlarge'), 'click', lbOpenAt); listen(img, 'click', lbOpenAt);
        listen(lbImg, 'click', () => lbApply(lbZoom > 1 ? 1 : 2.5));
        listen(lb.querySelector('[data-lb="in"]'), 'click', () => lbApply(lbZoom + 0.75));
        listen(lb.querySelector('[data-lb="out"]'), 'click', () => lbApply(lbZoom - 0.75));
        listen(lb.querySelector('[data-lb="close"]'), 'click', lbClose);
        listen(lb.querySelector('[data-lb="prev"]'), 'click', () => lbShow(idx - 1));
        listen(lb.querySelector('[data-lb="next"]'), 'click', () => lbShow(idx + 1));
        const onKey = (e) => {
            if (!lbOpen()) return;
            if (e.key === 'Escape') { lbClose(); e.stopImmediatePropagation(); e.preventDefault(); }
            else if (e.key === 'ArrowLeft') { lbShow(idx - 1); e.stopImmediatePropagation(); }
            else if (e.key === 'ArrowRight') { lbShow(idx + 1); e.stopImmediatePropagation(); }
            else if (e.key === '+' || e.key === '=') lbApply(lbZoom + 0.75); else if (e.key === '-') lbApply(lbZoom - 0.75);
        };
        document.addEventListener('keydown', onKey, true); cleanups.push(() => document.removeEventListener('keydown', onKey, true));
        cleanups.push(lbClose);
    }

    /** Variants grouped the way a shopper thinks: pick a colour (if there is more than one), then a size. */
    const variants = () => product.sizes || [];
    const colourList = () => { const seen = new Map(); for (const v of variants()) if (v.color && !seen.has(v.color)) seen.set(v.color, v.color_hex || '#cccccc'); return [...seen]; };

    function renderDynamic() {
        const p = product, all = variants();
        price.textContent = money(p.price);
        if (p.on_sale && p.original) { orig.textContent = money(p.original); orig.classList.remove('hidden'); } else orig.classList.add('hidden');

        // colours
        const cols = colourList();
        if (cols.length && !cols.some(([n]) => n === colour)) colour = (cols.find(([n]) => all.some((v) => v.color === n && v.stock > 0)) || cols[0])[0];
        colours.innerHTML = '';
        colours.classList.toggle('hidden', cols.length < 2); colours.classList.toggle('flex', cols.length >= 2);
        if (cols.length > 1) for (const [n, hex] of cols) {
            const b = document.createElement('button'); b.type = 'button'; b.title = n; b.setAttribute('aria-label', `Colour ${n}`); b.setAttribute('aria-pressed', n === colour ? 'true' : 'false');
            b.className = 'h-7 w-7 rounded-full border-2 ' + (n === colour ? 'border-gold' : 'border-ivory/30');
            b.style.background = hex; b.addEventListener('click', () => { colour = n; variant = null; renderDynamic(); }); colours.appendChild(b);
        }

        // sizes for the chosen colour
        const shown = all.filter((v) => !cols.length || cols.length < 2 || v.color === colour);
        if (variant && !shown.some((v) => v.variant === variant && v.stock > 0)) variant = null;
        const buyable = shown.filter((v) => v.stock > 0);
        if (!variant && buyable.length === 1 && !p.sold) variant = buyable[0].variant;      // one choice left: no need to ask
        sizes.innerHTML = '';
        for (const v of shown) {
            const out = v.stock <= 0 || p.sold;
            const b = document.createElement('button'); b.type = 'button';
            b.className = 'min-w-11 border px-3 py-2 text-sm transition ' + (out ? 'cursor-not-allowed border-ivory/15 text-ivory/30 line-through' : (variant === v.variant ? 'border-gold bg-gold-deep text-white' : 'border-ivory/40 text-ivory hover:border-gold'));
            b.textContent = v.size; b.disabled = out; b.setAttribute('aria-pressed', variant === v.variant ? 'true' : 'false');
            b.setAttribute('aria-label', out ? `Size ${v.size}, sold out` : `Size ${v.size}${v.stock === 1 ? ', last one' : ''}`);
            b.addEventListener('click', () => { variant = v.variant; renderDynamic(); });
            sizes.appendChild(b);
        }
        const units = all.reduce((a, s) => a + Math.max(0, s.stock), 0);
        if (p.sold || units === 0) { status.textContent = 'Sold. This pair has found its owner.'; status.className = 'mt-3 text-sm text-sale'; }
        else if (units === 1) { status.textContent = 'One pair only. Once it is gone, it is gone.'; status.className = 'mt-3 text-sm text-gold'; }
        else { status.textContent = `In stock (${units} pairs).`; status.className = 'mt-3 text-sm text-ivory/80'; }
        // buy button: only enabled for a real, in-stock variant. The server checks stock again when it is pressed.
        const chosen = all.find((v) => v.variant === variant);
        const sold = p.sold || units === 0;
        addBtn.disabled = busy || sold || !chosen;
        addBtn.textContent = sold ? 'Sold out' : busy ? 'Adding…' : chosen ? `Add to bag · ${money(chosen.price)}` : (buyable.length ? 'Select a size' : 'Out of stock in this colour');
        wishBtn.setAttribute('aria-pressed', p.wishlisted ? 'true' : 'false');
        wishBtn.setAttribute('aria-label', p.wishlisted ? 'Remove from wishlist' : 'Save to wishlist');
        wishBtn.querySelector('svg').style.fill = p.wishlisted ? 'currentColor' : 'none';
    }

    function render() {
        const p = product;
        brand.textContent = p.brand || 'ZAARI'; name.textContent = p.name;
        chips.innerHTML = '';
        if (p.grade) chips.appendChild(chip(`Grade ${p.grade}`, p.grade_label || ''));
        if (p.preowned) chips.appendChild(chip('Pre-owned'));
        if (p.on_sale) chips.appendChild(chip('On sale'));
        thumbs.innerHTML = '';
        (p.images || []).forEach((im, k) => { const b = document.createElement('button'); b.type = 'button'; b.className = 'h-10 w-10 shrink-0 overflow-hidden border border-ivory/25 aria-[current=true]:border-gold sm:h-12 sm:w-12'; b.setAttribute('aria-label', `Photo ${k + 1} of ${p.images.length}`); const t = document.createElement('img'); t.src = im.url; t.alt = ''; t.className = 'h-full w-full object-cover'; b.appendChild(t); b.addEventListener('click', () => showImage(k)); thumbs.appendChild(b); });
        thumbs.classList.toggle('hidden', (p.images || []).length < 2);
        view.href = p.url;
        showImage(0); renderDynamic();
    }

    async function refresh() {
        if (!product) return;
        const items = await fetchAvailability(availUrl, [product.id]);
        if (!items.length || !product) return;
        displays.applyAvailability(items);
        if (typeof items[0].wishlisted === 'boolean') product.wishlisted = items[0].wishlisted;
        renderDynamic();
    }

    /* ---- the genuine 3D model, only for products that have one (never a photograph pretending to be 3D) ---- */
    function closeViewer() {
        if (viewer) { viewer.dispose(); viewer = null; }
        host3d.classList.add('hidden'); bar3d.classList.add('hidden'); bar3d.classList.remove('flex');
        btn3d.setAttribute('aria-pressed', 'false'); btn3d.querySelector('[data-label]').textContent = 'View in 3D';
        count.classList.remove('hidden'); prev.classList.toggle('hidden', !((product?.images || []).length > 1)); next.classList.toggle('hidden', !((product?.images || []).length > 1));
    }
    async function toggleViewer() {
        if (!product?.model) return;
        if (viewer) { closeViewer(); return; }
        btn3d.disabled = true; btn3d.querySelector('[data-label]').textContent = 'Loading 3D…';
        host3d.classList.remove('hidden'); count.classList.add('hidden'); prev.classList.add('hidden'); next.classList.add('hidden');
        try {
            const mod = await import('./modelviewer.js');
            const v = await mod.openModelViewer({ host: host3d, model: product.model, reducedMotion, onError: (m) => say(m, 'error') });
            if (!v) { closeViewer(); return; }
            if (!product) { v.dispose(); return; }
            viewer = v; track('select', { product: product.id });
            bar3d.classList.remove('hidden'); bar3d.classList.add('flex'); btn3d.setAttribute('aria-pressed', 'true'); btn3d.querySelector('[data-label]').textContent = 'Back to photos';
            host3d.focus({ preventScroll: true }); live.textContent = '3D viewer open. Drag to rotate, scroll to zoom.';
        } catch (e) { say('The 3D viewer could not be started on this device. The photographs are shown instead.', 'error'); closeViewer(); }
        finally { btn3d.disabled = false; }
    }
    listen(btn3d, 'click', toggleViewer);
    bar3d.querySelectorAll('[data-light]').forEach((b) => listen(b, 'click', () => { if (!viewer) return; viewer.setLight(b.dataset.light); bar3d.querySelectorAll('[data-light]').forEach((x) => x.setAttribute('aria-pressed', x === b ? 'true' : 'false')); }));
    listen(bar3d.querySelector('[data-3d="reset"]'), 'click', () => viewer && viewer.reset());
    listen(bar3d.querySelector('[data-3d="spin"]'), 'click', (e) => { if (!viewer) return; viewer.setAutoRotate(!viewer.autoRotate); e.currentTarget.setAttribute('aria-pressed', viewer.autoRotate ? 'true' : 'false'); });

    /* ---- shopping: the existing cart and wishlist endpoints, exactly as the normal site uses them ---- */
    async function addToBag() {
        const p = product, v = variants().find((x) => x.variant === variant);
        if (!p || !v || busy) return;
        busy = true; say(''); after.classList.add('hidden'); after.classList.remove('grid'); renderDynamic();
        try {
            const j = await window.zaari.post(addUrl, { variant_id: v.variant, quantity: 1, source: 'showroom' });
            setBag(j.count);
            panel.dispatchEvent(new CustomEvent('sr:added', { bubbles: true }));
            track('add_to_cart', { product: p.id });
            say('Added to your bag.', 'ok'); after.classList.remove('hidden'); after.classList.add('grid');
            live.textContent = `${p.name} added to your bag`;
        } catch (e) {
            say(e.message || 'Sorry, that could not be added.', 'error');           // the server's own wording (out of stock, only N left, no longer available)
            await refresh();                                                       // and show what is really available now
        } finally { busy = false; if (product) renderDynamic(); }
    }
    async function toggleWish() {
        const p = product; if (!p) return;
        try {
            const j = await window.zaari.post(wishUrl, { product_id: p.id });
            p.wishlisted = !!j.active; say(j.message || '', 'ok'); track('wishlist', { product: p.id }); renderDynamic();
        } catch (e) {
            if (e.status === 401) { say('Please sign in to save items.', 'error'); const a = document.createElement('a'); a.href = loginUrl; a.className = 'ml-2 underline'; a.textContent = 'Sign in'; msg.appendChild(a); }
            else say(e.message || 'The wishlist could not be updated.', 'error');
        }
    }
    listen(addBtn, 'click', addToBag);
    listen(wishBtn, 'click', toggleWish);
    listen(view, 'click', () => product && track('view_product', { product: product.id }));
    listen($('#sr-p-checkout'), 'click', () => track('checkout_click', { product: product?.id }));

    function open(p, from) {
        product = p; opener = from || document.activeElement; colour = null; variant = null; busy = false;
        say(''); after.classList.add('hidden'); after.classList.remove('grid');
        closeViewer(); btn3d.classList.toggle('hidden', !p.model); btn3d.classList.toggle('inline-flex', !!p.model);
        render();
        card.style.visibility = 'hidden';
        panel.classList.remove('hidden'); panel.scrollTop = 0;
        panel.classList.remove('sr-panel-in'); void panel.offsetWidth; if (!reducedMotion) panel.classList.add('sr-panel-in');
        live.textContent = `Showing ${p.name}, ${money(p.price)}`;
        closeBtn.focus({ preventScroll: true });
        clearInterval(timer); timer = setInterval(refresh, 30000); refresh();
    }
    function close({ release = true } = {}) {
        if (!product) return;
        closeViewer(); clearInterval(timer); product = null; say('');
        panel.classList.add('hidden'); card.style.visibility = '';
        if (release) nav.release();
        if (opener && opener.focus && document.contains(opener)) opener.focus({ preventScroll: true });
    }

    listen(closeBtn, 'click', () => close());
    listen(prev, 'click', () => showImage(idx - 1)); listen(next, 'click', () => showImage(idx + 1));
    listen(panel, 'keydown', (e) => { if (e.key === 'ArrowLeft' && product?.images?.length > 1) { showImage(idx - 1); e.stopPropagation(); } else if (e.key === 'ArrowRight' && product?.images?.length > 1) { showImage(idx + 1); e.stopPropagation(); } });
    const offDepart = nav.on('depart', () => close({ release: false }));

    return { open, close, isOpen: () => !!product, current: () => product, selected: () => ({ variant, colour }), refresh, dispose() { if (viewer) { viewer.dispose(); viewer = null; } clearInterval(timer); cleanups.forEach((f) => f()); offDepart(); panel.classList.add('hidden'); card.style.visibility = ''; product = null; } };
}
