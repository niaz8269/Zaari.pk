# ZAARI Testing Report

Date: 2026-12-08. Every number below comes from a real run in this session.

## 1. Headline

| | |
|---|---|
| Command | `php artisan test` (PHPUnit 12, in-memory SQLite, array cache, sync queue, array mail) |
| Result | **88 tests, 88 passed, 0 failed, 691 assertions, 25 seconds** |
| Before this phase | 42 tests |
| Added in this phase | 46 tests (44 in `Phase5Test`, 2 in `AdminResourcesTest`) |

| File | Tests | Covers |
|---|---|---|
| `CommerceTest` | 13 | Cart limits, checkout and stock movements, coupons, inventory race, admin access, CSV import |
| `Phase4Test` | 28 | Phone formats, returns and exchanges, back-in-stock, checkout coupon and form memory, idempotency, cancellation requests, status emails, search typos, settings validation, reports, full customer journey, rate-limit isolation |
| `Phase5Test` | 44 | Everything in section 2 below |
| `AdminResourcesTest` | 2 | Create, edit and delete on all 13 generic admin screens; permissions on them |
| `ExampleTest` | 1 | Framework sample |

## 2. Coverage against the brief (section 7)

| Required area | Tests | Result |
|---|---|---|
| **Registration** | valid account created with a hashed password; weak, mismatched and invalid email refused; duplicate email refused; a registering user cannot make themselves staff (`role`, `is_active` ignored) | Pass |
| **Login** | success, wrong password, disabled account, logout; **per-account throttling** (7 wrong attempts on one email are blocked while another account still logs in) | Pass |
| Password recovery | notification sent; same reply whether or not the email exists | Pass |
| **Product browsing** | draft and archived products hidden from list, product page and search; filters (price range, size, colour, in stock) and both price sorts return the right products | Pass |
| **Product variations** | inactive variants and variants of unpublished products cannot be added; sold-out sizes are refused; sale price shown | Pass |
| **Inventory validation** | same variant merges into one line and stops at stock; update and remove respect stock; stock that drops after adding to the cart blocks checkout with a clear message and no order; stock deducted on placement or on confirmation (setting); two customers racing for the last unit (earlier phase, plus live parallel requests) | Pass |
| **Cart operations** | add, merge, update, remove, quantity edge cases (0, negative, over 10, text, unknown) | Pass |
| **Coupon validation** | inactive, not yet valid, expired, usage limit, minimum spend each refused with its own message; percentage cap; fixed discount never below zero; per-customer limit by account and by phone; usage limit re-checked at order time | Pass |
| **Checkout / order placement** | six invalid inputs refused with no order or stock change; browser-sent prices, totals, shipping, discount, payment status and order status are **ignored**; a later price or name change does not rewrite old orders; disabled payment methods refused; idempotent double submit | Pass |
| **Order status updates** | only legal transitions; history written for each step; cancel returns stock exactly once; cancelled stays cancelled; delivered cannot be cancelled; COD is marked paid only on delivery | Pass |
| **Admin authorization** | a 15-page permission matrix across admin, manager, staff, customer and guest (e.g. staff opens orders but not products; only admin opens settings); a disabled staff account loses access at once; all 13 generic admin screens are permission-checked | Pass |
| **Customer access restrictions** | another customer's order, return form, receipt and invoice are not reachable; policies return 404 for foreign orders and addresses | Pass |
| **Payment failure scenarios** | PHP file posing as a receipt refused; receipt rejected by staff gives payment `failed` and order stays pending; customer re-uploads, staff approve, order confirmed and stock deducted once; failed-payment order can be cancelled and stock returns; no receipts for COD orders or unknown tokens | Pass |
| Refunds | refund recorded as its own payment row once; saving a completed return again neither refunds nor restocks twice; refund can never exceed what was charged | Pass |
| XSS and content | HTML sanitiser removes scripts, handlers, `javascript:` and `data:` URLs, iframes, styles, comments and keeps formatting; staff HTML sanitised on save **and** on output (legacy rows too); hostile customer text escaped on tracking, thank-you and admin pages | Pass |
| Architecture | events dispatched; **a broken listener does not undo a status change**; confirmation email queued only when an address exists; abandoned guest carts pruned and customer carts kept; housekeeping scheduled | Pass |
| **Performance guards** | no lazy-loaded relation (N+1) on 10 storefront pages, 7 account pages and 10 admin pages; product page repeats no query 4+ times; listing query count does not grow with product count; `setting()` runs at most one settings query for 40 calls | Pass |

