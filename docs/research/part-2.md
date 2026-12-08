# ZAARI Reference Research - Part 2 (sites 9-16)

Method: WebFetch of homepage plus whichever collection/PDP pages loaded. Many follow-up fetches returned HTTP 429 (rate limiting, Retry-After 60s) even after retries, so collection filters, PDP selectors and cart/checkout were mostly NOT verified. Cart/checkout were not reachable by fetch on any site. "Not verified" means not seen in fetched content, not proven absent. Fetch output is a text conversion, so JS-rendered widgets (filters, wishlist) may be missed.

---

## 9. Valencia Pakistan (valenciapakistan.com) - women's footwear
- **Platform:** Shopify (footer credit, /cdn/shop/ paths).
- **Homepage:** announcement bar (free shipping on two pairs), sale banner, influencer-trust strip, New Arrivals / Sale / Best Sellers (4 products each), photo review cards with rating summary, blog "success stories".
- **Nav:** New Arrivals, Footwear dropdown (Slippers, Heels, Mules/Pumps, Sandals), Sale, Under-1199 price collection, Everyday Comfort, Reviews page, Track Order.
- **Card:** badge (Sale / Sold out), review count, struck-through price + sale price.
- **PDP (one page seen):** sizes 36-41 listed with sold-out state per size; shipping "calculated at checkout"; very large review base (about 13.7k, around 88% five-star) with size-accuracy comments; links to size chart, returns, shipping, tracking.
- **Trust:** review volume, physical Karachi store address, size chart, exchange policy.
- **Not verified:** filters/sort, COD, wishlist (none seen), checkout.
- **Strengths:** review-led social proof as a first-class page; price-band collections; per-size sold-out display.
- **Weaknesses:** no payment/COD info on seen pages; no wishlist seen.
- **ZAARI:** Adopt reviews page + photo reviews, price-band collections, per-size sold-out. Adapt "buy two" shipping promo only if margin allows.

## 10. LOGO (logoofficial.com) - men's footwear
- **Platform:** Not stated; Shopify-style URLs (/collections/.../products/...).
- **Homepage:** full-width promo, New In, Men, Active, Kids, Fragrance, Accessories, Online Exclusive, About, app download, rating.
- **Nav:** two-level menu by type (Loafers & Lace Up, Casuals & Slip-Ons, Sandals, Slippers, Active); Kids by school/sandals.
- **Card:** two images (hover swap), Quick view, Sale badge with "Save %", Sold Out label; collection shows product count (e.g. 329).
- **Trust:** 4.6/5 from 4,361 reviews, mobile apps, Lahore address, store locator, order tracking. Card logos (Amex, Mastercard, Visa). COD not mentioned on homepage.
- **Not verified:** filters, PDP (429), checkout.
- **Strengths:** clear type taxonomy; hover image and quick view; app + store locator.
- **Weaknesses:** no wishlist seen; COD not visible.
- **ZAARI:** Adopt type-based taxonomy, hover second image, quick view, saving-% badge. Ignore fragrance/accessory sprawl.

## 11. Hush Puppies Pakistan (hushpuppies.com.pk)
- **Platform:** Shopify-like (URL patterns); not confirmed.
- **Homepage:** announcement bar, clearance banner, Men/Women/Kids tiles, Best Sellers, New In Women, School Shoes promo, newsletter, Instagram grid, testimonials.
- **Nav:** New Arrivals, Men, Women, Kids, Accessories, Best Sellers, Clearance; dropdowns by type (Formals, Sandals, Heels).
- **Card:** Save-% badge, Quick View and Choose options buttons, text colour options, "free shipping on prepaid" note.
- **Checkout/payments (from site text):** COD carries a PKR 299 shipping fee; prepaid ships free; JazzCash/Visa/Mastercard logos; "buy now pay later" mention. Sale items non-exchangeable.
- **Not verified:** filters, PDP size/colour (429), wishlist (none seen).
- **Strengths:** prepaid incentive vs COD fee; explicit helpline hours.
- **Weaknesses:** harsh sale no-return rule; colour as text only.
- **ZAARI:** Adapt prepaid-incentive / COD-fee model; adopt Quick View. Ignore blanket no-exchange on sale.

## 12. Khazanay (khazanay.pk) - pre-loved footwear
- **Platform:** Shopify-like (asset paths).
- **Homepage:** hero banners (separate mobile/desktop), Men/Women/Kids, Store Returns, Top Searched, **Shop by Condition** (Premium+, Premium, Excellent, Very Good, Store Returns), Shop by Brand.
- **Nav/search:** image tiles (incl. Orthopedic, Boots); search page; separate account subdomain.
- **Trust:** Used-product disclaimer, Condition Guide page, size chart, returns/shipping policy, Karachi store; Visa/Mastercard listed, COD not mentioned.
- **Not verified:** cards, filters, PDP, cart (429).
- **Strengths:** condition as a top-level entry point; dedicated disclaimer and guide.
- **Weaknesses:** no product cards on home; tile links not exposed.
- **ZAARI:** Not resale; adapt only "Top Searched" shortcuts and a clear materials/care guide page. Ignore grading.

