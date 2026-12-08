# ZAARI Progress

Last updated: 2026-12-08. Location: `E:\Work\zaari`. Stack: Laravel 13, PHP 8.3, MySQL (XAMPP MariaDB 10.4 locally), Blade, Alpine, Tailwind 4.

## Run locally

```powershell
# 1. start MySQL (XAMPP): C:\xampp\mysql\bin\mysqld.exe --defaults-file=C:\xampp\mysql\bin\my.ini --standalone
# 2. in E:\Work\zaari
php artisan serve        # http://127.0.0.1:8000
npm run build            # only after changing CSS/JS
php artisan migrate:fresh --seed   # resets the database to demo data
```

Storefront: `http://127.0.0.1:8000`. Admin: `http://127.0.0.1:8000/admin`. Seeded admin: `admin@zaari.pk` / `ChangeMe!2026` (local dev only; set `ADMIN_EMAIL` / `ADMIN_PASSWORD` before seeding anywhere else).

## Current stage

Core platform built and running locally: storefront, checkout, accounts, admin, inventory, returns, CMS, SEO foundation, documentation. **Not deployed.** Not production-ready until the pre-launch checklist in `ZAARI_DEPLOYMENT.md` is done.

## Completed modules

- Brand: official wordmark (black on light, white on dark), symbol as favicon/story emblem, palette (ivory, gold, ink, beige), Cormorant Garamond + Inter. Logos are used as supplied SVG files in `public/brand/`.
- Catalogue: nested categories, collections, option types/values, size guides, products, variants with SKU and stock, colour-linked image galleries, specs, badges, SEO fields, sale windows.
- Inventory: ledger, locked adjustments, bulk update, history, CSV export, low-stock view and email, back-in-stock requests and emails.
- Storefront: home (admin-ordered sections), listing with filters/sorting, category/collection pages, product page (zoom, lightbox, size guide, delivery/exchange info, reviews, related, recently viewed), quick view, search with suggestions, cart drawer and page, wishlist, checkout (guest or account, province/city, live shipping quote, COD, bank transfer + receipt upload), order confirmation, order tracking by token or order number + phone, accounts (register, login, password reset, profile, addresses, orders, cancel, returns/exchanges, reviews).
- Admin: dashboard with date range, orders (status, payment verification, courier/tracking, invoice, CSV), products (form, image upload, variant generator, bulk actions, CSV import/export), inventory, customers with computed segments and notes, returns processing, reviews moderation, coupons, banners, homepage sections, navigation, pages, blog, FAQs, testimonials, shipping rates, categories, collections, options, size guides, settings, staff and roles, activity log.
- SEO: titles, descriptions, canonical, Open Graph, sitemap.xml, robots.txt, Product, BreadcrumbList, Organization and FAQPage JSON-LD, noindex on cart/checkout/account.
- Security basics: see `ZAARI_ARCHITECTURE.md`.

## Testing status

