# ZAARI Feature Roadmap

Features were scored on customer experience, conversion potential, business value, ease of use, mobile usability, operational efficiency, development cost and scalability. Inspiration cites the reference sites in `ZAARI_COMPETITOR_RESEARCH.md` (only features actually observed there are credited). "Built" means implemented and exercised in this repository; see `ZAARI_PROGRESS.md` for test status.

## Priority 1: launch features

| Feature | Status | Why | Inspiration / notes |
|---|---|---|---|
| Premium responsive storefront | Built | Brand credibility is the product | Brand sites' gender-first navigation |
| Dynamic catalogue, categories (nested), collections | Built | Admin-managed, no hardcoding | Common pattern |
| Variants: size × colour, own SKU and stock | Built | Footwear lives and dies on size availability | ECS and ThriftShoes.pk size chips |
| Size-level inventory with movement history | Built | Accuracy, audit trail, restoration on cancel | Operational requirement |
| Search with suggestions, SKU search, thumbnails, no-results state, popular searches | Built | Fast path to product | Sunday Bazar, Valencia |
| Filters (size in stock, colour, price, gender, sale, in stock) and sorting | Built | Size-in-stock filter reduces dead-end browsing | Urbansole |
| Product page: gallery, zoom, lightbox, colour-linked images, size guide, delivery and exchange info, reviews | Built | Confidence without a store visit | Valencia review prominence (adapted: real reviews only) |
| Wishlist (account-based) | Built | Retention; weak on competitors | Sunday Bazar, ThriftShoes.pk |
| Cart (persistent via cookie, merged on login), drawer + page | Built | Convert and recover | Common |
| Guest checkout, customer accounts | Built | Low friction | Common |
| Cash on Delivery, bank transfer (with receipt upload and staff verification) | Built | COD is universal in Pakistan | Nearly all sites |
| Pakistani phone validation, province/city selection, region shipping rates, delivery estimate | Built | Local fit | Buy Original city-based estimates |
| Coupons (percent, fixed, free shipping, limits, dates) | Built | Promotions | Prepaid incentives seen on several sites |
| Admin dashboard, orders, customers, products, inventory, CMS, settings, roles | Built | Operate without code | n/a |
| SEO: URLs, titles, meta, canonical, sitemap, robots, Product/Breadcrumb/Organization/FAQ schema, Open Graph | Built | Organic acquisition | n/a |
| Customer notifications | Partly | Order placed / status emails are sent through Laravel Mail; the mail driver is `log` until SMTP is configured | n/a |

## Priority 2: commercial features

| Feature | Status | Notes |
|---|---|---|
| Quick view | Built | Valencia, ECS |
| Recently viewed, related products | Built | Session-based recently viewed |
| Back-in-stock notifications | Built | Email capture per size; sent when stock returns. Encore has back-in-stock |
| Low-stock indicator (real counts only) and admin low-stock email | Built | No fake urgency: indicator uses actual per-size stock and the variant's threshold |
| Customer reviews, verified-purchase badge, moderation | Built | Only customers with a delivered order can review |
| Returns and exchanges: customer request with photos, admin review, restock, replacement size | Built | Window and on/off configurable |
| Bulk operations: product status, featured, sale %, CSV import/export, bulk stock | Built | Admin |
| Abandoned carts | Partly | Listing for admins plus WhatsApp link for consenting signed-in customers. Automated recovery email/WhatsApp is not built |
| Advanced sales analytics | Partly | Dashboard with date range, revenue, AOV, best sellers, trend. No cohort or funnel reports |
| Customer segmentation | Built (computed) | VIP, repeat, new, no orders, marketing consent |
| WhatsApp | Built (links only) | Floating button, product "ask us", order message links. The WhatsApp Business API (automated notifications) is not connected: it needs Meta credentials |
| Product bundles | Not built | Deferred: low value for a small initial catalogue |
| Personalised recommendations | Not built | "Related" and "recently viewed" only |
| Advanced campaigns / email and WhatsApp campaign sending | Not built | Foundation exists: consent flags, unsubscribe tokens, exportable list |

## Priority 3: future-ready

The schema and code are prepared but nothing is built for: loyalty and referral (add tables referencing `users` and `orders`; coupon engine already supports per-user limits), affiliate, AI recommendations (view and sold counts are tracked), multiple warehouses (inventory is isolated behind `InventoryService`; add a `warehouse_id` to stock rows), multi-currency (prices are integer rupees in one place; introduce a money helper), multi-language, mobile apps (controllers are thin; services are reusable behind a future `/api`), payment and courier integrations (`App\Contracts\PaymentGateway`, `App\Contracts\CourierProvider`).

## Deliberately excluded

Condition grading and single-item inventory (resale only), COD surcharge by default (setting available, default 0), instalment plans, product comparison, fake urgency, fabricated reviews or testimonials.
