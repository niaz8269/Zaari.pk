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