| Area | Result |
|---|---|
| Automated (PHPUnit, 14 tests) | Passing: stock limits, checkout creates order and deducts stock with ledger entry, cancel restores stock exactly once, concurrent-style oversell blocked, phone validation, coupon rules, sale price window, customer cannot reach admin or self-promote, staff vs admin permissions, key pages render |
| Manual, scripted against the running site | Storefront routes (all 200), admin routes (all 200), full guest checkout, order cancel → stock restored, product creation with generated variants, CSV import (rows created, stock ledger entries), generic CRUD (coupon), settings save reflected on storefront, image upload stored, non-image upload rejected, guest/customer/admin access control |
| Manual, in browser | Home, product page, size selection, add to bag with drawer, mobile listing |
| Second pass (2026-12-08), browser and scripted on MySQL | Bank-transfer checkout in the browser (province → city → live ETA and shipping), receipt upload (stored privately, visible only to admin), admin payment verification, logged-in COD order, return blocked before delivery and allowed after, exchange request with photo, admin completes exchange (returned size restocked, replacement size deducted, ledger entries), review pending → approved with verified badge and product rating update, logged-in wishlist toggle, password-reset email generated (log driver) with identical response for unknown emails, quick view in the browser, WebP conversion on product image upload (310 KB PNG → 27 KB WebP). **This pass found and fixed a real bug**: `payments.status` / `orders.payment_status` were too short for `awaiting_verification`, which crashed bank-transfer checkout on MySQL (SQLite tests do not enforce string length, so they could not catch it). |
| Third pass (2026-12-08) | **Admin product form in the browser**: created a product with generated size × colour variants and starting stock, specs parsed, storefront page live. **SMTP**: against a local SMTP capture server (not a real provider), the order confirmation, status, low-stock alert, and back-in-stock emails were all delivered with correct headers and a UTF-8 HTML body; plain-text alternatives were added afterwards (rendered by the same code path but not re-sent through the sink). **Concurrency**: 10 PHP processes released at the same instant against 3 units of stock: exactly 3 succeeded, 7 were refused, final stock 0, 3 ledger rows. **Accessibility (scripted DOM checks on the product page + palette contrast maths)**: all images have alt text, all form controls have labels, all buttons/links have names, one h1, sensible heading order, landmarks present; fixed: added a "Skip to content" link, raised placeholder text contrast from 3.0:1 to 5.7:1, added width/height to gallery thumbnails. Palette contrast: body, buttons, eyebrow, sale red, footer text all ≥ 4.8:1; gold-on-ivory stars are 3.2:1 (decorative, with text alternative). **Performance (local dev server, debug on, no opcache, no compression)**: server response 250-480 ms median; in-browser TTFB 308 ms, LCP 460 ms, CLS 0.001, 8 requests, 56 KB JS and 85 KB CSS uncompressed (about 20 KB and 14 KB gzipped). |
| Fourth pass (2026-12-08), regression repair | A lint + test run found the code base had regressed after the storefront rewrite: a duplicated block of methods in `ShopController` (fatal error), byte-order marks in the four mail classes, missing class imports in `CartService`, `InventoryService`, `CheckoutController`, `AccountController`, a missing `CartService::clear()`, missing product-page data (`buyConfig`, breadcrumbs, return window), missing listing category filter data, missing thank-you page shipping quote, a missing `newsletterForm` component and a gallery component that did not match the product view, `stock_deducted` not being persisted (so cancel did not restore stock), bank-transfer orders created as `pending` instead of `awaiting_verification`, cached Eloquent models breaking the listing on the second request, swapped arguments in the admin order status call, a missing `MenuItem::parent` relation, a duplicated block in `config/admin_resources.php`, and guests getting 403 instead of a login redirect on `/wishlist`. All fixed. Re-verified afterwards: 14/14 automated tests; every storefront route and every admin GET route returns 200 on MySQL (each listing URL requested twice to exercise the cache); bank-transfer guest checkout → thank-you → tracking; admin payment approval; status flow confirmed → shipped → delivered with an illegal backwards move refused; stock adjustment +3 recorded and −999 refused; admin dashboard and product edit/save checked in the browser. **Not re-verified in this pass**: returns/exchange processing, review moderation, CSV import, image upload, receipt upload, settings save, staff management, emails, mobile layouts. |
| Fifth pass (2026-12-08), photos, motion, responsiveness, flow re-check | **Photography**: 57 stand-in photos from Unsplash (free licence, list in `database/seeders/images/manifest.txt`) are seeded by `DemoImageSeeder` onto all 8 demo products (3 per colour), 9 categories, 3 collections, the hero and promo banners and the brand-story block. They are placeholders to be replaced with ZAARI's own photography; the seeder never overwrites images uploaded in admin. **Motion**: scroll reveals with per-row stagger, hero slow zoom and staggered copy, lazy-image fade-in, button lift/press, product-card hover, animated link underlines, header shadow on scroll, bag-count bump, focus glow, shimmer loading state for quick view, cross-page fade (View Transitions). All disabled under `prefers-reduced-motion`; nothing is hidden without JS. **Responsiveness**: scripted horizontal-overflow audit of 23 storefront and admin pages at 375 px and 20 pages at 768 px, all clean after fixing two bugs it found (hero photo overflow on phones, admin product form overflow on phones); phone screenshots of home, product and listing reviewed. **Flows re-run end to end on MySQL**: customer registration, logged-in COD order, return blocked before delivery (403), admin status flow, review pending → approved with verified badge and rating update, exchange request with photo (photo visible to admin only), admin completes exchange (returned size +1, replacement size −1, ledger rows, second "completed" does nothing), bank-transfer receipt upload (PHP file disguised as JPEG rejected, receipt visible to admin only), CSV import (2 variants, import ledger rows), product creation with image upload and generated variants, settings save reflected on the storefront, staff account limited to dashboard/orders/inventory, password-reset email with identical response for unknown addresses, queued emails processed with no failed jobs. **Bugs found and fixed in this pass**: registration, profile/address save and order lookup crashed on a missing phone normaliser; the bank-receipt upload form was missing from the tracking page; guests could not reach it. **Not checked**: real phones and other browsers, screen readers, the animations at real frame rates (the test pane throttles them), every photo at full size for visible third-party branding. |
| Phase 3 (2026-12-08), motion design system | One motion language across the storefront, documented in `ZAARI_MOTION_DESIGN_SYSTEM.md`; test results and gaps in `ZAARI_ANIMATION_QA.md`. Stack: CSS + `resources/js/motion.js` + Alpine + View Transitions; no GSAP, Framer Motion or Three.js. Covers hero, product cards (desktop tilt, touch quick-view button), product gallery and fullscreen viewer, add-to-bag sequence with desktop fly-to-bag that runs only after the server accepts the item, wishlist, bag drawer, search, filter bottom sheet, menus, forms, page transitions, tracking timeline. Overflow audit clean on 15 pages at 7 widths (360 to 1280 px); 14 of 14 tests pass. **Bugs fixed**: wishlist page 500 for signed-in customers; bag drawer buttons not disabling while saving. **Not checked**: OS reduced-motion setting, real phones, Safari/Firefox, frame rates, screen readers, checkout submit through the browser UI. |
| Phase 3 QA pass (2026-12-08) | Full customer walkthrough on phone and desktop widths. Fixed: bag page 500, checkout province/city/button, sticky buy bar, overlay scroll lock and focus, card hover (photo browsing instead of zoom), tap targets, third-party brand photo removed. Details in `ZAARI_ANIMATION_QA.md`. Not deployed, not committed. |
| **Still not tested** | Delivery through a real SMTP provider (SPF/DKIM/spam scoring); a real Lighthouse run and real-network Core Web Vitals (the numbers above are from localhost); screen-reader testing and keyboard-only walkthrough by a person; other browsers (Safari, Firefox) and real phones; load testing beyond the 10-way stock race; the full checkout (not just stock) under concurrency |

