# Part 3: Thrift, Resale and Marketplace References (sites 17-25)

Method: one WebFetch per site (homepage or the given listing URL). Product pages, cart and checkout were NOT fetched for any site (second fetches hit HTTP 429 on thrifted.com and buyoriginal.pk; the rest were not attempted beyond the given URL). Everything below is limited to what the fetched page showed. "Not shown" means absent from the fetched text, not proven absent from the site. ZAARI is new-goods, so only mechanics that apply are recommended.

## 17. prelovedtreasures.pk
- **Platform:** Shopify.
- **Discovery/categories:** Menu by type (Shoes, Slippers, Sandals, Heels, Tshirts, Ties, Jackets, Handbags), each with Men/Women, shop-by-size and shop-by-condition dropdowns; shoe sub-types (sneakers, loafers, oxfords, running, formal, hiking); brand shortcuts.
- **Filters:** Collection URLs carry sort (newest, availability, price) parameters; filter UI not visible.
- **Condition:** Four tiers (Fair, Excellent, Premium, Premium Plus) with a linked Condition Guide.
- **Cards:** Brand, title (often with size and style code), struck-through regular price plus sale price, Sale tag, "Sold out" state. Most visible items were sold out.
- **Trust:** "Authenticity guaranteed" claim, Google reviews link, WhatsApp support, physical store address in Lahore, chargeback policy page.
- **Checkout/promo:** Rs. 500 advance with remainder COD; 5% off bank transfer; free shipping nationwide; email signup; blog.
- **Strengths:** Advance-plus-COD to cut fake orders; size and condition as navigation entry points.
- **Weaknesses:** Mostly sold-out grid; filter UI not evident.
- **ZAARI:** Adopt partial-advance COD option and shop-by-size nav. Adapt condition guide into a fit/size guide. Ignore condition tiers.

## 18. replay.pk
- **Platform:** Not determined from page text.
- **Discovery:** Menu by gender, kids, sport (running, football, court), slides, formal, accessories, Clearance; brand pages; "Trending Now" and "Popular Products" inside search.
- **Filters:** Only size variants on cards; no price/brand/condition filters seen.
- **Cards:** Sizes in EU/UK/US/cm, condition label (Average, Very Good, Outstanding), regular and sale price.
- **Pricing:** Clearance banner "up to 60% off"; some cards show "Regular price Rs. 0" (display bug).
- **Trust:** Secure-shopping and returns badges, named testimonials; counters showing "0" (placeholder look); shipping policy link was a dead "#".
- **Promo:** Free delivery above Rs. 7,999; extra 15% off prepaid; popup; WhatsApp button.
- **COD:** Not mentioned on page.
- **Strengths:** Prepaid incentive plus free-shipping threshold; multi-system size display.
- **Weaknesses:** Placeholder data and broken links erode trust.
- **ZAARI:** Adopt prepaid discount and free-shipping threshold messaging; multi-unit size display. Ignore placeholder-style counters (only show real numbers).

## 19. swag-kicks.com
- **Platform:** Not determined.
- **Discovery:** Men/Women/Kids/Orthopedic/Slippers; 16 category types; brand and curated collections; PK and UAE region selector (PKR).
- **Filters:** Size dropdown (EUR 36-49); shop by condition (four tiers).
- **Cards:** Numeric condition score (e.g. 07/10), size, price; sale and regular prices identical on sampled cards.
- **Promo:** "Clearance up to 50% off" banner to Discounts page.
- **Trust:** "100% original" claim, refund/exchange and store-locator banners, daily store hours, wide social presence. Copyright 2025.
- **COD/payment:** Not shown on page.
- **Strengths:** Orthopedic category (a real niche); store locator; numeric score is scannable.
- **Weaknesses:** Sale price field redundant with regular price.
- **ZAARI:** Adopt niche/comfort-need categories (e.g. comfort, orthopedic-friendly) and store/contact transparency. Ignore condition scoring.

## 20. olx.com.pk (Islamabad thrift shoes search)
- **Access:** Fetched successfully, no block (7 results).
- **Discovery:** Search, category tree, location filter with counts, price range input, list/grid toggle, "Most relevant" sort, nearby-ads expansion into other cities.
- **Cards:** Thumbnail, title, price, area, relative post time, Call and Chat buttons.
- **Trust:** Almost none visible (no seller ratings, verification); one listing at Rs 123 suggests unmoderated pricing.
- **Strengths:** Facet counts beside filters; location-first model.
- **Weaknesses:** No trust layer, no inventory/condition structure.
- **ZAARI:** Adopt facet counts. Adapt location logic to city-based delivery estimates. Ignore the marketplace model entirely.

