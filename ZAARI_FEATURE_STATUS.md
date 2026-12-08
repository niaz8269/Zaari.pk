# ZAARI Feature Status (Phase 4)

Date: 2026-12-08. Companion to `ZAARI_FUNCTIONALITY_AUDIT.md` (the "before" record).
Rule used throughout: a feature is marked **Verified** only after it was exercised successfully, by an automated test, a live HTTP request, or a real browser. Anything not exercised is listed under limitations.

**Where this has been run:** local development site and automated tests (42 tests). **Deployed to zaari.pk on 2026-12-08** (commit `253c45e`): live smoke test passed (all public pages 200, typo search works, login no longer blocked after 14 cart actions, HTTP redirects to HTTPS, both migrations applied). The email, checkout and admin flows were exercised locally only; place one real COD order after loading your real catalogue.

> **Correction (Phase 5):** this file originally listed the generic admin screens (categories, coupons, banners, pages, FAQs and so on) as working. They had only been loaded, never saved, and every save returned HTTP 500. They were fixed in Phase 5 and are now covered by `AdminResourcesTest`. See `ZAARI_TESTING_REPORT.md` section 4.

## 1. Result summary

| Check | Result |
|---|---|
| Automated tests (`php artisan test`) | **42 of 42 pass**, 308 assertions (14 existing, 28 new in `tests/Feature/Phase4Test.php`) |
| Scripted edge cases against the running site | Cart limits, coupons, 6 kinds of invalid checkout, CSRF, XSS, access control: all behaved correctly |
| Parallel requests against the running site | One cart submitted twice at once: 1 order. Two customers racing for the last unit: 1 order, stock 0 |
| Link crawl (admin, account, storefront) | 130 links, 0 errors, nothing new in the error log |
| Browser checks (real clicks) | Size guide dialog, checkout coupon (apply, invalid, remove), form memory after an error, address edit, profile save |

## 2. Implemented and verified in this phase

### Bugs fixed (all found during the audit or while testing the fixes)

| # | Problem | Fix | How verified |
|---|---|---|---|
| H1 | Customer Returns page crashed (500) | View got the wrong variable name | Test + live request (200) |
| H2 | "Notify me when back in stock" crashed (500), nothing saved | Method moved to the routed controller | Test (saved, lowercased, refused for in-stock sizes) |
| H3 | Checkout "Apply coupon" did nothing | Working coupon box inside checkout; total, discount and error update live | Test + browser (Rs. 890 off, total 8,010; bad code shows error and keeps the old coupon; Remove restores) |
| H4 | Profile page ignored password and email but said "Profile updated" | Two honest forms: profile, and change password (needs current password). Email shown read-only | Tests (wrong current password, short password, success, email and role cannot change) |
| H5 | Phone normaliser stripped the letter D instead of non-digits; lookups by number + phone failed across formats | Fixed; one `PakistaniMobile` rule accepts every common format; migration cleaned stored numbers | Tests for 6 formats; order lookup with a different format |
| H6 | Size guide button did nothing | Dialog with the real size table (also a link to the full page) | Browser (opens, shows 7 rows, locks scroll, closes on Escape) |
| H7 | Checkout forgot typed values after an error | Fields, province, city, payment method and terms are kept | Test + browser |
| NEW | **Saving a profile crashed (500) for every customer** (wrote a `gender` column that does not exist). Also on the live site | Removed the dead write | Test + browser. *Found only because of the new tests* |
| NEW | **Shared rate limit:** all numeric `throttle:N,M` routes used one counter per visitor, so a few cart actions could block registration, login or checkout with "429 Too Many Requests". Also on the live site | Each route has its own bucket | Test (15 cart actions then register and login work; repeated wrong passwords are still blocked) |
| NEW | Cancellation-request pages would crash (date field not cast) | Cast added | Test renders both screens; browser |
| M1 | No status emails | Customers are emailed when an order ships, is delivered or is cancelled (queued; failure never blocks the change) | Test (2 emails for ship + deliver, none for internal steps) |
| M2 | Cancellation was immediate for confirmed/processing orders | Pending: cancelled at once. Confirmed/processing: becomes a request staff approve or decline. Shipped or later: refused, points to returns | Tests (all four paths, stock restored on approval) |
| M3 | Search was substring only | Plurals, typo correction ("snekaer" shows sneakers, with a "Showing results for…" notice and an exact-search link), relevance order | Test + 10 live queries |
| M4 | No address editing | Edit and set default on saved addresses | Test + browser |
| M5 | Return form could not pick a replacement size or partial quantity; admin "restock" box ignored; duplicate requests possible | Size and quantity pickers; restock choice honoured; replacement must be the same product and in stock; one active request per item | Tests |
| M6 | No idempotency on checkout | Hidden key per checkout form; a second submit returns the same order | Test + parallel run |
| M7 | Coupon limit could be over-used by simultaneous orders | Re-checked under the row lock when the order is saved | Test |
| M8 | Admin order update could half-apply | All or nothing | Test |
| M9 | Guest "send me news" ignored | Added to subscribers | Test |
| M10 | COD fee mixed into "Shipping" | Stored separately and shown as its own line (page, account, admin, invoice, emails) | Test (totals add up) |
| M11 | Admin settings saved without validation | Every field validated; at least one payment method must stay on; WhatsApp, GA4 and pixel formats checked | Test + live check |
| M12, M14 | Wrong "exchange window" text; thank-you page claimed an email was sent | Reads the real setting; wording matches reality | Review |
| M13 | No reporting beyond the dashboard | **Reports page**: sales by day, category, top products, payment method, city, status, coupons, returns; date range; CSV download for each | Test + live request (all 8 CSVs) |
| Low | Story image had no admin field | Upload field in Settings | Code and page render |

