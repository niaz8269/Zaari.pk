# ZAARI Existing Features (inventory, 2026-12-09)

Verified = covered by automated tests and, where noted, used in a browser. Live = deployed to zaari.pk.

## Storefront
Home (admin-ordered sections: hero slider, collections, categories, product rows, promos, story, testimonials, newsletter) · shop listing with filters, sort, search (typo-tolerant) · category and collection pages · product page (variants, size guide, notify-me, quick view, reviews) · wishlist · cart drawer and cart page · checkout (COD, coupons, shipping rates, saved addresses) · order tracking · customer account (profile, addresses, orders, returns and cancellation requests) · journal (blog) · FAQs, size guide, static pages · boutique dark theme · **Virtual Store** `/virtual-store` (3D, optional). All Live.

## Inventory and procurement (Verified, Live)
Suppliers, purchase lots with documents and currency, landed cost, bale receiving, sorting, inspection, condition grades, individual pairs with SKU, photos, cost entries and status history, allocation runs (equal / weighted / manual), publish pair to a product, sale recording, lot profitability, procurement reports.

## Leads and marketing (Verified, Live)
Lead popup (shown 4 s after the home page opens), lead manager, segments, product-to-lead matching, WhatsApp campaigns (manual by default; Meta driver unconfigured), message log, conversion tracking, demand insights, newsletter subscribers, back-in-stock notifications, coupons.

## Admin (Verified)
Dashboard, orders, returns, customers, products, inventory movements, reviews moderation, reports, settings, staff and roles, activity log, generic CRUD for categories / collections / banners / pages / FAQs / coupons / menus / testimonials / homepage sections, showroom management (settings, departments with rules and pinning, GLB models and hotspots, usage report).

## 3D showroom (Verified, Live)
Lazy-loaded (about 4 KB loader, about 185 KB gzip on entry), real stock and live availability, real cart/wishlist, quality tiers with auto step-down, context-loss recovery, pinch/wheel/button zoom, full-screen photo viewer, GLB viewer only for approved models, no-WebGL fallback, optional synthesised sound (off by default), anonymous analytics.

## Not present
Online payment gateways · 301 redirect manager · SEO admin screen · blog categories and tags · review photos and replies · shop analytics events · abandoned-cart recovery messages · drag-and-drop ordering · draft and preview workflow · media library · browser-automation tests.
