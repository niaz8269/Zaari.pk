# ZAARI Project Audit (master brief, Phase 0)

Date: 2026-12-09. Method: the repository, its database migrations, routes, tests and the live deployment history were inspected directly. Nothing here is assumed from the brief. Items I did not verify are marked **(not verified)**.

## 1. Existing architecture (answers to the brief's 19 audit questions)

| # | Question | Finding |
|---|---|---|
| 1 | Laravel / PHP | Laravel 13.45, PHP 8.3.36 (local and the 20i host) |
| 2 | Frontend framework | **Blade templates + Alpine.js 3** (server-rendered). No React or Vue. |
| 3 | Frontend architecture | Blade layouts and partials, Alpine components (`resources/js/app.js`, `components.js`, `lead-popup.js`), GSAP motion layer (`motion.js`, `motion.css`), one Tailwind 4 stylesheet with a design-token `@theme` block and a scoped dark "boutique" theme (`boutique.css`) |
| 4 | Build tools | Vite 8, `@tailwindcss/vite`, `laravel-vite-plugin`. Runtime deps: `alpinejs`, `gsap`, `three` (the last two load only on `/virtual-store`) |
| 5 | Database | MariaDB (local `zaari`, live on 20i). 20 migrations, about 55 models: catalog, commerce, content, procurement and pairs, cost ledger, leads and campaigns, showroom |
| 6 | Product / inventory | Two layers. `products` + `product_variants` (the storefront). `pairs` (one physical pair, own SKU, status, photos, costs, history) which publish into products through `PairListingService`. Stock movements are logged in `inventory_movements` |
| 7 | Auth / authorization | Laravel session auth; roles via `config/zaari.php`; `staff:<permission>` middleware (admin, manager, etc.); `AdminActivityLog` audit trail |
| 8 | Admin architecture | Server-rendered Blade admin under `/admin` (about 140 routes). Purpose-built controllers for products, orders, returns, procurement, pairs, leads, campaigns, showroom; a generic `ResourceController` for simple CRUD (`/admin/r/{key}`: categories, collections, banners, pages, FAQs, coupons, menu items, testimonials, homepage sections and similar) |
| 9 | Cart / checkout | Session/user cart (`CartService`), COD checkout, shipping rates, coupons, idempotent order placement, concurrency-safe stock |
| 10 | Payments | **Cash on Delivery only.** `app/Contracts/PaymentGateway.php` exists but has no implementation. |
| 11 | Orders | Full lifecycle, status history, returns and cancellation requests, status emails (queued) |
| 12 | Customers / leads | Lead capture popup, lead manager, segments, matching, WhatsApp campaigns (manual mode by default; Meta Cloud API driver, **not configured on live**), conversion tracking |
| 13 | Media | Public disk, uploads re-encoded to WebP at most 1600 px wide when GD is present (`ImageService`). One size per image. |
| 14 | SEO | `meta_title` and `meta_description` on products, categories, collections, pages, posts; canonical on every page; `sitemap.xml` and `robots.txt` routes; JSON-LD for Organization, Product (Brand, AggregateOffer, AggregateRating), BreadcrumbList, BlogPosting |
| 15 | Animation / UI libs | GSAP, own motion system (`ZAARI_MOTION_DESIGN_SYSTEM.md`), reduced-motion supported |
| 16 | Hosting | 20i shared hosting, deployed by archive upload over SSH; backups before each deploy. **Cron `schedule:run` is not yet configured on the host** (queue runs in `sync`) |
| 17 | Tests | 332 PHPUnit tests, 8,095 assertions, all passing. No browser-automation suite (browser checks have been manual). |
| 18 | Performance problems | Lighthouse / PageSpeed / real-user data have **never been collected (not measured)**. Known: single image size, no AVIF, no `srcset` on product cards, fonts from a third-party CDN. |
| 19 | Security | `ZAARI_SECURITY_AUDIT.md` (Phase 4) covered CSRF, XSS, rate limits, access control; a full re-audit has not been done since procurement, leads and showroom uploads were added. |

