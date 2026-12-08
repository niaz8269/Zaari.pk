# ZAARI Laravel Architecture Audit

Date: 2026-12-08. Method: reading the whole codebase, `artisan route:list`, `composer.json`/`package.json`, and measuring real pages (query counts per URL) on the local site. Nothing here is assumed: every number was counted.

This file is the "before" record. The outcome of each action is in section 10, written after the work was done.

## 1. Stack (what the project actually uses)

| Layer | Technology |
|---|---|
| Framework | Laravel 13.45, PHP 8.3 (live: 8.3.37 on 20i, Apache) |
| Database | MariaDB (local 10.4, live 10.x), InnoDB, utf8mb4 |
| Frontend | **Blade server-rendered views + Alpine.js 3 + Tailwind CSS 4**, built with Vite 8. Not React, Vue or an SPA |
| Admin | Custom Blade admin in the same app (`/admin`), plus a config-driven generic CRUD (`config/admin_resources.php`) |
| Runtime packages | `laravel/framework`, `laravel/tinker` only. **No third-party runtime dependencies** |
| Dev packages | phpunit 12, pint, pail, mockery, collision, faker, laravel/pao |
| JS packages | `alpinejs` (runtime); vite, tailwind, laravel-vite-plugin (build only) |
| Cache / session / queue | database drivers by default (live: sessions database, cache database, queue sync) |
| Mail | SMTP on the live site (20i mail, SPF + DKIM + DMARC set); `log` locally |
| Tests | PHPUnit 12 on in-memory SQLite (42 tests before this phase) |

## 2. Structure

| Area | Count | Notes |
|---|---|---|
| Routes | 112 (44 public, 16 authenticated customer, 52 admin) | `routes/web.php`, `routes/admin.php`; **no `/api` routes** |
| Controllers | 8 storefront + 10 admin | Largest: `ProductController` 319, `ShopController` 301, `AccountController` 256 lines |
| Services | 4 | `CartService` (252), `OrderService` (232), `InventoryService` (99), `ShippingService` (37) |
| Models | 35 | `$guarded = []` on 34; about 50 relationships; soft deletes on `Product` only |
| Middleware | 2 custom | `EnsureStaff` (role + permission), `SecurityHeaders` |
| Mailables | 4, all `ShouldQueue` | order placed, order status, back in stock, low stock |
| **Form Requests** | **0** | Validation is inline in controllers |
| **Policies / Gates** | **0** | Ownership is checked with `abort_unless($x->user_id === auth()->id(), 404)` |
| **Events / Listeners** | **0** | Mail is sent directly from `OrderService` |
| **Jobs / Notifications** | **0** | Only queued mailables |
| **Scheduled tasks** | **0** | `routes/console.php` holds only the sample command |
| Contracts | 2 | `PaymentGateway`, `CourierProvider` (extension points, deliberately not implemented) |
| Rules | 1 | `PakistaniMobile` |

### "API endpoints"
There is no public API. The storefront JSON endpoints are internal to the Alpine UI: `/cart/*`, `/wishlist/toggle`, `/search/suggest`, `/checkout/quote`, `/back-in-stock`, `/newsletter`. They return JSON when `Accept: application/json` and are CSRF-protected and rate-limited. API Resources are not needed until a real API exists.

## 3. What is good

- **Business logic is already in services**: price calculation, cart summary, shipping quotes, stock movement and order lifecycle are not in controllers.
- **Order placement is transactional**: order, items, stock deduction, coupon redemption, payment and status history are created in one `DB::transaction`; stock rows are locked (`lockForUpdate`) and cannot go below zero.
- **Server-side pricing**: the browser sends only `variant_id` and `quantity`; every price comes from the database (`CartService::summary`). Order items store a price snapshot.
- **Status transitions are a state machine** (`OrderService::changeStatus`) with history rows and stock side effects.
- Extension interfaces for gateways and couriers exist without fake implementations.
- Zero third-party runtime dependencies keeps the attack surface small.

## 4. Findings

Severity: **H** = affects correctness or security now, **M** = maintainability or risk, **L** = polish.

| # | Finding | Sev | Evidence |
|---|---|---|---|
| A1 | **Settings are read through the cache store on every call**, and with the database cache driver each `setting()` is an SQL query | H | 16 to 35 identical `select * from cache` queries per page; 51 queries on the home page |
| A2 | **N+1 on the product page**: each variant re-fetches its parent product | H | `select * from products where id = ?` repeated 12 times on one product page |
| A3 | No static-asset caching or compression on the live host | M | `/build/*.js` and `/uploads/*` return no `Cache-Control`/`Expires` and no `Content-Encoding` |
| A4 | Validation, authorization and domain logic mixed into fat controllers (`AccountController` holds the whole returns workflow; `ShopController` holds ~130 lines of search logic) | M | Controller sizes above |
| A5 | No Form Requests, no Policies | M | 0 files |
| A6 | Mail and side effects are called directly inside `OrderService`; adding SMS or WhatsApp later means editing the service | M | `Mail::to(...)->queue(...)` inside `place()` / `changeStatus()` |
| A7 | No scheduler: abandoned guest carts, failed jobs and password-reset tokens are never pruned | M | `routes/console.php`; 16 carts for 19 orders locally |
| A8 | Queue is `sync` on the live host, so checkout waits for the mail server | M | `QUEUE_CONNECTION=sync` in the live `.env` |
| A9 | Login rate limit is per IP only; the `login` named limiter (IP + email) is defined but unused | M | `AppServiceProvider` vs `routes/web.php` |
| A10 | Refunds cannot be recorded as payments (unsigned amount column, no kind) | M | See `ZAARI_DATABASE_AUDIT.md` |
| A11 | Lazy loading is not monitored, so N+1 regressions go unnoticed | L | No `preventLazyLoading` |
| A12 | `$guarded = []` on 34 models relies on controllers never passing raw request data | L | No `$request->all()` into create/update found; documented risk only |

