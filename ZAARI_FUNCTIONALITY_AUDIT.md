# ZAARI Functionality Audit (Phase 4, before fixes)

Date: 2026-12-08. Scope: whole repository (storefront, admin, backend, schema, auth, integrations).
Method: reading every controller, service, route and view; a read-only scan of all Blade/JS for dead UI; then live tests against the running app (HTTP, real sessions, parallel requests). Every item marked **Verified** was reproduced on the running site; items marked **Read** come from code reading only.

Fixes for everything marked "Fix" are tracked in `ZAARI_FEATURE_STATUS.md` once done. This file is the starting-point record and is not edited afterwards.

## 1. What already works (verified)

| Area | Evidence |
|---|---|
| Browse, category, collection, product pages, quick view | 200 on all; data from database |
| Filters (price, size, colour, material, category, gender, sale, in stock) and sorting | Controller reads every filter the form sends; facets built from real variants |
| Cart: add, update, remove, quantity limits | Quantity 0, -3, 9999, "abc", unknown variant, out-of-stock variant all rejected with clear messages (HTTP 422) |
| Stock safety | Row-locked adjustments; two customers racing for the last unit produced exactly one order and stock 0 |
| Coupons in the bag | Invalid code and expired code rejected; valid code gives the correct discount; limits and per-user rules exist in `Coupon::evaluate` |
| Checkout validation | Bad phone, bad province, short address, missing terms, unknown payment method, bad email: all rejected server-side; missing CSRF token gives 419 |
| Output escaping | `<script>` in the customer name is escaped on tracking page and admin order page |
| Orders | Transactional placement, price snapshot, status history, stock deduct/restore, COD and bank transfer, receipt upload (PHP file refused) |
| Double submit | Same cart posted twice at once produced one order and one stock deduction in the trial |
| Access control | Guests redirected from admin and account; customers get 403 on admin; another customer's order returns 404; bad tracking token 404; PUT without CSRF 419; payment proofs 403 for customers |
| Admin | Products and variants, bulk edit, CSV import/export, inventory with history, orders and payments, returns, customers, reviews, coupons, banners, homepage sections, menus, pages, journal, FAQs, testimonials, shipping rates, settings, staff and roles, activity log |
| Roles | Staff roles limit which admin areas open (tested earlier with a staff account: 200 on allowed, 403 on others) |
| Hardcoded data | None found in views; home, cards, reviews, testimonials, free-shipping threshold all read the database |

## 2. Broken or non-functional (found)

### High (customer-visible failure)

| # | Finding | Evidence | Status |
|---|---|---|---|
| H1 | Customer **Returns page crashes (HTTP 500)**; it is also where a submitted return redirects | `/account/returns` → "Undefined variable $requests" (controller passes `$returns`). **Verified** | Fix |
| H2 | **"Notify me when back in stock" crashes (500)** and saves nothing | Route points at `CartController::backInStock`, which does not exist. **Verified** | Fix |
| H3 | **Checkout "Apply coupon" button does nothing** | The input and button use `form="couponForm"` but no such form exists. Coupons only work from the bag page. **Verified** | Fix |
| H4 | **Profile page: password and email fields are silently ignored**, yet the page says "Profile updated" | `updateProfile` validates only name, phone, gender, marketing. The password route exists but no view links it. **Verified** | Fix |
| H5 | **Phone normaliser is wrong**: `preg_replace('/D/')` removes the letter D, not non-digits | `+923001234567` → `0+923001234567`; `0092 300-1234567` → `0 300-1234567`. Order lookup by number + phone fails when the format differs from what was stored. **Verified** | Fix, plus clean stored numbers |
| H6 | **Size guide button on the product page does nothing** | Dispatches an event nobody listens for; the size-table partial is never included. **Verified** (grep) | Fix |
| H7 | **Checkout forgets what the customer typed after a validation error** (name, phone, address, city, province, payment method) | Fields use profile defaults instead of `old()`. **Verified** (grep, `old()` count 0) | Fix |

### Medium (wrong behaviour or missing business logic)

