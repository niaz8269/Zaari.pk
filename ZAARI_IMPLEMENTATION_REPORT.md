# ZAARI Phase 7: Implementation Report (Lead Generation, Lead Manager, Marketing Intelligence)

Status: built and tested locally; stages 1 to 3 and the popup/hero changes are deployed to zaari.pk; stages 4 to 7 are committed but **not yet deployed**.

## Delivered, by stage

| Stage | Delivered | Commit |
|---|---|---|
| Audit and plan | `ZAARI_LEAD_PLAN.md`, five decisions agreed | n/a |
| 1 Capture | Lead tables, phone/consent rules, duplicate handling, homepage popup, public endpoint, opt-out link | b83371b |
| 2 Lead manager | Admin Customer leads: overview cards, filters, profile, status, notes, assignment, follow-ups, bulk actions, CSV export | 7bed719 |
| 3 Segmentation | Breakdowns by size, brand, budget, category, gender; combined filters; saved segments | 2266dd6 |
| 4 Matching | Product→lead matching, "N customers match" on the product page, matching-customers list | 7eebf0f |
| 5 Campaigns | Campaigns, message log, manual mode, Meta Cloud API driver, queued jobs, signed webhook, STOP opt-out | 6624c24 |
| 6 Insights | Conversion tracking and reports, demand insights, unfulfilled demand | 11934f6 |
| 7 Journey and docs | End-to-end test, five documents, a matching fix found by the journey test | this commit |

Popup and hero work (compact single-step card, dropdowns, no scrollbar, refined button, hero accents, trust strip, first-access link): 7f65cbd, 240468e, 9870a78, 75e11d9, 8416fd6.

## Tests

Full suite: **260 tests, 7,503 assertions, all passing**. Lead-specific tests: 8 files in `tests/Feature/Leads/`.

- The complete journey test drives the brief's 11 steps through real routes: visitor, popup, saved lead, admin view, filters, new product through the admin form, matching customers, campaign, checkout, conversion, reports.
- Negative paths: duplicate submissions, invalid and foreign numbers, missing consent, honeypot and timing spam, rate limits, opt-out finality, no marketing without consent, guest/customer/staff access to every admin URL.
- Numbers (segments, matching, conversion revenue and rates, demand gaps) are checked against figures worked out by hand.
- Meta automatic sending is tested against simulated responses (payload, retries, failures, signed webhooks, STOP).

The journey test found one real defect, now fixed: product matching read only the many-to-many category list, but the admin form stores a single main category, so every lead with a category preference was wrongly excluded. Matching now reads the main category and its parents.

An old Phase 5 test that failed intermittently (order-history ordering on equal timestamps) was fixed along the way.

## Decisions taken (from the plan)

