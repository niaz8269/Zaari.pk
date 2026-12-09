# ZAARI — Final QA report (Step H)

Date: 2026-12-10. Everything below was run against the **local development copy** (the same code that is live, plus the Step H fixes, which are not yet deployed) unless it says "live".

## Results at a glance
| Check | Result |
|---|---|
| Server tests (PHP) | **422 of 422 pass** (8,772 assertions) |
| Browser tests, 4 screen sizes (phone 375, tablet 768, laptop 1280, desktop 1920) | **24 of 24 pass**: page checks, shopping path, search, welcome pop-up, virtual store (landing, enter 3D, exit) |
| Pages checked at every size | home, shop, category, collections, collection, product, brand, search, bag, checkout (empty bag), journal, journal post, a content page, FAQs, size guide, order tracking, virtual store, login, register, wishlist, and the 404 page (21 pages × 4 sizes = 84 page loads) |
| Per page | HTTP status as expected; no console or JavaScript errors; no failed requests; no sideways overflow; exactly one main heading; title and description present; language set; no broken images; every image has an alt attribute |
| Accessibility scan (axe, WCAG 2.0/2.1 A and AA) | **0 violations** at all four sizes after the fixes below (the first run found 8–11 serious/critical per size) |
| Screenshots | 96 saved (`tests/e2e/screenshots/`, not in git); reviewed a sample: dark boutique theme renders correctly at phone and desktop width |
| Dependency advisories | `npm audit` 0; `composer audit` clean |
| Live Lighthouse, before Step H fixes | Home: accessibility 100, best practices 100, SEO 100. Product: 100 / 100 / 100. Journal: 98 / 96 / 100. Shop: 95 / 100 / 92 (its robots.txt line was a transient fetch failure; `robots.txt` now serves correctly) |
| Local Lighthouse after fixes, journal | 100 / 100 / 100 |

## Defects found by this QA and fixed (local; not yet live)
1. **Welcome pop-up appeared after about 12 seconds on a visitor's first home-page visit, not 4.** The code waited for the logo intro (which lasts 1.15 s) but kept waiting because the page marker for it never clears. Now it appears at about 4 seconds (measured 4.9–5.5 s including page load).
2. **Screen-reader labels did not match visible text** on every product card and on the home "Step inside" tile (WCAG "label in name"). Labels removed; the image text and badges now form the name.
3. **The category filter dropdown on Shop and Search had no label** (critical in axe). Added.
4. **Sale badges (white text on the dark theme's light red) failed contrast.** Badge background is now the darker red.
5. **Footer headings skipped a heading level.** Now level 2.
6. **Small uppercase labels were slightly below the recommended 12 px.** The label style is now 12 px.

## Things this QA could not or did not verify
- **Real phones.** Browser tests emulate a phone screen in desktop Chrome with software graphics. Real touch, real GPUs, iPhone Safari and Android Chrome performance are unverified. The device checklist is in `ZAARI_3D_TESTING_REPORT.md`; your results are still pending.
- **Safari and Firefox** were not run. Chrome only.
- **Placing a real order, real emails, WhatsApp, a payment gateway** (none connected), and Google indexing.
- **Automated accessibility tools find only part of the problems.** No manual screen-reader pass (NVDA, VoiceOver) and no keyboard-only walk beyond the skip link and the pop-up were done.
- **Speed:** unchanged by Step H. See `ZAARI_PERFORMANCE_REPORT.md` (weight and LCP improved in Step B; scores are noisy on this PC).
- **Load and abuse testing** were not done; rate limits exist but were not stress-tested.
- The accessibility scan skips the 3D scene itself (a canvas); the plain-HTML landing and the "Normal shop" exits are covered.

## How to repeat all of this
`ZAARI_TESTING_GUIDE.md`. Before launch also work through `ZAARI_LAUNCH_CHECKLIST.md`.