## 2. What the brief asks for versus what exists

Status key: **Done** = built and tested. **Partial** = exists but short of the brief. **Missing** = not built.

| Brief part | Status | Notes |
|---|---|---|
| 3 Design system | Partial | Tokens, buttons, forms, boutique dark theme exist. No written design-system document; spacing/typography scale not formalised; no automated screenshot QA |
| 4 Procurement and pair inventory | **Done** | Lots, suppliers, documents, bale receiving, sorting, inspection, grades, cost allocation (equal / weighted / manual), audit history, no double-sale |
| 5 Dynamic CMS | Partial | Homepage sections, banners (with start/end dates), collections, categories, pages, menus, FAQs editable. **Missing:** departments for the main shop (showroom departments exist), drag-and-drop ordering, layout templates, draft/preview/publish workflow, media library, duplicate action |
| 6 3D showroom | **Done** | Hybrid, lazy-loaded, real stock, real cart, fallback, quality tiers, zoom |
| 7 Showroom management | Partial | Departments (rules + pinned products), settings, GLB upload with validation, hotspots, report. **Missing:** visual placement, lighting presets, preview-before-publish |
| 8 Performance | Partial | 3D separated and budgeted (measured). Normal pages unmeasured. No responsive image sizes or AVIF |
| 9 SEO | Partial | See section 3 |
| 10 Blog | Partial | Posts with publish date and SEO fields. No categories, tags, authors, related content, preview |
| 11 Leads / CRM | **Done** | Statuses, assignment, notes, follow-ups, duplicates, consent separation, export |
| 12 Marketing | Partial | Coupons, wishlist, WhatsApp campaigns, abandoned-cart **view**. Missing: abandoned-cart recovery messages, recently viewed, referral tracking, recommendations beyond related items **(not verified)** |
| 13 Reviews | Partial | Verified-purchase flag, moderation. Missing: photos, admin replies, report button |
| 14 Dashboard / BI | Partial | Dashboard, reports, lot profitability, lead insights exist. Date filters and profit-vs-revenue split **(not verified end to end)** |
| 15 Security | Partial | See section 1 row 19 |
| 16 Accessibility | Partial | Keyboard, focus, reduced-motion done in showroom and shop. No audit with an automated tool |
| 17 Analytics | Partial | GA4 and Meta Pixel script injection from settings. **No shop event layer** (view_item, add_to_cart, purchase). Showroom has its own anonymous events |
| 18-22 Process and docs | Partial | Many docs exist; the brief's twelve named documents do not all exist |

## 3. SEO detail

Exists: canonical, meta fields, sitemap (home, shop, collections, categories, pages, posts, active products), robots, JSON-LD listed above.
Missing: **301 redirect manager** (no table); per-page noindex and canonical override; Open Graph title/image fields per page; sitemap `lastmod` for non-products and `/virtual-store`; `WebSite` JSON-LD; image-sitemap; SERP preview and SEO admin screen; brand landing pages; sold-out product policy (what a sold pair's URL returns); SEO dashboard (needs Search Console connection, which does not exist yet). Product URLs are `/product/{slug}` (the brief's example uses `/products/`). Changing it needs 301s.

## 4. What must not change
Checkout and order placement, procurement and pair services (financial and concurrency rules), the 332 tests, the lead consent model, phone normalisation, showroom lazy-loading boundary, the `Setting` table and `staff:` permission model, public URLs already indexed (`/product/{slug}`, `/collections/*`, `/category/*`).

## 5. Technical weaknesses to fix
1. Cron not running on host, so reservation expiry, queued campaigns and scheduled publishing cannot be relied on.
2. Public-page performance never measured.
3. Single image size, no `srcset`/AVIF.
4. No shop analytics events.
5. No browser-automation tests.
6. Generic `ResourceController` forms are plain field lists (no preview, no drag-and-drop).
7. Demo products and placeholder policy text still on the live site.

## 6. Baseline check
`php artisan test`: 332 passed. Local site boots; live site returns 200 on `/`, `/shop`, `/virtual-store`. Live deployment is commit `61e672b`.