## Known issues and limitations

1. **Demo content.** All products, prices, stock, and the placeholder product images (generated SVG silhouettes) are demo data. WhatsApp number, phone, address and bank details are placeholders (`config/zaari.php` defaults, editable in Admin → Settings). Policy pages are placeholder text and need legal review.
2. **Image optimisation is partial.** Admin uploads are downscaled to 1600 px wide and re-encoded as WebP (EXIF orientation respected, metadata stripped) by `app/Support/ImageService.php` when GD with WebP is available; otherwise the original is stored unchanged. The local PHP ships with GD switched off, so for local work start the server with `php -d extension=gd -d extension=exif -S 127.0.0.1:8000 <laravel server.php>` from the `public` folder (`php artisan serve` does not pass these flags to its worker). No AVIF, no multiple responsive sizes/thumbnails, and the logo and brand files are used as supplied.
3. **Emails.** Mail driver is `log` locally; nothing reaches customers until SMTP is configured. Sending is verified against a local SMTP sink only. Order emails are best-effort (a mail failure never blocks an order). Fonts load from `fonts.bunny.net` (a privacy-friendly third party); self-host them for production if you want zero third-party requests.
4. **No online payment or courier integrations.** Interfaces exist (`app/Contracts`); implementations need merchant/courier credentials and current provider documentation. Orders paid by bank transfer are verified manually.
5. **WhatsApp** is link-based only; the WhatsApp Business API is not connected.
6. **Abandoned-cart recovery** is a report plus manual WhatsApp link for consenting signed-in customers; there is no automated email/WhatsApp sequence. Guest carts have no contact details.
7. **Marketing campaigns** (email/WhatsApp sending) are not built; consent capture, one-click unsubscribe and CSV export of consenting subscribers are.
8. **Analytics** are basic. Google Analytics and Meta Pixel are injected only when IDs are set in Settings; a consent banner is not yet implemented, so decide your consent approach before enabling them.
9. **Search** is LIKE-based (no typo tolerance); fine for a small catalogue.
10. **Competitor research is partial**: the fetch tool was rate-limited, so product-page, cart and checkout details are unverified for most sites (clearly marked in `ZAARI_COMPETITOR_RESEARCH.md`). A browser-based second pass is recommended.
11. Browser tab titles and meta descriptions for category/collection pages use generic text unless set in admin.
12. Order-number format `ZRyymmddXXXX` uses a random suffix (collision-checked).
13. Video support is a link on the product page, not an embedded player.
14. Not built: product bundles, personalised recommendations, loyalty/referral/affiliate, multi-warehouse, multi-currency, multi-language, mobile apps (architecture accommodates them; see roadmap).

## Important decisions

- Blade + Alpine over a SPA (SEO, simplicity, speed). Business logic in services; admin simple CRUD is config-driven (`config/admin_resources.php`).
- Stock is deducted at order placement by default (configurable), restored on cancellation, with a full ledger.
- Online payments are never marked successful without verification.
- No fabricated reviews, testimonials, urgency or discounts; the testimonials table is intentionally empty.
- Model caching removed after Laravel 13's cache serialisation restriction surfaced; only scalars/arrays are cached.

## Suggested next steps

1. Replace demo content and placeholders; upload real photography.
2. Configure SMTP; run the untested flows listed above in a browser.
3. Image pipeline (GD/Imagick + WebP) and caching headers.
4. Decide payment gateway and courier partners, then implement against their documentation.
5. Consent banner, then analytics.
6. Second competitor pass with a real browser session.
7. Staging deployment and a Lighthouse / accessibility pass.
