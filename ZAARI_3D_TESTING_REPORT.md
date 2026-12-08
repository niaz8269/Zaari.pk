# ZAARI 3D Showroom: Testing Report (Stage 9)

## Automated
- Full suite: **324 tests, 324 passed, 8,032 assertions** (local, MariaDB `zaari`, after Stage 8).
- Showroom tests (64): landing and SEO markup, navigation markup and rules, data and availability endpoints (live stock, never cached), product panel, cart and wishlist via the existing endpoints with showroom attribution, anonymous analytics, audio and motion rules, admin (settings, departments, pinning, GLB validation, report), GLB viewer, optimisation budgets and the watchdog logic (run in Node).
- All three Phase 8 migrations run from scratch on every test run (RefreshDatabase).
- Not automated and therefore not covered by tests: frame rate, WebGL rendering and touch gestures. These were checked by hand in the browser (below).

## Manual browser checks (local, Claude desktop in-app browser, Chromium)
| Area | Result |
|---|---|
| Landing page, crawlable department and product list without JavaScript | Pass |
| Enter Showroom, cinematic entrance, Skip | Pass |
| Waypoint arrows, department menu, floor plan, tour, drag-to-look, keyboard | Pass |
| Product open, live availability, size/colour choice, add to bag, wishlist | Pass |
| Sold/reserved pairs cannot be added | Pass (server rule, tested) |
| Quality menu switching in place; automatic step-down; memory over 5 switches | Pass |
| No-WebGL / failure path: Try again lighter, Continue Shopping, 2D shop | Pass |
| Phone-width layout (390 and 430 px wide) | Pass after a fix (below) |
| Sound off by default, reduced-motion path | Pass (rules tested; motion checked once) |

**Defect found and fixed in this stage:** on phone-width screens the large feature card in each department stood in front of the shelves and hid the whole rack. The card is now smaller and sits on its floor plinth, and the camera stands further back when a product is opened. Re-checked at 430 px wide: all shelf items visible.

## Not tested (needs your devices)
No physical phone, tablet, Safari/iOS or Edge was available. Use this checklist on real devices before promoting the showroom:

1. **Android mid-range (Chrome):** open /virtual-store, Enter Showroom. Entrance plays, no stutter after it. Try each quality level from the menu.
2. **iPhone (Safari):** same; check pinch/drag, that the page does not scroll behind the showroom, and that the bottom bar clears the browser toolbar.
3. **Desktop Edge and Firefox:** same flow; add a pair to the bag and complete a Cash on Delivery test order on **staging or local**, not live.
4. **Low-power laptop on battery:** it should step down to Balanced by itself and show a message.
5. **Data Saver on (Android):** showroom starts in Performance with a note.
6. **Open a product, rotate the phone:** the panel and buy button stay reachable.
7. **Screen reader or keyboard only:** Tab reaches Enter Showroom, the menu, department list and product panel; Esc closes the panel.
8. **Admin:** disable the showroom in Admin, reload /virtual-store (should show the unavailable message and the shop links); re-enable.

## Result
Everything that can be verified on this machine passes. Real-device behaviour is unverified until the checklist above is done.

## Addendum: phone hardening from research (no physical devices)
Sources: three.js forum and WebKit bug reports on iOS Safari (context lost after backgrounding or memory pressure, canvas memory limits, high pixel ratio and antialiasing costs, canvas leaks on resize/re-create).
Changes: contexts are released on exit and on every quality switch; phones request the default GPU preference and skip antialiasing below High; a context lost by the device (app backgrounded, screen locked) now rebuilds automatically at the visitor's current department, and a second loss within 90 seconds drops one quality step; the stage blocks rubber-band scrolling, text selection and the tap-and-hold callout.
Verified here by forcing context loss twice with the browser's lose-context extension: recovered at the same department, one canvas only, second recovery stepped High to Balanced. Not verified on a real iPhone or Android phone.