### Customer capabilities, as brief item 2 asks

| Capability | Status |
|---|---|
| Browse products and categories | Verified (existing, re-crawled) |
| Search intelligently | Verified, improved this phase |
| Filter by price, size, colour, category, availability; sort | Verified (existing; the form fields match what the controller reads) |
| Product details, size and colour selection, per-size live stock | Verified (existing) |
| Add, update, remove; quantity limits | Verified (edge cases 0, negative, over stock, text, unknown, sold out) |
| Wishlist | Verified (existing; sign-in required) |
| Coupons | Verified, now also inside checkout |
| Checkout, confirmation, tracking, history | Verified end to end in the journey test |
| Registration, login, password recovery, profile, saved addresses | Verified (recovery tested in the earlier flow script and the reset email path) |
| Cancellation requests, returns, exchanges | Verified (this phase) |

### Journey test (brief section 8)

`test_full_customer_journey…` runs: search with a typo → product page → sold-out size refused → over-stock refused → add → change quantity → bad coupon → good coupon → register → checkout with saved address → thank-you page → confirmation email queued → order history and tracking → admin confirms → ships with courier and tracking number → customer sees the tracking number → admin delivers (COD marked paid) → shipped and delivered emails queued → customer review waits for approval → report shows the sale. **Passes.**

### Edge cases (brief section 8)

| Case | Result |
|---|---|
| Out-of-stock product | Refused with a clear message |
| Invalid / expired / over-limit coupon | Refused; over-limit also re-checked at order time |
| Incorrect quantities | Refused (0, negative, above 10, above stock, non-numeric) |
| Duplicate submissions | One order, one stock deduction |
| Failed payments | Staff can reject a bank-transfer receipt; the order is marked failed and the customer can upload again (existing, tested earlier) |
| Invalid addresses | Province, city, address length, phone, email all rejected server-side with no order and no stock change |
| Unauthorised admin access | Guest redirected, customer 403, other customers' orders 404, no-CSRF writes 419 |

## 3. What was already working and re-verified

Product, variant, stock and SKU management with bulk edit and CSV; inventory movements and history; low-stock alerts and back-in-stock emails; sale and regular prices; images and galleries; featured, best-seller and trending flags; orders with status history; bank-transfer receipt upload and verification; returns with photos; reviews with moderation; coupons; banners, homepage sections, menus, pages, journal, FAQs, testimonials; shipping rates by zone; staff accounts with roles and an activity log.

## 4. Remaining limitations (honest list)

1. **No online payment gateway.** Only Cash on Delivery and manual bank transfer. Card, JazzCash and EasyPaisa need merchant credentials and the provider's current API. The `PaymentGateway` interface is the extension point and nothing fake was added.
2. **No courier integration.** Staff type the courier and tracking number. `CourierProvider` is the extension point.
3. **Refunds are manual.** The system records the amount and marks the order refunded; money is returned outside the system.
4. **No separate "refund" payment record or partial-refund ledger.**
5. **Search is database matching, not a search engine.** Typo correction works on words the shop already uses; it will not understand synonyms.
6. **Email address change** is not self-service (needs support), by design, to avoid unverified changes.
7. **Return-window and policy text** in seeded pages ("7 days", "2–6 working days") is literal text; editing the setting does not rewrite those pages.
8. **No Content-Security-Policy header** (Alpine needs `unsafe-eval`). HSTS is already sent by the application on HTTPS; an earlier version of this line wrongly said it must be enabled on the host.
9. **Not tested:** real phones and other browsers, screen readers, load at scale, a real payment or courier, the live mail inbox for status emails, the OS reduced-motion setting.
10. Local database holds many test orders from this and earlier testing.

## 5. Production readiness: recommendations

**Done:** the shared rate-limit bug and the profile crash are fixed on the live site. The two new migrations (phone clean-up, order columns) are safe: they add columns and rewrite phone formatting only.

**Before real customers:**
1. Replace the demo products and photos; set real phone, WhatsApp and bank details in Settings.
2. Place one real COD order and confirm the confirmation email arrives; then ship it in admin and confirm the status email arrives.
3. Consider a daily database backup (20i offers one). HSTS is already sent by the application.
4. Review the seeded policy pages (returns, shipping, privacy, terms) with someone who can approve the wording.
5. Decide whether queued mail should stay synchronous (current live setting) or move to a worker; synchronous is simpler but slows checkout slightly if the mail server is slow.

**Next features worth building when ready:** a payment gateway once you have a merchant account; courier booking; abandoned-cart emails (the data is already collected); a proper refund ledger.