## 3. Do the guards really catch problems? (mutation check)

The N+1 fix and the settings memoisation were deliberately removed again. Three guard tests then **failed** (`storefront has no N+1`, `product page does not refetch the product`, `settings read once`). With the fixes restored all three passed. So these tests detect the regressions they claim to.

## 4. Bugs found by testing in this phase

| Bug | Found by | Where it was |
|---|---|---|
| **Every save on the generic admin screens (categories, collections, coupons, banners, homepage sections, menus, pages, journal, FAQs, testimonials, shipping rates, size guides, option values) returned HTTP 500**: the code called `Setting::flush()`, which did not exist. Live site affected | `AdminResourcesTest` | Live and local |
| Category form had a `gender` field with no database column, and testimonials a `position` field with no column: saving crashed | `AdminResourcesTest` | Live and local |
| "Slug (auto if empty)" was not implemented for six resources: an empty slug hit a NOT NULL error | `AdminResourcesTest` | Live and local |
| Homepage-section edit page crashed on its JSON config value | `AdminResourcesTest` | Live and local |
| Product page ran the same product query once per variant (12 times) | Query measurement | Live and local |
| Every page ran 16 to 35 identical cache queries because `setting()` hit the cache store on every call | Query measurement | Live and local |

An earlier audit file (`ZAARI_FEATURE_STATUS.md`, Phase 4) listed those admin screens as working. That was wrong: they had been loaded but never saved. The tests now prove they work.

## 5. Other verification outside PHPUnit

| Check | Result |
|---|---|
| Query counts per page (same pages, before then after) | Home 51 to 32, shop 37 to 15, product 55 to 23, checkout 37 to 14, admin settings 37 to 2, account pages 23 to 28 down to 7 to 11 |
| Database `CHECK` constraint on stock (MariaDB 10.4, the real engine) | A direct `UPDATE ... SET stock = -1` is rejected by the database |
| Parallel requests against the running site (earlier in the session) | One cart submitted twice at once gave 1 order; two customers racing for the last unit gave 1 order and stock 0 |
| `composer audit` (on the live server) | No security advisories |
| `npm audit` | 0 vulnerabilities |

## 6. What is not covered (honest list)

1. **Real payment gateway**: none exists, so nothing to test. The failure scenarios covered are the manual bank-transfer ones.
2. **MySQL/MariaDB-specific behaviour inside PHPUnit**: tests run on SQLite. The `CHECK` constraints, composite indexes and row locks (`lockForUpdate`) are verified separately against MariaDB (above and in the earlier parallel-request runs), not by the PHPUnit suite.
3. **Browser and JavaScript behaviour** (Alpine UI, animations, touch): checked by hand in a real browser in earlier phases, not automated.
4. **Load and soak testing**: not performed. Query counts are measured; request throughput is not.
5. **Email delivery to a real inbox**: tests assert that mail is queued/sent through the framework; delivery was confirmed once via the real SMTP account earlier.
6. **Live-site checks after deploy** are listed in the deployment notes once deployed.

## 7. How to run

```powershell
php artisan test                                   # everything
php artisan test --filter Phase5Test               # this phase
php artisan test --filter AdminResourcesTest       # every admin screen
```

## 8. Live deployment checks (2026-12-08, commit `0aa4324`)

| Check | Result |
|---|---|
| Data pre-check before the new constraints | 0 variants with negative stock, 0 order or cart lines with quantity below 1 |
| Backups taken first | `~/backups/zaari-db-before-phase5.sql`, `zaari-code-before-phase5.tgz` |
| Migration `2026_12_10_000001` | Applied; `Setting::flush` present, `payments.kind` present, 3 of 3 CHECK constraints present (checked with a read-only schema query, not by writing bad data) |
| Pages | Home, shop, product, cart, login, register, journal, size guide, order lookup, typo search: all 200; wishlist, account, admin, reports redirect guests to login; HTTP redirects to HTTPS |
| `/build/*` assets | `Cache-Control: public, max-age=31536000, immutable` and gzip |
| HTML | gzip on |
| `/brand/*` images | `Cache-Control: public, max-age=2592000` |
| Login limiter on the live site | 5 wrong attempts for one account allowed, the 6th and 7th returned 429 |
| Error log | No new error lines after the deploy |
| Scheduler | 3 housekeeping tasks registered. **They only run once a cron entry calls `schedule:run`** (not yet added) |
| Not done live | Saving a record in the generic admin screens was not exercised on the live site (no admin password available to the tester); it is covered by `AdminResourcesTest` locally |
