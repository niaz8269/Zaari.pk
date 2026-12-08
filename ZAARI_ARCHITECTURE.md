# ZAARI Architecture

## Stack decision

Laravel 13 (PHP 8.3), MySQL/MariaDB, Blade views, Alpine.js, Tailwind CSS 4 built with Vite.

**Why Blade + Alpine rather than Livewire, React or Next.js**

- Storefront SEO and first paint matter most; server-rendered HTML gives both with no hydration cost.
- The interactive parts (variant picker, cart drawer, quick view, live search, wishlist) are small and map to a handful of JSON endpoints plus Alpine components (`resources/js/app.js`, about 150 lines, 20 KB gzipped JS in total).
- One deployable, one language on the server, and no separate API to secure. Controllers are thin and business rules live in services, so a JSON API for a future mobile app can be added on the same services.

## Layout

```
app/
  Contracts/        PaymentGateway, CourierProvider (extension points, no implementations)
  Http/Controllers/ Storefront controllers; Admin/* for the back office
  Http/Middleware/  EnsureStaff (role/permission), SecurityHeaders
  Mail/             Order placed, order status, back in stock, low stock
  Models/           Eloquent models (guarded, explicit casts)
  Services/         CartService, OrderService, InventoryService, ShippingService  <- all business rules
  Support/          Media (URL resolution), Admin (activity log)
config/zaari.php            provinces/cities, role permissions, setting defaults
config/admin_resources.php  declarative CRUD definitions for simple admin resources
routes/web.php, routes/admin.php
resources/views/            layouts, partials, shop, account, auth, pages, admin
```

## Key design decisions

1. **Flexible catalogue (footwear-first, not footwear-only).** Products attach to categories; options are data (`option_types`, `option_values`: Size, Color, Material, Fit...), and each variant links to any set of option values. Category-specific attributes live in `products.specs` (JSON), shown in a generic "Details" list. Adding clothing means adding option values (S/M/L, Fabric) and a size guide, with no code change. Size guides are per category or per product.
2. **Inventory is a ledger.** Stock lives on `product_variants.stock`; every change goes through `InventoryService::adjust()` which locks the row (`FOR UPDATE`), refuses negative stock, and writes `inventory_movements` (change, stock_after, type, reference, user). Types: initial, adjustment, sale, cancel_restore, return_restock, import.
3. **Order placement is one transaction.** `OrderService::place()` re-validates the cart, re-checks each variant under row lock (prevents overselling under concurrency), writes order, items (snapshots of name, SKU, size, colour, price), payment record, coupon redemption and stock deduction, or rolls back everything.
4. **Stock policy is a setting.** `stock_deduct_on = placement` (default) or `confirmation`. Cancelling restores stock only if it was deducted, exactly once (`orders.stock_deducted`).
5. **Payments are never faked.** COD becomes paid when marked delivered. Bank transfer stays `awaiting_verification` until staff verify against the bank statement. Online gateways are an interface only; verification must come from the provider's server-to-server callback.
6. **Prices** are integer rupees. A product has regular and optional sale price (with optional start and end date); a variant may override either. The effective price is computed in one place (`ProductVariant::current_price`).
7. **Settings** are key/value rows with defaults in `config/zaari.php`, cached forever and flushed on save.
8. **Roles and permissions.** `users.role` is one of customer, staff, manager, admin; role → permission map in `config/zaari.php`; routes use `staff:<permission>`. `role` and `is_active` are not mass-assignable, which is covered by a test.
9. **Caching.** Laravel 13's cache store only unserialises scalars and arrays, so models are never cached; only plain arrays (facets, popular searches) and settings are.
10. **Media.** Uploads go to the `public` disk; sensitive uploads (payment receipts, return photos) go to the private `local` disk and are served only through authenticated admin routes. `Media::url()` resolves paths, with a branded SVG placeholder (`/placeholder/{hex}.svg`) for seeded demo products.

## Security controls

CSRF on all forms and AJAX (token header), validated input everywhere, parameterised queries via Eloquent, Blade escaping (raw HTML only for admin-authored product, page and post content), hashed passwords with Laravel defaults, session regeneration on login/logout, login and form rate limits, checkout rate limit, upload mimetype and size validation, private storage for sensitive files, security headers, admin activity log, uniform password-reset response (no account enumeration), role middleware on every admin route.

## Performance

Server-rendered pages, eager loading on listings, indexed lookups, pagination (12 per page), lazy-loaded images with width/height, hashed and minified assets, Alpine only. Not yet done: image resizing and WebP/AVIF conversion (the local PHP has no GD; see `ZAARI_PROGRESS.md`), HTTP caching headers for pages, CDN. These are straightforward at deployment (enable GD/Imagick, use a CDN or an image service).

## Frontend / backend boundary

There is no separate API. JSON endpoints exist only for UI behaviour: `/cart/add|update|remove`, `/cart/drawer` (HTML fragment), `/search/suggest`, `/wishlist/toggle`, `/back-in-stock`, `/checkout/quote`, `/product/{slug}/quick` (HTML fragment).
