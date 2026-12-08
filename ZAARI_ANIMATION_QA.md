# ZAARI Animation QA

Tested 8 December 2026 on the local build (`php artisan serve`, MariaDB, production Vite build) in the Chromium-based browser pane of the Claude desktop app.

## How it was tested

The browser pane was running in the background during this pass, so its rendering was throttled. Animation was therefore verified by **state** (classes, computed styles, Alpine data, DOM events, network results) and by screenshots with animations forced to their end state, not by watching them play. Smoothness and frame rate have **not** been judged by eye.

## Results

| Area | Check | Result |
|---|---|---|
| Automated tests | `php artisan test` | Pass, 14 of 14 |
| Backend flows | Scripted guest and customer checkout, payment verification, status changes, stock, CSV import, product create, staff permissions, password reset | Pass, unchanged by Phase 3 |
| Responsive | 15 pages × 360, 375, 390, 414, 430, 768, 1280 px: horizontal overflow | Pass, 0 of 105 overflow |
| Tap targets | Controls under 24 px on phone widths | 1 found (Size guide link), fixed |
| Homepage | Motion flag set, headline split with `aria-label`, hero and marquee animations active, all 31 reveal elements reach full opacity after scrolling | Pass |
| Product card | Hover shows the 2nd angle, then cycles through all angles and returns to the cover on leave; extra photos load only on hover; no transform on the card or photo; 44 px quick-view button visible on phone width. Touch swipe on the card photo not exercised | Pass |
| Quick view | Opens, loads buy box and image, closes | Pass |
| Gallery | Next/previous, swap class applied, fullscreen viewer opens and closes, hover zoom state | Pass |
| Add to bag, no size | No request sent, count unchanged, inline message shown | Pass |
| Add to bag, success | `Select a size` → `Add to bag` → `Adding…` → `Added to bag`, count +1, drawer opens with the line | Pass |
| Add to bag, server rejects (simulated 422) | Button returns to `Add to bag`, server message shown, no fly animation, count unchanged, drawer stays closed | Pass |
| Fly to bag (1366 px) | Flying image created after the server response and removed afterwards; drawer opened about 0.85 s after click | Pass |
| Bag drawer | Quantity +1, remove, empty state, close | Pass |
| Wishlist | Heart on, toast, heart off, both after server response | Pass |
| Search | Opens, typed query returns results, closes | Pass |
| Mobile menu | Opens, sub-menu expands to full height, closes | Pass |
| Filters | Bottom sheet on phone width, static 250 px sidebar at 1366 px | Pass |
| Mega menu | Opens on hover with `aria-expanded="true"` | Pass |
| Console | JavaScript errors on home, listing, product, cart, wishlist, tracking, journal, about | None |
| Pages | Home, shop, collections, product, cart, tracking, journal, about, login, search return 200 | Pass |

## Bugs found and fixed during this pass

| Bug | Cause | Fix |
|---|---|---|
| Wishlist page returned 500 for signed-in customers | View expected `$products`, controller sent `$items`. Existed before Phase 3 | Controller now passes the products |
| Order tracking page returned 500 | `@endif@endunless` with no space, introduced in this pass | Space added, page re-checked |
| Bag drawer quantity buttons never disabled while saving | Template used `busy`, component defines `loading` | Template uses `loading` |
| Header, search, bag and mega menu buttons | Fixed earlier in the session (missing `x-data`) | Re-verified here |

## Not verified

- **Reduced motion with the OS setting switched on.** The pane cannot emulate it. The CSS and JS paths were checked by reading the code only.
- **Real phones, Safari, Firefox.** View Transitions and `interpolate-size` fall back to no animation where unsupported, but this was not run on those browsers.
- **Frame rate and battery impact** on low-end Android devices.
- **Screen readers** (TalkBack, VoiceOver, NVDA).
- **Checkout form submit through the browser UI** with the new submit spinner. Checkout was exercised by script (HTTP), which does not run the spinner code. Login and other classic forms use the same handler and were not clicked through either.
- **Admin panel**: no motion was added there beyond shared buttons and fields; only checked for overflow and load.
- Homepage testimonials slider: the section has no content in the current seed data, so the slider controls were not exercised.

