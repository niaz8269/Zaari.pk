# ZAARI Competitor Research

Reference set: the 25 websites supplied in the brief. Research was done by fetching pages (homepages, listings, product pages where reachable) and recording only what the fetched pages showed.

## Method and honest limitations

- **All 25 homepages / given URLs were attempted.** Every one of the 8 established-brand homepages loaded. In the other groups, thrifted.com returned HTTP 429 (nothing verified), Daraz's product grid did not render in a plain fetch (only header/footer readable), and buyoriginal.pk's collection page returned 429.
- **The fetch tool was rate-limited (HTTP 429) after the first few requests on most sites.** As a result, **product-page details, cart and checkout were not verified for most sites**. Where a section below says "Not verified", that is a real gap, not an omission of findings. Nothing in this document about those areas is asserted as fact.
- Platform identification (Shopify, WooCommerce) is inferred from URL patterns and markup; treat it as likely, not certain.
- A second research pass, with a browser-based session (to bypass fetch throttling, view mobile layouts, and walk through cart and checkout), is recommended and listed in `ZAARI_PROGRESS.md`.
- No competitor branding, copy or imagery was copied.

Per-site notes are in the three appendices below (Parts 1 to 3). The summary below is drawn from them.

## Synthesis

### Common industry features (seen on multiple sites)

| Area | Pattern | Seen on |
|---|---|---|
| Platform | Shopify dominates Pakistani footwear and thrift retail; ThriftShoes.pk appears to be WooCommerce | Most sites |
| Navigation | Gender-first mega menus with shoe-type subcategories; occasion and sale collections | Established brands |
| Product cards | Sale-% badges, struck-through original prices, "sold out" labels, hover second image, quick view, colour swatches, size chips | Urbansole, ECS, Valencia, ThriftShoes.pk, Sunday Bazar |
| Filters | Size, colour, price (Urbansole is the best verified example); price bands with counts (thrift sites) | Urbansole, Sunday Bazar, Valencia |
| Payments | Cash on Delivery is near-universal; prepaid incentives (free shipping or 5-15% off) are common; some charge a COD fee (Hush Puppies Rs 299) | Nearly all |
| Wallets / instalments | JazzCash and EasyPaisa listed on one site (Buy Original); instalment plans (BaadMay, Yango) on several brand sites | Buy Original; brand sites |
| Delivery and exchange | Delivery 2-7 days; exchange windows 14-15 days on established brands | Brand sites |
| Support | WhatsApp is the main support channel | Most |
| Wishlist | Rare and weak: a plain page link or absent; present on Sunday Bazar and ThriftShoes.pk | Few |
| Compare / back-in-stock | Encore has compare and back-in-stock | Encore |
| Sizing | Several size systems displayed (PK, EU, UK, cm) | Thrift sites |
| Trust | Mostly bare "100% original" claims. Buy Original is the only site with real evidence: inspection details, flaw photos, a review score, a 7-day return policy and delivery estimates | Buy Original |

### Identified weaknesses (opportunities for ZAARI)

1. **Contradictory or vague shipping copy** (Encore): ZAARI shows one delivery estimate computed from the shipping rate table, in the same place on product, cart and checkout.
2. **Manual WhatsApp stock confirmation** (ThriftShoes.pk): ZAARI uses live size-level inventory so a visitor can see what is actually available.
3. **Blanket no-return on sale items** (Hush Puppies): ZAARI keeps one clear, configurable exchange policy.
4. **Inconsistent discount display, placeholder zeros** (Replay.pk): ZAARI derives discounts from real regular and sale prices only.
5. **Thin filters** across thrift sites: ZAARI filters by size-in-stock, colour, price, gender, sale.
6. **No visible reviews on brand homepages**: ZAARI has verified-purchase reviews, moderated, no fabricated ones.
7. **Weak wishlist**: ZAARI wishlist is tied to the account and shown on every card.
8. **Unsubstantiated authenticity claims**: not relevant to a first-party brand, but the lesson is to give evidence (materials, fit notes, size guide, honest policies) instead of slogans.

### Decisions: adopt, adapt, ignore

