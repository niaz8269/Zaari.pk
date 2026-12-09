# ZAARI SEO and Tracking Setup Guide (status: Step A only)

This guide covers what exists today. Later steps (SEO fields, SERP preview, sitemap work) will extend it. Nothing here claims an account is verified or a sitemap submitted: those are steps for you.

## 1. Redirects (Admin > Redirects (301))
- A redirect sends visitors and Google from an old address to a new one. 301 = moved for good (passes ranking). 302 = temporary.
- Addresses are matched ignoring capital letters, a trailing slash and anything after "?".
- Redirects run **only when the old address is not found**, so they can never hide a live page. The screen refuses an address that already works, an address that would loop, `/admin/...`, the home page and unsafe targets.
- Chains (old to newer to newest) are followed up to 5 hops; a loop is ignored.
- Changing the slug (address) of a product, category, collection, article or page creates the redirect automatically (shown as "Automatic"). Changing it back removes the redirect away from the live address.
- Each redirect counts its uses so you can see which old links are still visited.

## 2. Shop analytics events
Events are sent only when a **GA4 measurement id** (and/or a **Meta Pixel id**) is saved in Admin > Settings. With neither, the script does nothing.
| Event | When |
|---|---|
| `view_item` | Product page opened |
| `view_item_list` | Shop, category or collection page opened |
| `search` | Search results page (the typed term, first 80 characters) |
| `filter_use` | A list page opened with filters applied |
| `add_to_cart` | After the server accepted the item (value, size, quantity) |
| `remove_from_cart` | After the server removed an item |
| `add_to_wishlist` | After the server saved it |
| `begin_checkout` | Checkout page opened (subtotal, item count) |
| `purchase` | Thank-you page, **once per order** even if reloaded |
| `generate_lead` | Lead popup submitted successfully |
| `whatsapp_click` | Any WhatsApp link or the floating button |
| `showroom_*` | Showroom entry, department, product, add to bag |

Rules: no names, emails, phone numbers or addresses are ever included; Do Not Track and Global Privacy Control switch everything off; page events fire once per page load. There is **no cookie-consent banner** yet: if you target visitors in regions that require one, add one before enabling GA4.

How to check: open the site with the browser's Network tab, filter on `collect` (GA4), add an item to the bag and confirm an `add_to_cart` request. In GA4, Admin > DebugView shows events live.

## 3. Setting up Google (you do this)
1. Create a GA4 property and a web data stream for zaari.pk; copy the id (`G-…`) into Admin > Settings.
2. Add zaari.pk to Google Search Console (domain or URL-prefix), verify (paste the verification code into Admin > Settings), then submit `https://zaari.pk/sitemap.xml`.
3. Bing Webmaster Tools can import from Search Console.
4. Google Merchant Center needs product feed work that is not built yet.

## 4. Fonts
Inter and Cormorant Garamond are served from `/fonts/` on our own domain (Latin subset, `font-display: swap`, two preloaded). No third-party font request is made.

---

# Step C — SEO foundation (built 2026-12-10)

## What changed
- **robots.txt:** the live site was serving an old static `public/robots.txt` that allowed everything (even `/admin`, `/cart`, `/checkout`) and had **no sitemap line**. That file is removed; `/robots.txt` is now generated: it blocks admin, cart, checkout, account, order and tracking links, search results, wishlist and the unsubscribe links, and points to the sitemap. (The deploy must delete the old file on the server too.)
- **Per-item SEO fields** on products, categories, collections, pages and journal posts: SEO title, SEO description, **Hide from search engines** (noindex + left out of the sitemap) and **Canonical URL** (only for a page that duplicates another; must be a full URL).
- **Search-result preview** in those admin forms: a live Google-style snippet with title and description length counters (about 60 and 155 characters fit).
- **Category and collection pages now actually use their SEO title and description.** Before, those fields could be filled in but were never printed on the page.
- **Sold-out pairs:** the page stays reachable (old links, customers who saved it) and shows as sold, but is marked `noindex, follow` and dropped from the sitemap until it is back in stock. This differs from the earlier idea of keeping it indexed for 90 days: with one-off thrift pairs a sold page has little search value, and it needs no extra date field. Easy to change if you prefer the 90-day rule.
- **Sitemap:** includes only pages that should be found (active, not hidden, products in stock, published and already-dated journal posts, the Virtual Store when it is on), adds last-changed dates, adds up to 5 real photos per product (not placeholders), and is cached for 10 minutes.
- **Paginated lists** (`?page=2`) have their own canonical; sorting and filtering never change it.
- **Brand pages** at `/brand/<brand>`, built from the brand field on in-stock products only. A brand page exists while at least one pair is in stock, but is offered to search engines (sitemap, indexable) only with **3 or more** pairs, so thin pages are not pushed. The product page links its brand name to it. The list refreshes within 10 minutes.
- **Structured data:** a `WebSite` block with site search on the home page; the product block now says `UsedCondition` for products sourced from procurement pairs and `NewCondition` otherwise. Organization, Product, BreadcrumbList and BlogPosting blocks already existed.

## How to validate after it is live (you do these; I cannot)
1. Open `https://zaari.pk/robots.txt` and check the Sitemap line.
2. Open `https://zaari.pk/sitemap.xml`; it must load and list only products that are in stock.
3. Google Search Console → Sitemaps → submit `sitemap.xml`; later check "Pages" for "Excluded by noindex" matching what you hid and the sold-out pairs.
4. Run a product URL through Google's Rich Results Test and a brand/home URL through the Schema Markup Validator; fix anything they flag.
5. URL Inspection on one product, one category and the home page to confirm "Indexing allowed: Yes".

## Not verified / not done
- Not tested against Google's own tools or real search results (nothing here can be proven until Google crawls the site).
- Admin preview script was syntax-checked but not clicked through in a browser.
- Review rich-result eligibility depends on real reviews; none are invented.
- Product URLs stay `/product/{slug}` (recommended; no change).