## Second pass: customer walkthrough (2026-12-08)

Every storefront page was used in the browser at 375 px (phone) and 1366 px (desktop): home, menu, shop, filters, sort, product cards, quick view, product page, gallery, fullscreen viewer, wishlist, bag drawer, bag page, checkout, search, journal, account, order tracking, static pages. One cash-on-delivery order was placed through the browser UI.

### Found and fixed

| Problem | Cause | Fix |
|---|---|---|
| Bag page returned 500 when it had items | Cart lines had no `url` key | `CartService` adds the product URL to each line |
| Checkout: province list empty, city list empty, Place order button blank | `provinces`, `cities`, `busy` missing from the Alpine data. Existed before Phase 3 | Data added; button is a plain submit with the shared spinner; delivery name and ETA come from the quote endpoint |
| Sticky buy bar on phones never appeared | It observed an element at the end of the page | Shows when the size/add-to-bag block has scrolled above the viewport |
| Page scrolled behind open menu, search, bag, quick view, filters | No scroll lock | CSS `:has([aria-modal])` lock; `scrollbar-gutter: stable` so nothing shifts |
| Focus stayed behind overlays | No focus handling | Focus moves into the dialog, Tab is trapped, focus returns on close |
| Card hover was a zoom | Owner feedback: unprofessional | Removed zoom and tilt on cards; hover cycles the product's other photos, swipe does the same on touch |
| Page titles flickered on load | Every `h1` was split and animated | Auto-split removed; only headings marked `data-split` animate |
| Hero and one product used a photo showing another brand's label | Seed image `box4` | Removed from seeder, database and storage |
| WhatsApp button covered the sticky buy bar and sat over overlays | Fixed position, no awareness | Lifts above the bar, hides under overlays, smaller on phones |
| Heart, quick view, quantity, hero dots too small to tap | Under 44 px | 44 px hit areas, visual size unchanged |
| Listing toolbar wrapped to three rows on phones | Layout | One row: filter, count, sort |
| Bag drawer total could scroll out of view | Layout | Summary pinned to the bottom; free-delivery progress bar from the real threshold |
| Emoji used as icons | Inconsistent rendering | SVG icons |

### Re-test results

| Check | Result |
|---|---|
| `php artisan test` | 14 of 14 pass |
| Scripted flows: register, COD order, status changes, review, return and exchange with stock movement, bank-transfer order with receipt upload (PHP upload rejected), CSV import, product create with image, staff permissions, password reset, queued emails | All pass |
| Internal links from home, shop, product and journal (43 URLs) | None broken |
| Horizontal overflow on 11 pages at 360, 375, 390, 414, 430, 768, 1280 px | None |
| Place order through the browser | Spinner shown, order created, thank-you page reached |

The earlier "not verified" item about checkout through the browser UI is now verified. Still not verified: OS reduced-motion setting, real phones, Safari and Firefox, frame rate on low-end devices, screen readers, real touch swipes (swipe handlers were exercised with synthetic events only). The browser pane used for testing throttles animation, so smoothness was judged from code and end states, not measured.

Test orders, a test customer and draft test products (`ZR-FLOW-*`, "ZAARI Example Sneaker") remain in the local database.

## Manual checklist before launch

1. On a real phone: scroll the homepage, open menu, filters, quick view, add to bag, checkout.
2. Turn on Reduce Motion (iOS) or Remove animations (Android) and confirm the site is fully usable and still.
3. Place one order through the browser and confirm the Place order button shows the spinner and the order completes.
4. Safari on iPhone: product gallery swipe and fullscreen viewer.