| # | Finding | Status |
|---|---|---|
| M1 | Customers never receive status emails: `OrderStatusMail` exists but nothing sends it (no shipped, delivered or cancelled email). **Verified** (grep) | Fix |
| M2 | Cancellation is immediate for any pre-shipping status, including orders already confirmed/processing. The brief asks for cancellation *requests* | Fix: pending cancels at once; confirmed/processing becomes a request for staff |
| M3 | Search is plain substring matching: typos ("snekaer", "sneeker", "lofer", "sandle") and plurals ("black sneakers") return nothing; no relevance order, no "did you mean". **Verified** | Fix |
| M4 | Customers cannot edit saved addresses or change the default (`updateAddress` exists without a route or UI) | Fix |
| M5 | Return/exchange form cannot pick a replacement size or a partial quantity; admin "restock" checkbox is ignored (always restocks) | Fix |
| M6 | Checkout: no server-side idempotency key. The double-submit trial passed, but only the cart-already-cleared check protects against a truly simultaneous second request | Fix (hardening) |
| M7 | Coupon usage limit is checked when the coupon is applied, not again under lock when the order is saved, so a limited coupon could be over-used by simultaneous orders | Fix |
| M8 | Admin order update can half-apply: courier/tracking/note are saved even when the status change is refused | Fix |
| M9 | Guests who tick "send me news" at checkout are never added to subscribers | Fix |
| M10 | Order "shipping" figure includes the COD fee; the thank-you and account pages label it "Shipping" | Fix: store the COD fee separately |
| M11 | Admin settings are saved without validation (emails, URLs, selects) | Fix |
| M12 | Bag page shows "exchange window 7 days" from a setting that does not exist; the real setting is `return_window_days` | Fix |
| M13 | Admin reporting is limited to the dashboard (revenue, orders, best sellers, stock). No breakdown by category, payment method or city and no report export | Fix: add a Reports page with CSV |
| M14 | Thank-you page says "a confirmation has been sent" even when no email was given or the mailer is not configured | Fix: only when an email address exists; wording matches reality |

### Low

- Dead or duplicate controller code in `AccountController` (unused wishlist, password view, stats) → remove.
- `brand_story_image` has no admin field → add.
- Seeded policy pages say "7 days" and "2–6 working days" as literal text, which will not follow settings (editable by admin; documented).

## 3. Limitations that are design decisions, not bugs

- **Payments:** only Cash on Delivery and manual Bank Transfer (receipt upload, staff verification). No online gateway: that needs merchant credentials and the provider's current API. `app/Contracts/PaymentGateway.php` is the extension point; nothing fake was added.
- **Couriers:** staff type the courier and tracking number by hand. `CourierProvider` is the extension point.
- **Refunds:** recorded and the order marked refunded; money is returned manually outside the system.
- **Email:** works through SMTP on the live site (SPF, DKIM, DMARC set). Locally mail goes to the log.

## 4. Security and performance review

| Check | Result |
|---|---|
| CSRF on every form and AJAX call | Present (forms checked by scan; token-less POST gives 419) |
| Server-side validation | Present on checkout, cart, account, returns, admin product forms; **missing on admin settings (M11)** |
| Authorization | Role-based middleware on every admin route group and per-resource permission; ownership checks on account orders and returns |
| Rate limits | Checkout 10/min, cart 60/min, login 8/min, register 6/min, reset 5/min, coupon 20/min, search suggest 120/min |
| Uploads | Receipts and return photos stored on the private disk; type and size limits; a PHP file renamed to .jpg was refused |
| Security headers | `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy` present. **No Content-Security-Policy** (Alpine needs `unsafe-eval`, so a strict policy is not possible without switching Alpine builds); HSTS is not sent by the app (enable on the host) |
| Sensitive data | Passwords hashed; `.env`, `vendor`, logs not web-reachable on the live site |
| Query load | `/shop` runs 32 queries (eager-loaded, no N+1 pattern seen); facets cached 5 minutes. Indexes exist on status, placed_at, phone, slugs, SKUs |
| Emails | Order confirmation and low-stock/back-in-stock mails exist; status emails missing (M1) |
