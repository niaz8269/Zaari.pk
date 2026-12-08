# ZAARI Technical Gaps (2026-12-09)

Severity: **H** blocks launch quality or revenue, **M** important, **L** nice to have.

| # | Gap | Sev | Evidence | Proposed fix |
|---|---|---|---|---|
| 1 | Host cron missing: scheduled tasks, reservation expiry, queued WhatsApp sends and scheduled publishing do not run | H | Phase 7 notes; `QUEUE_CONNECTION` is `sync` | Add the 20i cron (`* * * * * php artisan schedule:run`), then switch to the database queue. Needs you in the 20i panel |
| 2 | No 301 redirect table or admin | H | No `redirects` migration, no middleware | `redirects` table, admin screen, middleware, auto-redirect on slug change |
| 3 | No shop analytics events | H | Only GA4 and Pixel base scripts in the layout | A small event layer (view_item, add_to_cart, begin_checkout, purchase, search, wishlist, lead, whatsapp), de-duplicated, no personal data, consent-aware |
| 4 | Public-page performance unmeasured | H | No Lighthouse or PageSpeed data on file | Run Lighthouse/PageSpeed on home, shop, product, checkout; fix findings |
| 5 | One image size, no `srcset`, no AVIF | M | `ImageService` writes one WebP up to 1600 px | Generate 3 to 4 widths, `srcset`/`sizes`, keep full-size for defect inspection |
| 6 | No SEO admin: no SERP preview, per-page noindex/canonical/OG | M | Only title and description columns | Shared SEO fields via one trait and form partial; preview component |
| 7 | Sitemap incomplete | M | Only product `lastmod`; no `/virtual-store`; no splitting | `lastmod` everywhere, add showroom, split when above 5,000 URLs |
| 8 | Sold-pair URL policy undefined | M | Active-only sitemap; behaviour of sold product page not documented | Keep page, show Sold, 200 for 90 days, noindex after, suggest similar; then 410 or redirect to category |
| 9 | CMS lacks draft, preview, publish, duplicate, drag-and-drop | M | `is_active` plus optional dates only | `status` column (draft, published, scheduled, archived) and shared publish service; reorder with a small drag library or up/down controls |
| 10 | Blog lacks categories, tags, authors, related links | M | `posts` has slug, body, meta, `published_at` | Add taxonomy tables and author field |
| 11 | Reviews lack photos, admin reply, report | L | `reviews` columns | Add reply and report; photos behind a setting with upload validation |
| 12 | No browser-automation tests | M | Only PHPUnit | Playwright smoke suite with screenshots at 4 viewports |
| 13 | No online payment | M | Interface only | Choose a Pakistani gateway only when you decide; test mode first |
| 14 | Abandoned-cart recovery not sending | M | Admin view only | Email first (queued), WhatsApp only with consent and configured Meta |
| 15 | Showroom: no visual placement, lighting presets or preview before publish | M | Rules plus pinned products | Display-template presets and a draft/preview flag, not raw coordinates |
| 16 | Security audit out of date | M | Written before Phases 6 to 8 | Re-audit: uploads (documents, GLB, review photos), roles, new endpoints |
| 17 | Placeholder policy text, demo products and photos on live | H (business) | Observed | Replace before any marketing push |
| 18 | Fonts from third-party CDN | L | `fonts.bunny.net` in layout | Self-host the two fonts |