## 5. Plan

| Action | Fixes | Risk |
|---|---|---|
| Memoise settings per request; do not hit the cache store per call | A1 | Low |
| Eager-set the variant's product relation | A2 | Low |
| `.htaccess`: far-future cache for fingerprinted `/build`, moderate cache for `/uploads`, gzip | A3 | Low (guarded by `IfModule`) |
| Introduce Form Requests for checkout, returns, address, profile | A4, A5 | Low (same rules) |
| Introduce Policies for orders, addresses, returns, used via `authorize()` | A5 | Low; existing ownership tests stay |
| `SearchService` and `ReturnService` extracted from controllers | A4 | Low; covered by tests |
| `OrderPlaced` / `OrderStatusChanged` events with queued listeners | A6 | Medium; behaviour kept, tests added |
| Scheduler: prune guest carts, failed jobs, reset tokens; optional queue worker | A7, A8 | Low; needs a cron entry on the host |
| Named login limiter (IP + email, plus IP overall) | A9 | Low |
| `payments.kind` column and refund records | A10 | Low, additive migration |
| Log lazy-loading violations outside production | A11 | None in production |
| Query-budget tests | A1, A2, A11 | None |

## 6. Not changed on purpose

- Blade + Alpine frontend and the visual design: unchanged.
- The generic admin CRUD: it works and is permission-checked; replacing it would be a rebuild.
- No API layer, no repositories: a repository layer over Eloquent adds code without adding safety here; services already isolate the business logic.
- No new runtime packages.

## 7 to 9. (Reserved: see the other audit files)

Database: `ZAARI_DATABASE_AUDIT.md`. Security: `ZAARI_SECURITY_AUDIT.md`. Test results: `ZAARI_TESTING_REPORT.md`.

## 10. Outcome (written after the work)

| # | Finding | Result |
|---|---|---|
| A1 | Settings hit the cache store on every call | **Fixed**: read once per request. Home 51 to 32 queries, admin settings 37 to 2. Guarded by a test |
| A2 | N+1 on the product page | **Fixed**: product page 55 to 23 queries, no repeated query. Guarded by a test |
| A3 | No static caching or compression | **Done**: `.htaccess` sets one-year immutable caching for `/build`, 30 days for images, and gzip. Not yet verified: `php artisan serve` ignores `.htaccess`, so this can only be checked on the live Apache host after deploy |
| A4, A5 | Fat controllers, no Form Requests or Policies | **Done**: 6 Form Requests (`PlaceOrder`, `StoreReturn`, `Address`, `UpdateProfile`, `UpdatePassword`, `StoreReview`), 2 Policies (`Order`, `Address`, returning 404 for foreign records), `ReturnService`, `SearchService`. `AccountController` 256 to 174 lines, admin `ReturnController` 76 to 52, `ShopController` loses its search block |
| A6 | Mail called directly in `OrderService` | **Done**: `OrderPlaced` and `OrderStatusChanged` events with two queued listeners; a failing listener never undoes the order or status change (tested) |
| A7 | No scheduler | **Done**: daily prune of abandoned guest carts, expired reset tokens and old failed jobs. **Needs one cron entry on the host** |
| A8 | Queue is `sync` on the live host | **Prepared**: when `QUEUE_CONNECTION` is not `sync` the scheduler runs the worker every minute. Not switched on live (needs the cron entry; recommendation below) |
| A9 | Login limit per IP only | **Done**: per account (5/min) plus per IP (20/min); tested |
| A10 | Refunds not recordable | **Done**: `payments.kind` and refund rows from `ReturnService`; capped at the amount charged; once only |
| A11 | No lazy-loading monitor | **Done**: logged outside production; three test suites assert there are no lazy loads on storefront, account and admin pages |
| A12 | `$guarded = []` | Documented; tests confirm customers cannot set role, status or payment status |

### Defects found while doing this (not in the original audit)

The generic admin CRUD (13 screens) returned HTTP 500 on every save, categories and testimonials had form fields with no database column, six resources had no working auto-slug, and the homepage-section edit page crashed. All fixed and covered by `AdminResourcesTest`. See `ZAARI_TESTING_REPORT.md` section 4.

### Recommendations that remain (need a decision or an action on the host)

1. **Add the cron entry** `* * * * * php /home/.../zaari/artisan schedule:run` in 20i (Scheduled Tasks).
2. After that, set `QUEUE_CONNECTION=database` on the live `.env` so checkout no longer waits for the mail server.
3. Set `CACHE_STORE=file` on the live `.env`: the database cache store costs an SQL query per cache read.
4. Controllers `ProductController` (319 lines) and the checkout/cart controllers could still be thinned further; nothing is broken there.
