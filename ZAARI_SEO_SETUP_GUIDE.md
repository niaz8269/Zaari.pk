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
