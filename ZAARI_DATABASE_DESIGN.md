# ZAARI Database Design

MySQL/MariaDB, InnoDB, utf8mb4. Migrations in `database/migrations/2026_12_08_00000{1,2,3}_*.php`. Seeder: `database/seeders/DatabaseSeeder.php` (admin user, options, size guides, categories, demo products, shipping rates, pages, menus, homepage).

## Catalogue

| Table | Purpose | Key columns / constraints |
|---|---|---|
| `categories` | Nested categories | `parent_id` (self FK), `slug` unique, `size_guide_id`, `option_type_ids` JSON |
| `collections`, `collection_product` | Curated groups | pivot PK (collection, product) |
| `option_types` | Size, Color, Material, Fit... | `slug` unique, `display` (button/swatch/select) |
| `option_values` | 40, Black, Leather... | unique (`option_type_id`, `slug`), `hex` for colours |
| `size_guides` | Per category/product charts | `columns` and `rows` JSON |
| `products` | Sellable style | `sku` unique, `slug` unique, `price`, `sale_price`, sale window, `status`, flags, `specs` JSON, SEO fields, soft deletes, `sold_count`, rating cache |
| `product_variants` | Size/colour combination | `sku` unique, `stock`, `low_stock_threshold`, optional price overrides, index (`product_id`, `is_active`) |
| `option_value_product_variant` | Variant ↔ option values | PK (variant, option_value), index on option_value |
| `product_images` | Gallery | `color_value_id` links an image to a colour, `position` |
| `inventory_movements` | Stock ledger | `change`, `stock_after`, `type`, `reference`, `user_id`; index (variant, created_at) |
| `stock_notifications` | Back-in-stock requests | unique (variant, email), `notified_at` |

## Commerce

| Table | Purpose | Notes |
|---|---|---|
| `carts`, `cart_items` | Persistent carts | token cookie, optional `user_id`, unique (cart, variant) |
| `wishlists` | Saved products | unique (user, product) |
| `addresses` | Customer address book | province, city, phone |
| `shipping_rates` | Region rates | province/city nullable, `priority`, `free_over`, ETA range |
| `coupons`, `coupon_redemptions` | Promotions | type, value, min subtotal, max discount, global and per-customer limits, date window |
| `orders` | Order header | `number` unique, `tracking_token` unique, shipping address snapshot, money columns, `payment_method`, `payment_status`, `status` (indexed), `stock_deducted`, `placed_at` |
| `order_items` | Line snapshots | name, SKU, size, colour, unit/original price, qty; variant FK is `nullOnDelete` so history survives catalogue changes |
| `order_status_histories` | Audit of status changes | user, note |
| `payments` | Payment attempts | method, amount, status, `proof_path` (private disk), verified by/at |
| `reviews` | Product reviews | `status` moderation, `is_verified_purchase`, `order_item_id` |
| `return_requests`, `return_request_items` | Returns and exchanges | type, status, reason, `photos` JSON (private disk), refund amount, `exchange_variant_id` |

## Content and operations

`settings` (key/value), `pages`, `posts`, `faqs`, `testimonials`, `banners`, `homepage_sections` (ordered, JSON config), `menu_items`, `newsletter_subscribers` (separate email and WhatsApp consent, `token` for one-click unsubscribe), `admin_activity_logs`, plus Laravel's `users` (extended with `phone`, `role`, `is_active`, `marketing_consent`, `admin_notes`), `sessions`, `cache`, `jobs`, `password_reset_tokens`.

## Integrity rules

- Monetary values are unsigned integer rupees.
- Stock cannot go negative: enforced in `InventoryService` under a row lock; order placement re-checks under lock.
- Deleting a product soft-deletes it; variants, images and orders are preserved.
- Deleting a user sets `orders.user_id` to null (guest-style) rather than removing orders.

## Known gaps

No database-level CHECK constraint on `stock >= 0` (MariaDB/MySQL version dependent); the application layer enforces it. Full-text search is not used; search is LIKE-based, which is adequate for a few thousand products and should be replaced by Scout/Meilisearch beyond that.
