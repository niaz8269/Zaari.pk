# ZAARI — Testing guide

Three layers of checks. Run them in this order before any release.

## 1. Server tests (PHP, about 2 minutes)
Covers money maths, stock, orders, permissions, security, SEO output, CMS, procurement, leads, showroom data.
```powershell
php artisan test --compact
```
Needs the PHP `gd` and `exif` extensions enabled (image tests). Uses an in-memory database: **it never touches the real or local data.** Currently 422 tests.

## 2. Browser tests (Playwright, about 15 minutes)
Opens the real site in Chrome at four screen sizes (phone 375, tablet 768, laptop 1280, desktop 1920) and checks: every key page loads with no errors, nothing overflows the screen sideways, images load, headings/titles/descriptions exist, the full shopping path (product → bag → checkout form), search, the 4-second welcome pop-up, the virtual store landing and entering/leaving the 3D store, and an automated accessibility scan (axe, WCAG A and AA). It saves a screenshot of every page and size.

One-time setup (already done on the development PC): `npm install` (adds Playwright and axe as **development-only** tools; nothing from them ships to the live site). The tests use the Google Chrome already installed; no browser download is needed.

Run (start the local site first, in another window):
```powershell
php artisan serve
npx playwright test                         # everything, all four sizes
npx playwright test --project=mobile-375    # one size
npx playwright test tests/e2e/a11y.spec.js  # one test file
$env:E2E_BASE_URL = 'https://zaari.pk'; npx playwright test tests/e2e/pages.spec.js   # read-only check of the live site
```
Results: screenshots in `tests/e2e/screenshots/<size>/`, accessibility details in `tests/e2e/.results/a11y-<size>.json` (both ignored by git).

Notes:
- The local development server handles one request at a time, so the run is slow and uses one worker. A failure that says "timeout" with nothing else is usually the machine being busy: re-run that one test.
- The shopping test adds to the bag and opens the checkout form but **never places an order**. Do not point the shopping or checkout tests at the live site.
- Pointing `pages.spec.js` at the live site is safe (it only reads), but the live site must have at least one product.

## 3. Lighthouse (speed, accessibility, SEO, best practices)
```powershell
npx lighthouse https://zaari.pk/ --only-categories=accessibility,best-practices,seo,performance --view
```
Scores vary a few points between runs; on a busy PC the "Total Blocking Time" figure swings widely (see `ZAARI_PERFORMANCE_REPORT.md`).

## 4. Things only a person can check
Real phones (iPhone Safari and Android Chrome), the 3D store on a mid-range phone, a real order from start to finish on the live site, real email delivery (order, status, back in stock, abandoned cart), WhatsApp links, printing an invoice, and sign-in on a second device. The checklist for phones is in `ZAARI_3D_TESTING_REPORT.md`; the launch checklist is `ZAARI_LAUNCH_CHECKLIST.md`.

## What the tests deliberately do not cover
Safari and Firefox (the browser tests run in Chrome only), slow-network and low-memory phones, load with many shoppers at once, real payment gateways (none connected), real SMS/WhatsApp/email delivery, and Google's own indexing.
