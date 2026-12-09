/**
 * Shop analytics: one small place that tells Google Analytics 4 and the Meta Pixel what shoppers do.
 * - Does nothing unless the site has a GA4 id or Pixel id saved in Admin > Settings (the base scripts are only added then).
 * - Honours Do Not Track and Global Privacy Control: if the browser says no, nothing is sent.
 * - No names, emails, phone numbers or addresses are ever included, only product, price and order number.
 * - Each page event fires once per page; a purchase fires once per order, even if the thank-you page is reloaded.
 */
const CURRENCY = 'PKR';
const PIXEL = { view_item: 'ViewContent', add_to_cart: 'AddToCart', begin_checkout: 'InitiateCheckout', purchase: 'Purchase', search: 'Search', add_to_wishlist: 'AddToWishlist', generate_lead: 'Lead', whatsapp_click: 'Contact' };
const blocked = () => navigator.doNotTrack === '1' || window.doNotTrack === '1' || navigator.msDoNotTrack === '1' || navigator.globalPrivacyControl === true;

export function track(name, params = {}) {
    try {
        if (blocked()) return false;
        const p = { ...params }; if (p.value !== undefined && !p.currency) p.currency = CURRENCY;
        let sent = false;
        if (typeof window.gtag === 'function') { window.gtag('event', name, p); sent = true; }
        if (typeof window.fbq === 'function' && PIXEL[name]) {
            const ids = (p.items || []).map((i) => i.item_id).filter(Boolean);
            window.fbq('track', PIXEL[name], { ...(p.value !== undefined ? { value: p.value, currency: p.currency } : {}), ...(ids.length ? { content_ids: ids, content_type: 'product' } : {}), ...(p.search_term ? { search_string: p.search_term } : {}) });
            sent = true;
        }
        return sent;
    } catch (e) { return false; }                                                    // analytics must never break shopping
}

/* Events described by the server for this page, e.g. view_item or purchase. */
function pageEvents() {
    const el = document.getElementById('zx-page'); if (!el) return;
    let list = []; try { list = JSON.parse(el.textContent || '[]'); } catch (e) { return; }
    for (const [name, params] of list) {
        if (name === 'purchase') {
            const key = 'zx_purchase_' + (params.transaction_id || ''); let done = false;
            try { done = localStorage.getItem(key) === '1'; } catch (e) {}
            if (done) continue;
            if (track(name, params)) { try { localStorage.setItem(key, '1'); } catch (e) {} }
        } else track(name, params);
    }
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', pageEvents); else pageEvents();

/* WhatsApp clicks (the floating button and any wa.me link). */
document.addEventListener('click', (e) => {
    const a = e.target.closest && e.target.closest('a[href*="wa.me"], a[href*="api.whatsapp.com"]');
    if (a) track('whatsapp_click', { link_location: a.classList.contains('wa-fab') ? 'floating_button' : 'page_link', page_path: location.pathname });
}, { capture: true, passive: true });
