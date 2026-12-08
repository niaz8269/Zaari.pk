/**
 * Anonymous showroom analytics. Events carry only: a random per-tab visit id, the event name, an optional product id and
 * department key, the quality tier and a mobile/desktop flag. No names, emails, phone numbers or IP addresses.
 * Sent to our own server in small batches; mirrored to Google Analytics (gtag) only when the site already has it.
 */
const ctx = { url: null, tier: null, device: matchMedia('(pointer: coarse)').matches ? 'mobile' : 'desktop' };
let queue = [], timer = null;

const visit = (() => {
    try {
        let v = sessionStorage.getItem('zs_visit');
        if (!v) { v = (crypto.randomUUID ? crypto.randomUUID() : (Date.now().toString(16) + Math.random().toString(16).slice(2))).replace(/[^A-Za-z0-9-]/g, '').slice(0, 36); sessionStorage.setItem('zs_visit', v); }
        return v;
    } catch (e) { return 'anon' + Date.now().toString(16); }
})();

export function configure(o) { Object.assign(ctx, o); }

function flush() {
    clearTimeout(timer); timer = null;
    if (!queue.length || !ctx.url) return;
    const events = queue.splice(0, 20);
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    try {
        fetch(ctx.url, { method: 'POST', keepalive: true, credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token || '' }, body: JSON.stringify({ visit, tier: ctx.tier, device: ctx.device, events }) }).catch(() => {});
    } catch (e) { /* analytics must never break shopping */ }
    if (queue.length) timer = setTimeout(flush, 500);
}

export function track(e, { product = null, section = null } = {}) {
    queue.push({ e, ...(product ? { product } : {}), ...(section ? { section } : {}) });
    try { if (typeof window.gtag === 'function') window.gtag('event', 'showroom_' + e, { product_id: product || undefined, section: section || undefined }); } catch (err) {}
    if (e === 'exit' || e === 'checkout_click' || e === 'view_product') flush(); else if (!timer) timer = setTimeout(flush, 2500);
}

addEventListener('pagehide', flush);
document.addEventListener('visibilitychange', () => { if (document.hidden) flush(); });
