# ZAARI Database Audit

Date: 2026-12-08. Source: `information_schema` of the local MariaDB 10.4 database plus the migration files. Counts are measured, not estimated.

## 1. Overview

46 tables, all InnoDB, utf8mb4_unicode_ci, **44 foreign keys**, unique constraints on every business identifier, money stored as integer rupees (no floating point). No orphaned rows, no negative stock, and every order total reconciles (`subtotal - discount + shipping + cod_fee = total`).

## 2. Coverage of the required e-commerce entities

| Required | Table(s) | Verdict |
|---|---|---|
| Products | `products` (soft-deleted, unique `sku`/`slug`) | Good |
| Categories | `categories` (self-parent), `category_product` pivot | Good |
| Product images | `product_images` (per colourway via `color_value_id`) | Good |
| Variations, sizes, colours | `option_types`, `option_values`, `product_variants`, pivot `option_value_product_variant` | Good: generic and extensible |
| SKUs | `products.sku`, `product_variants.sku` (both unique) | Good |
| Inventory | `product_variants.stock`, `inventory_movements` (every change, reference, user) | Good, **no database-level non-negative guard** |
| Customers | `users` (role, active flag, consent) | Good |
| Addresses | `addresses` (cascade with user) | Good |
| Carts and items | `carts` (token, user, coupon), `cart_items` (unique cart+variant) | Good |
| Wishlists | `wishlists` (unique user+product) | Good |
| Orders and items | `orders`, `order_items` (price/name/SKU snapshot, FKs `SET NULL` so history survives product deletion) | Good |
| Status history | `order_status_histories` | Good |
| Payments | `payments` | **Gap: cannot hold a refund** |
| Coupons | `coupons`, `coupon_redemptions` | Good |
| Discounts | on `orders.discount` + coupon; sale prices on product/variant | Good |
| Shipping methods | `shipping_rates` (zone, ETA, free-over, priority) | Good |
| Reviews | `reviews` (verified purchase link, moderation status) | Good |
| Returns and refunds | `return_requests`, `return_request_items`, `return_requests.refund_amount` | Returns good, **refund not recorded as a money movement** |

## 3. Foreign keys and delete rules (verified)

Customer-owned data cascades with the user (`addresses`, `wishlists`). Audit-style data keeps the row and nulls the user (`orders`, `return_requests`, `reviews`, `inventory_movements`, `payments.verified_by`, `admin_activity_logs`). Order history survives product deletion (`order_items.product_id/variant_id SET NULL`). Deleting an order cascades its items, history and payments only. These are the right choices.

Only two `*_id` columns lack a foreign key: `sessions.user_id` (Laravel's own table, intentional) and `admin_activity_logs.subject_id` (polymorphic, intentional).

## 4. Indexes

Every foreign key has an index. Uniques exist on `orders.number`, `orders.tracking_token`, `orders.idempotency_key`, `products.sku/slug`, `product_variants.sku`, `coupons.code`, `carts.token`, `newsletter_subscribers.email/token`.

**Missing composite indexes for queries the app actually runs:**

| Query | Needed index |
|---|---|
| Customer order history `where user_id order by placed_at` | `orders (user_id, placed_at)` |
| Admin order list by status and date | `orders (status, placed_at)` |
| Storefront listing `where status='active' order by published_at` | `products (status, published_at)` |
| Approved reviews per product | `reviews (product_id, status)` |
| Low-stock and in-stock filters | `product_variants (is_active, stock)` |
| Per-user / per-phone coupon limits | `coupon_redemptions (coupon_id, user_id)`, `(coupon_id, phone)` |

## 5. Constraints

| Finding | Severity | Action |
|---|---|---|
| **D1** Stock can only reach zero through code (`InventoryService` refuses below 0), but the database would accept `-5` from any other path (admin SQL, import bug, future code) | Medium | Add `CHECK (stock >= 0)` on MySQL/MariaDB (additive; skipped on SQLite used in tests) |
| **D2** Prices, quantities and discounts have no `CHECK >= 0`; unsigned integer columns already block negatives for most | Low | Add `CHECK (quantity >= 1)` on `order_items` and `cart_items`; unsigned already covers prices |
| **D3** `payments.amount` is unsigned and there is no `kind`, so a refund cannot be stored. Today a completed return only sets `payment_status = 'refunded'` and `refund_amount` | Medium | Add `payments.kind` (`payment` or `refund`); record refunds as rows |
| **D4** `orders.email` has no index although it is searched and used for guest lookups | Low | Add index |
| **D5** Guest carts and their items are never deleted | Medium | Scheduled prune (30 days of inactivity, with no user) |
| **D6** Legacy orders placed before Phase 4 keep the COD fee inside `shipping` (`cod_fee = 0`); totals still reconcile | Info | Not rewritten (would change history); documented |

## 6. Transactions and consistency

- Order placement, status changes, payment verification, stock adjustments and return completion all run in transactions; stock rows are locked with `lockForUpdate`.
- Idempotency: `orders.idempotency_key` is unique; a unique-violation race returns the original order.
- Coupon usage is re-checked under lock before increment.
- **Verified by test and live parallel requests**: two customers racing for the last unit produce one order; one cart submitted twice produces one order.

## 7. Data design notes

- Money is integer PKR. Correct for a market without sub-rupee prices; revisit only if paisa are ever needed.
- `payment_status` and `status` are strings validated in code against `config/zaari.php`; a database `ENUM` was avoided on purpose (cheaper to extend).
- `meta`, `photos` use JSON text columns; fine at this scale.
- Two columns hold return status values and a comment says `complete` while code uses `completed`; the code is authoritative (tests pass), only the comment is stale.

## 8. Plan (additive migrations only, nothing destructive)

1. One migration: the composite indexes in section 4, `orders.email`, and the CHECK constraints D1 and D2 (driver-guarded).
2. One migration: `payments.kind` (default `payment`) and an index; refunds recorded when a return with a refund amount is completed; admin order page shows them.
3. Scheduled prune of stale guest carts (D5).

## 9. Outcome

Recorded in `ZAARI_TESTING_REPORT.md` and the "Outcome" section of `ZAARI_LARAVEL_ARCHITECTURE_AUDIT.md`.

## 10. Outcome (written after the work)

Migration `2026_12_10_000001_indexes_constraints_and_refund_kind` (additive, reversible) added:

- Composite indexes: `orders (user_id, placed_at)`, `orders (status, placed_at)`, `orders (email)`, `products (status, published_at)`, `reviews (product_id, status)`, `product_variants (is_active, stock)`, `coupon_redemptions (coupon_id, user_id)` and `(coupon_id, phone)`, `payments (order_id, kind)`.
- `CHECK` constraints on MySQL/MariaDB: `product_variants.stock >= 0`, `order_items.quantity >= 1`, `cart_items.quantity >= 1`. Verified: a direct `UPDATE ... stock = -1` is rejected by the database. (Skipped on SQLite, which cannot add constraints with ALTER and is only used by the tests.)
- `payments.kind` (`payment` or `refund`), default `payment`. Refunds are recorded from the returns workflow, capped at the amount charged.
- Scheduled prune of abandoned guest carts (D5).

D6 (legacy orders with the COD fee inside shipping) is intentionally left as history. D4 (`orders.email`) is done.

Orphan check after the work: still no orphans, no negative stock. The admin forms also lost two fields with no column (`categories.gender`, `testimonials.position`) rather than inventing columns nothing reads.