| Decision | Feature | Why / source |
|---|---|---|
| Adopt | Size chips and colour swatches on cards | ECS, ThriftShoes.pk |
| Adopt | Size / colour / price filters; price range from real data | Urbansole, Sunday Bazar |
| Adopt | Gender-first mega menu | Most brand sites |
| Adopt | Quick view and hover image | Valencia, ECS |
| Adopt | Back-in-stock alerts | Encore |
| Adopt | Cash on Delivery as the default payment | Universal in Pakistan |
| Adapt | Prepaid incentive: build the coupon engine now, keep the incentive decision with the business | Brand and thrift sites |
| Adapt | Advance-plus-COD (Rs 500 advance) | Preloved Treasures; deferred until a payment gateway exists |
| Adapt | City-based delivery estimates | Buy Original |
| Adapt | WhatsApp support: floating button and product-specific "ask us" link, never blocking checkout | Common pattern |
| Adapt | Review totals shown prominently, but only real, moderated reviews | Valencia |
| Adapt | Size guide with PK/EU/UK/cm conversions | Thrift sites |
| Ignore | Condition grading, single-item inventory, flaw photos | Resale only; not applicable to new footwear |
| Ignore | COD surcharge by default (available as a setting, default Rs 0) | Hush Puppies; hurts conversion |
| Ignore | Instalment plans | Needs a third-party financing agreement; revisit later |
| Defer | Product comparison | Low value for a small catalogue |

---

# Appendix: per-site notes

# Research Part 1: Established Pakistani Footwear Brands