1. UK sizes stored as entered, converted to EU through an editable table (the shop's sizes are EU 36–46).
2. International numbers accepted; stored as E.164; Pakistan validated strictly.
3. Two separate, unticked consent boxes: contact about the enquiry (required) and WhatsApp marketing (optional).
4. WhatsApp: manual by default; Meta Cloud API driver included but off until configured.
5. Brand, category, budget and country lists live in `config/leads.php`.

Changes you asked for during the build: single compact popup with dropdowns and no scrollbar; subtitle and privacy paragraph removed from the card (a small Privacy policy link remains on the contact consent line); refined join button; hero enhancements; store WhatsApp number set to +923395033833.

## What you must configure before relying on it

| Item | Why |
|---|---|
| Deploy stages 4 to 7 | Not on live yet; 2 more migrations (`…000003`, `…000004`) run on deploy |
| Cron `schedule:run` in 20i, then `QUEUE_CONNECTION=database` | Needed for automatic campaigns, queued mail and reservation expiry; the scheduler then runs the queue worker every minute. Automatic sending is refused while the queue is `sync` |
| Meta WhatsApp Business account, approved template, `.env` values | Only needed for automatic sending; manual mode works without them. See `ZAARI_MARKETING_AUTOMATION.md` |
| Real privacy policy page text (`/page/privacy-policy`) | The seeded page is a placeholder; the popup links to it |
| Review consent wording and version in `config/leads.php` | Wording is yours to approve; bump the version when it changes |
| Replace demo products/photos, set real phone and bank details | Carried over from earlier phases |

## Known limitations

- One UK size per lead (matches the popup); editing allows only that one size.
- Automatic WhatsApp sending is unproven against a live Meta account.
- Campaign sales are not attributed to individual campaigns (deliberately; only signup source/campaign).
- Matching depends on category and brand words: brands outside the form's list count as "unknown", and categories are recognised by keywords in their names (editable in `config/leads.php`).
- No data-erasure screen for leads yet (soft delete exists in the model; a staff delete action is not exposed).
- Demand insights are only as good as the form answers; small samples are noisy.
- Visual checks of the admin screens were limited to tests; the popup and hero were checked in a browser at phone and short-desktop sizes.

## Deployment history for this phase

- Deployed to live (backup `zaari-db-before-phase7.sql` / `zaari-code-before-phase7.tgz`): stages 1 to 3, popup, hero, WhatsApp number. Smoke checks passed; no test leads were created on live.
- Not deployed: stages 4 to 7.

---

# ZAARI Phase 8: Virtual 3D Flagship Store (implementation report)

Status: built and tested locally (324 tests pass). Committed on `main` (not pushed, **not deployed**). Phase 7 above is already on origin.

| Stage | Delivered | Commit |
|---|---|---|
| 1 Audit and plan | `ZAARI_3D_SHOWROOM_ARCHITECTURE.md` | d0e94ba |
| 2 Landing and shell | `/virtual-store`, lazy 3D load, entrance, procedural boutique, homepage teaser | a9da2dd |
| 3 Navigation | Waypoints, tour, drag-to-look, menu, floor plan, guide, keyboard, touch | ffc4620 |
| 4 Real data | Departments from rules over live products, availability endpoint, photo displays, product panel | d2b6f6c |
| 5 Shopping | Add to bag and wishlist through the existing endpoints, showroom attribution, anonymous analytics | a562cc8 |
| 6 Polish | Entrance lighting, reveals, feedback, optional synthesised sound (off by default) | 51aca49 |
| 7 Admin and models | Settings, departments, pinning, GLB upload with validation, viewer, report, guides | 7226f76 |
| 8 Optimisation | Quality tiers and menu, watchdog, idle throttle, budgets, `ZAARI_3D_PERFORMANCE_REPORT.md` | 0eeff09 |
| 9 Testing | `ZAARI_3D_TESTING_REPORT.md`, phone-width fix (feature card hid the rack) | latest commit |

Documents: architecture, asset guidelines, admin guide, performance report, testing report, this report.

## Decisions
Photo cards for products (not 3D shoes) so every item is real and loads fast; GLB viewer only where an approved model exists; no new runtime packages except `three` and `gsap`, loaded only when the visitor enters; anonymous analytics; sound off by default.

## Before and when deploying (needs your yes)
- 2 new migrations (`2026_12_13_000001`, `2026_12_14_000001`): new columns on cart items, order items and orders, plus new tables. Take the usual database and code backup first.
- Upload `public/build`, then migrate, then cache config/routes/views.
- After deploy: open /virtual-store, check Admin > Showroom, confirm shop, cart and checkout still work. Do not create test orders on live.
- A department appears only when matching products are in stock; replace the demo products and photos.

## Known limits
Real-device performance unmeasured (checklist in the testing report); product displays are flat photo cards; GLB models appear only once uploaded and approved.

---

# Master brief, Step A: foundations (redirects, shop analytics, fonts)

Status: built and tested locally; **not deployed**. Cron is a step for you (below).

| Item | Result |
|---|---|
| 301 redirect manager | `redirects` table; consulted only on a 404; chains up to 5 hops, loops refused; admin screen with validation (no live-page, loop, admin, external-scheme or `//` targets); automatic redirect when a product, category, collection, article or page slug changes; hit counters. 7 tests |
| Shop analytics events | `resources/js/analytics.js`: view_item, view_item_list, search, filter_use, add_to_cart, remove_from_cart, add_to_wishlist, begin_checkout, purchase (once per order), generate_lead, whatsapp_click, showroom_*. Honours Do Not Track and Global Privacy Control; no personal data; silent without GA4/Pixel ids. 6 tests. A browser check found and fixed a real bug (an import-order problem would have dropped cart and wishlist events) |
| Self-hosted fonts | Inter 400/500/600 and Cormorant Garamond 500/600 (Latin) in `/fonts`, two preloaded; zero third-party requests verified in the browser |
| Host cron | **Needs you**: see below |

## Cron on 20i (needed for scheduled tasks, queued campaigns, reservation expiry)
In the 20i control panel (Hosting > Manage > Scheduled Tasks / Cron), add one task that runs every minute:
`cd /home/sites/43a/1/17a3d47ca4/zaari && /usr/php83/usr/bin/php artisan schedule:run`
After it has run for a few minutes, tell me and I will set the queue to the database, verify a queued job runs, and test it. Until then the queue stays synchronous (safe, just not in the background).

## Not verified
Live GA4 receipt of events (no GA4 id on the live site yet), real-device behaviour, and the cron job.

## Step C — SEO foundation
Database: `seo_noindex` and `canonical_url` on products, categories, collections, pages, posts (migration `2026_12_16_000001_add_seo_fields`). New: `App\Support\Brands`, brand route and `ShopController::brand`, `partials/seo-model`, `admin/partials/serp-preview`. Changed: layout (robots value, paginated canonical), listing, product, page, post and home views, sitemap (rewritten, cached), robots.txt (static file removed). Tests: `tests/Feature/StepC/SeoTest.php` (12). Full suite 369/369. Details and validation steps: `ZAARI_SEO_SETUP_GUIDE.md`, Step C section.

## Step D — CMS upgrade
Database: `pages.status`, `pages.publish_at`, `posts.status` (migration `2026_12_17_000001_add_publishing_status`; existing unpublished pages and undated posts become drafts). `Page` and `Post` have `live()` scopes and a `state` label; the old `pages.is_published` is kept in step. New: staff preview route and `PreviewController`, `duplicate` and `reorder` actions in `ResourceController`, `ShowroomSectionController::reorder`, `admin/partials/sortable`. Sortable: homepage sections, banners, menu items, showroom departments. Duplicable: pages, posts, banners, homepage sections. Tests: `tests/Feature/StepD/CmsTest.php` (13). Full suite 382/382. Guide: `ZAARI_CMS_GUIDE.md`.

## Step E — Content and trust
Database (migration `2026_12_18_000001_content_and_trust`): `post_categories`, `posts.post_category_id/author_name/related_skus`, `reviews.reply/replied_at/replied_by`, `review_reports`. New: `PostCategory`, `ReviewReport`, `ReviewReportController`, `AbandonedCartMail`, `zaari:abandoned-carts` (hourly, default off via Settings), signed marketing-unsubscribe route. Tests: `tests/Feature/StepE/ContentAndTrustTest.php` (15). Full suite 397/397. Guide: Step E section of `ZAARI_CMS_GUIDE.md`.

## Step F — Showroom admin v2
Database: `showroom_sections.layout` (migration `2026_12_19_000001_add_showroom_layout`); lighting is the setting `showroom_lighting`. Layouts (standard / gallery / shelves) are applied in `displays.js`; lighting looks (warm / bright / evening) in `scene/building.js`. Staff preview: `?preview=1` (permission-checked, uncached, noindex, events not recorded). Tests: `tests/Feature/StepF/ShowroomAdminV2Test.php` (11). Full suite 408/408. Guide: `ZAARI_SHOWROOM_ADMIN_GUIDE.md`.

## Step G — Security re-audit
See `ZAARI_SECURITY_REPORT.md`. Code changes: security headers now global (also on 404s) with safe CSP directives, `public/.htaccess` upload-script guard, `filesystems.local.serve=false`, http/https-only canonical URLs. Server permission fixes applied at deploy. Tests: `tests/Feature/StepG/SecurityTest.php` (14). Full suite 422/422. `npm audit` 0 vulnerabilities; `composer audit --locked` clean.

## Step H — Final QA
Added development-only tools (`@playwright/test`, `@axe-core/playwright`; nothing ships to the live site) and `tests/e2e/` (pages, shopping journey, showroom, accessibility) over four viewports; 24/24 pass. Defects found and fixed: welcome pop-up delay on first visit (~12 s → ~4 s), label-in-name on product cards and home tile, unlabeled category select, sale-badge contrast, footer heading order, label font size. Docs: `ZAARI_FINAL_QA_REPORT.md`, `ZAARI_TESTING_GUIDE.md`, `ZAARI_LAUNCH_CHECKLIST.md`. Server tests 422/422.