## 13. Thrifted Era (thriftedera.pk) - graded resale sneakers
- **Platform:** Not detectable; custom-looking (/shop, /grades).
- **Homepage:** story-led hero, featured "case file" (grade, tread %, inspection date), brand tiles, process steps (sourced, graded, listed), promise cards, newsletter. Several sections showed empty placeholders at fetch time.
- **Nav:** Shop (Men/Women/Slides), Brands, Guide, Track order, cart. Nine-tier grade menu (Premium Plus to C).
- **Listing:** Refine panel (collection, grade); sorts Newest / Price asc / Price desc; Available vs Matching counters. Listing was empty (0).
- **Trust:** public grade guide, per-pair photos and notes, chain-of-custody, WhatsApp close; COD stated available, flat nationwide delivery.
- **Strengths:** unusually transparent per-item data; "one-of-one" framing.
- **Weaknesses:** empty states live; grade meanings not loaded in fetch.
- **ZAARI:** Adapt process storytelling (craft steps, QC) and per-item spec panel; ignore grading.

## 14. Encore (encore.pk)
- **Platform:** Shopify.
- **Homepage:** trending search chips, popular/featured, budget tiers (under 2,499 / 5,499), BOGO, **"Offer Your Price"** campaign, shop by condition, reviews (440), brands.
- **Features seen:** search overlay with suggestions, product compare, back-in-stock email notification, newsletter popup.
- **PDP (one page):** single variant (colour, US/UK/EUR size shown together), condition "Very Good", "Only 1 left in stock", 35% off, SKU, "100% genuine" claim, 7-day returns for unused items, refunds to wallet/bank, 3-5 day delivery, WhatsApp/email support. Shipping terms contradicted each other (free over 6,999 vs flat 250).
- **Payments:** Visa/Mastercard; COD not mentioned.
- **Not verified:** filters (429).
- **Weaknesses:** inconsistent shipping copy.
- **ZAARI:** Adopt search suggestions, back-in-stock notify, low-stock line, multi-system size display (US/UK/EUR + PK). Ignore offer-your-price.

## 15. ThriftShoes.pk (thriftshoes.pk) - imported new/discount sneakers
- **Platform:** likely WordPress/WooCommerce (inferred from paths).
- **Home:** WhatsApp "confirm stock first" notice, brand tiles, Latest/Trending carousels with load more, blog.
- **Nav:** Men, Women, New Arrival, Runners, Flash Sale; header with Search, Compare, Wishlist, Login, Cart. Delivery banner: flat Rs 250 nationwide.
- **Card:** discount badge or Sold out, wishlist link, size chips (38-45), Quick view, Compare.
- **Shop page:** filters price, brand, colour, stock status; sorts popularity/rating/date/price; 20 results.
- **PDP:** size dropdown (39-41), Add to cart + Buy now + WhatsApp order button, no reviews, no return policy visible, estimated delivery date window, no COD info.
- **Weaknesses:** stock must be confirmed manually on WhatsApp (poor inventory sync); thin trust signals; SKU "N/A".
- **ZAARI:** Adopt size chips on cards, estimated delivery date, wishlist. Avoid manual stock confirmation.

## 16. Sunday Bazar (sundaybazar.com.pk) - pre-loved branded shoes
- **Platform:** Shopify-like; not confirmed.
- **Nav:** mega-menu by gender and type; **Shop by Size (EU)**, **Shop by Budget** (under 2k/3k/5k), brands, size guide, Happy Customers; header wishlist with count; search page with inspiration.
- **Home:** gender tiles, type tiles, fresh-arrival tabs, shop by brand and condition, ratings, WhatsApp size help.
- **Card:** brand, title, EU size, condition label, price, struck price + %-off badge.
- **Trust/payments:** "checked and cleaned" with real photos, 7-day exchange, COD at Rs 299, 4.7/5 from 2,300+ reviews, condition guide page, physical store.
- **Condition tiers:** Like New, Premium, Excellent, Very Good, Good.
- **Not verified:** PDP and collection filters (429).
- **ZAARI:** Adopt size-first and budget-first shopping, size on card, WhatsApp size help, COD pricing clarity. Ignore condition tiers.

---

## Cross-site patterns
1. **Shopify dominates** (Valencia, Encore confirmed; others likely). WooCommerce for ThriftShoes.pk.
2. **Navigation by type, price band and size** beats brand-only menus (Sunday Bazar, Valencia, LOGO).
3. **Cards:** sale-% badge, struck price, sold-out label, quick view, hover image; size chips on a few.
4. **Social proof as numbers:** review totals shown prominently (13.7k, 4.3k, 2.3k, 440).
5. **COD** is visible on thrift sites (Sunday Bazar Rs 299, Thrifted Era); Hush Puppies uses COD fee vs free prepaid. Several big-brand sites did not surface COD on home pages.
6. **WhatsApp** as support/closing channel is common among small sites.
7. **Search/UX gaps:** wishlist seen on only Sunday Bazar and ThriftShoes; compare and back-in-stock on Encore/ThriftShoes.
8. **Pitfalls:** contradictory shipping copy (Encore), manual stock confirmation (ThriftShoes), blanket no-return sale (Hush Puppies).
9. **Resale ideas that transfer:** transparent per-item data, guide pages, low-stock line, size-first browsing.