Method: WebFetch on each homepage (all 8 succeeded). After the homepages, the fetch tool was rate-limited (HTTP 429) for nearly all follow-up requests. Only one listing page was fetched (Urbansole men's sneakers). **No product pages, cart or checkout pages were reached for any site.** Anything about product pages, checkout, reviews, stock display or filters on those sites is marked "Not verified". Platform is inferred from URL patterns (/collections/, /products/, /cdn/shop/); it is a strong clue, not a confirmation.

## 1. Urbansole (urbansole.com.pk)
- **Platform:** Shopify-style URLs and asset paths. Third-party AI chat widget in the header.
- **Homepage:** Announcement bar, hero (separate desktop and mobile images), campaign banners, shop-by-category tiles, "Best sellers" grid, brand-legacy block (stores, wholesale partners), customer Instagram block, trust blocks.
- **Navigation:** New In, Men, Women, Fragrances, Accessories, Collections, Formals, Kids, Special Prices. Multi-column mega-menu with deep shoe-type subcategories (loafers, sliders, Peshawari, boots, etc.). Search overlay with suggested searches.
- **Categorization:** Gender, then shoe type, plus seasonal edits and flat-discount collections (30% and 50% off).
- **Product card:** Image, category label, name, price, Add to cart. "Best Seller" and "New" badges. Colour swatches on listing cards link to separate colour-variant products.
- **Filters and sort:** Sidebar with Gender, Size (40-45), Colour swatches, Price range, Type, Clear all and Apply. Filtering reloads the page. Nine sort options (Featured, Best selling, A-Z, price, date).
- **Product page, wishlist, checkout:** Not verified (fetch blocked). No wishlist visible on the homepage.
- **Promotions and trust:** Scrolling ticker with free shipping on prepaid orders and pay-later instalments. Footer states COD, bank transfer, card, EasyPaisa, JazzCash, 2-5 day delivery, 15-day exchange, genuine leather claim, WhatsApp support, size guide, store locator.
- **Strengths:** Rich trust messaging, filters include size and colour, WhatsApp support.
- **Weaknesses:** Full-page-reload filters. Wishlist not visible.
- **ZAARI:** Adopt size and colour filters, payment-method list near the header, and a promo ticker. Adapt swatches to a single product with variants rather than separate products. Ignore the chat widget.

## 2. Servis (servis.pk)
- **Platform:** Shopify-style paths, agency credit in footer.
- **Homepage:** Six-slide banner carousel (separate mobile images) linking to sale, sneakers, men, heels, formals, bags. No product grids captured.
- **Navigation:** Men, Women, Sneakers, Kids, Sale. Mega-menu with Shoes, Accessories, Bags, New Arrivals, a Sale link and a Track Your Order link in each panel.
- **Product card, filters, product page:** Not verified.
- **Cart/checkout (from cart markup):** Empty-cart state, estimate shown with shipping calculated later, city selection required, 11-digit phone validation, terms checkbox before checkout.
- **Promotions and trust:** Flat Rs.189 shipping, nationwide COD, 5-7 day delivery, size guide opens in a modal with three chart images, returns, refund and shipping policies, order tracking, franchise page.
- **Strengths:** Clear delivery and COD statement, size-chart modal, cart-level validation for city and phone.
- **Weaknesses:** Homepage is banners only. Search is a bare field. No wishlist.
- **ZAARI:** Adopt city and phone validation and size-chart modal. Adapt the order tracking link into the menu. Ignore the banner-only homepage.

## 3. ALDO Pakistan (aldoshoes.pk)
- **Platform:** Shopify (myshopify.com domain observed).
- **Homepage:** Hero, occasion tiles ("for every RSVP"), editorial handbag blocks, men's product grid, gift guide.
- **Navigation:** New and Featured, Women, Men, Handbags, Accessories, Gift Card. Utility links: Track Order, Store Locator, Help, Sign In. Country selector (PAK / EN).
- **Product card:** Two images (main and alternate), type label, colour swatches linking to variants. Sale and regular price labels present, but identical in every visible case. No badges seen.
- **Wishlist:** Sign In links to a wishlist page. No separate wishlist icon.
- **Promotions and trust:** Free shipping above Rs.50,000, sale link, gift card, payment icons (unlabelled), exchange policy.
- **Not verified:** Filters, product page, checkout.
- **Strengths:** Premium editorial layout, occasion-led tiles, gift card, swatches on card.
- **Weaknesses:** No visible trust badges or reviews.
- **ZAARI:** Adopt occasion tiles, hover second image, gift card idea. Ignore the very high free-shipping threshold.

## 4. Insignia (insignia.com.pk)
- **Platform:** Shopify-style paths.
- **Homepage:** Full-width collection banner, new-arrival tiles, editorial feature block, "For Her" and "For Him" tiles.
- **Navigation:** Sale, Women, Bags, Men, New In. Dropdowns by shoe type. Country and currency selector (Pakistan, PKR). Newsletter ("Style Circle").
- **Promotions and trust:** Free shipping on prepaid orders. Policy pages (returns, claims, shipping), WhatsApp channel, store locator. No reviews or payment badges seen.
- **Not verified:** Product cards, filters, product page, checkout.
- **Strengths:** Clean editorial homepage, centred logo, prepaid incentive.
- **Weaknesses:** Limited trust content on the homepage.
- **ZAARI:** Adopt the prepaid-shipping incentive and the editorial collection banner. Ignore the long country list.

## 5. Borjan (borjan.com.pk)
- **Platform:** Shopify-style paths.
- **Homepage:** Rotating wedding-themed heroes (separate mobile images), shop-by-lifestyle tiles, "New" grid, promo banner, "Deals for you" grid.
- **Navigation:** Online Exclusive, Sale (split by 50% and 30% tiers per category), Women, Men, Kids, Bags. Women and Men menus include occasion links (wedding edit) and lifestyle links (office, athleisure, formal).
- **Product card:** Two images, "Category-COLOR" naming with SKU-style codes, struck-through regular price beside sale price, "50% OFF" and "Online Exclusive" badges, "Sold out" state. No swatches seen.
- **Promotions:** Flat 50% and 30% tiers, three-instalment plan (BaadMay), seasonal edits.
- **Not verified:** Filters, search, product page, checkout, footer.
- **Strengths:** Occasion and lifestyle shopping, clear discount tiers, instalments.
- **Weaknesses:** Heavy sale emphasis; no trust signals in captured area.
- **ZAARI:** Adapt occasion and lifestyle navigation. Adopt struck-through price and sold-out state. Ignore discount-tiered menus for a premium positioning.

## 6. ECS (shopecs.com)
- **Platform:** Shopify-style paths, PKR pricing.
- **Header:** Promo bar with a free-shipping code on card orders, delivery estimate (3-5 days), links for Order Tracking, Returns, Find a store and Wishlist. Search with "Trending" and "Recent" chips.
- **Navigation:** Winter, New In, Footwear (Winter, Summer, Ethnic, Extended including plus sizes), Apparel, Kids, Bags, Accessories, Fragrances, Best Sellers, Discounted.
- **Homepage:** Rotating heroes, collection tile grid, themed promo blocks each with a product carousel, "VIP list" newsletter.
- **Product card:** Image, colour swatches, size chips (36-41) on the card, regular and sale price, "Add to bag". All captured cards showed "Sold out" (probably a temporary state), regular and sale prices identical.
- **Trust:** Safe-checkout payment logos (bank, Visa, Mastercard), care hours 9am-9pm every day, WhatsApp, email, reviews page link, size guide, FAQs, exchange and shipping policies, buy-one-give-one page.
- **Not verified:** Filters, product page, checkout.
- **Strengths:** Size chips and swatches on the card, trending-search chips, wishlist link in header, extended sizing category.
- **Weaknesses:** Sold-out display on all cards looks broken.
- **ZAARI:** Adopt size chips plus swatches on cards, trending searches, header wishlist, plus-size and extended-size category.

## 7. Bata Pakistan (bata.com.pk)
- **Platform:** Shopify-style paths.
- **Header:** Utility bar (Help, Login, Track Order, cart), main bar with Wishlist (a page link), Store Locator, contact phone and hours.
- **Navigation:** New Arrivals, Sneaker Fest, Men, Women, Kids, Bags, Accessories, Super Sale, Bata Club. Men and Women panels have Category and Brands columns plus a promo image. Kids adds a By Age column.
- **Homepage:** Rotating promo slides, many brand and campaign banners, category blocks with "Shop All" links, info tiles (nationwide shipping, store near you, customer care, loyalty club), email signup.
- **Product card:** Two images, red percentage badge, sale price first with struck-through regular price, instalment line ("Pay only Rs. X now"). No swatches or ratings.
- **Promotions and trust:** Up to 50% sale, 10% off paid orders, flash-sale banner, 3-instalment plan, Rs.149 delivery fee, "100% Original, Easy Returns, Secure Payments", COD and cards listed, loyalty club, store locator, payment logos in footer.
- **Not verified:** Filters, search UI, product page, checkout. The /collections/men URL returned 404.
- **Strengths:** Brand column and age column in menu, instalment line on each card, loyalty club.
- **Weaknesses:** Busy homepage, some menu label inconsistency.
- **ZAARI:** Adopt the instalment hint on the card and a simple trust strip. Ignore the banner overload.

## 8. Walkeaze (walkeaze.com)
- **Platform:** Shopify-style paths, agency credit in footer.
- **Header:** Scrolling announcement bar (WhatsApp number, flat Rs.199 shipping on COD, free shipping on prepaid), cart, login. No search field or wishlist seen in captured content.
- **Navigation:** Sale (by percentage tiers and category), New Arrivals, Footwear (16 subcategories), Bags, Fragrance, Makeup, Accessories. Each panel has a promo image.
- **Homepage:** Full-width promo banners, category tiles (bridal and party, flats, bags, fragrance, jewellery).
- **Popup:** 10% off first order for email signup, with validation and success states.
- **Trust:** 14-day exchange, store locator, nationwide delivery, payment icons (Visa, Mastercard, COD, BaadMay, JazzCash, Yango), support hours, phone and WhatsApp.
- **Not verified:** Product cards, filters, product page, checkout.
- **Strengths:** Explicit COD versus prepaid shipping pricing, bridal and party category, newsletter incentive.
- **Weaknesses:** No visible search or wishlist.
- **ZAARI:** Adopt COD fee versus prepaid free shipping messaging and bridal and party category. Adapt the first-order discount popup (delay it).

## Cross-site patterns
- All eight appear to run Shopify, so features such as variant swatches, cart drawer and policy pages are theme-level. A Laravel build must reproduce them (cart drawer, order tracking page, store locator).
- Navigation: gender-first mega-menus (Men, Women, Kids) with shoe-type subcategories, plus New In, Sale and occasion collections (wedding, party, Eid). Bags, fragrances and accessories are common cross-sell categories.
- Header utilities repeat: order tracking, store locator, search, account, cart, promo ticker above the header.
- Payments and shipping: COD is universal. Prepaid orders get free shipping or a discount (Urbansole, Insignia, Walkeaze, ECS card code). Instalment plans (BaadMay, Yango Pay Later) are common, shown on cards and in footers. JazzCash and EasyPaisa appear on Urbansole and Walkeaze.
- Policies: 14-15 day exchange (not refund) is typical. Delivery 2-7 days. Shipping is flat (Rs.149 to Rs.199) or free over a threshold.
- Cards: percentage badge, struck price, second image on hover or alternate image, "New" and "Best Seller" badges, sold-out state. Swatches and size chips are present on only some (ECS, ALDO, Urbansole).
- Filters, where seen, are size, colour, price and type, with a page reload (Urbansole). Wishlist is a plain page link and weakly implemented across the group.
- Trust content is mostly footer policies and WhatsApp support. Visible reviews and ratings were not seen on any homepage.
- Gaps ZAARI can exploit: ajax filters, real wishlist, visible ratings, size guidance on the card, stock-left messaging, clear COD terms. These are gaps in what was observed, not confirmed absences on the product or checkout pages.
- Not covered: product pages, checkout fields (province and city), stock display, reviews, recommendations. These need a follow-up pass once the fetch limit clears or by manual browsing.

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