## 21. thrifted.com (vintage men's shoes)
- **Access:** BLOCKED/rate-limited (HTTP 429 twice). Nothing verified. Needs retry or a browser session.

## 22. brandedthrift.store
- **Platform:** Not determined.
- **Discovery:** Men's/Women's lifestyle; categories Running, Lifestyle, Training; "Shop the Sale"; WhatsApp link.
- **Filters:** None shown.
- **Cards:** Photo, brand, model, colour, price; no struck-through original price despite "up to 30% off" banner; no condition label.
- **Trust:** "Every shoe verified authentic. No replicas" statement; free shipping Pakistan-wide.
- **Not shown:** COD, returns, exchange policies.
- **Strengths:** Clean, minimal card.
- **Weaknesses:** Claims without policies or proof; discount unsupported by original prices.
- **ZAARI:** Ignore as a model; illustrates that claims need backing by policy pages.

## 23. buyoriginal.pk
- **Platform:** Shopify-style (Shop Pay icon in footer).
- **Discovery:** Men/Women, Categories, Condition, Brands, New Arrivals, search; many sport-specific categories.
- **Filters:** Price bands with stock counts, size by gender (EU), condition grade.
- **Cards:** Brand, title, EU size, condition, struck-through price with percent-off.
- **Pricing:** Banner "up to 60%" but sampled cards all -42%; copy compares to retail price.
- **Trust:** Authentication and "7 point" inspection claims, close-up photos of flaws, 4.91 rating (review count stated inconsistently, 141 vs 165), authenticity-check guides.
- **Checkout:** COD, bank transfer, JazzCash/EasyPaisa; card icons in footer.
- **Shipping/returns:** 7-day returns, courier names (PostEx, Leopards), delivery time estimates by city tier; return shipping covered for authenticity issues; WhatsApp-photo return start.
- **Promo:** Weekly drops, "get the drops first" signup.
- **Weaknesses:** Inconsistent grading text and review counts.
- **ZAARI:** Adopt price bands with counts, city-tier delivery estimates, local wallets (JazzCash/EasyPaisa), WhatsApp return initiation, drop-notification signup. Ignore grading.

## 24. daraz.pk (thrift-shoe tag)
- **Access:** Page fetched but listing content did not render (only header/footer). Product grid, filters and badges NOT verified.
- **Visible chrome:** Login/signup, wishlist, orders, reviews, returns in account menu; UR/EN toggle; footer with Purchase Protection, Pick up Points, payment logos, "Verified by" logo, tax numbers.
- **ZAARI:** Adopt Urdu/English toggle, pickup points concept, visible tax numbers. Needs browser session for the rest.

## 25. lundabazaronline.com
- **Platform:** Shopify (footer credit).
- **Discovery:** Single "Used Shoes" collection (25 products); no filters or sort visible; size chart page; video page.
- **Cards:** Two photos, origin tag, size in PK/EURO/cm, price, "Sold out" on every visible product.
- **Promo:** 10% off prepayment; daily WhatsApp discounts via a "How to get discounts" page.
- **Trust:** Daily YouTube shoe reviews, return/exchange warranty page, dedicated COD page.
- **Weaknesses:** All items sold out; no filters; condition only in image filenames.
- **ZAARI:** Adopt PK/EU/cm size triple and a dedicated COD explainer page. Adapt video review content. Ignore WhatsApp-negotiated discounts.

## Cross-site patterns
1. **Shopify dominates** the Pakistani thrift tier (confirmed on 17, 25; likely 23).
2. **PK-specific payment pattern:** COD plus incentives for prepayment (5%, 10%, 15% off) or a small advance (Rs. 500). Local wallets (JazzCash/EasyPaisa) only on 23.
3. **Size shown in multiple systems** (EU/UK/US/cm, plus PK) is common and valued.
4. **Trust is claim-heavy**: "100% original" appears everywhere; strongest evidence only on 23 (inspection description, flaw photos, review score, return terms).
5. **Discounting inconsistency:** banners promise up to 50-60% off while cards show a single percentage or identical regular/sale prices; placeholders and zero values appear on 18.
6. **Sold-out-heavy grids** on 17 and 25: single-quantity stock; ZAARI's multi-quantity stock avoids this but should show low-stock and restock notices.
7. **Filters are thin** (size, condition, price band); facet counts (20, 23) are a worthwhile touch.
8. **WhatsApp** is the universal support/ordering channel.
9. **Not applicable to ZAARI:** condition grading, single-item inventory, seller listings, negotiation.
10. **Access:** thrifted.com blocked (429); daraz.pk listing did not render; OLX worked.
