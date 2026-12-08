# ZAARI 3D Showroom: Audit and Architecture (Phase 8, Stage 1)

Status: audit and plan only. No application code has been changed. Nothing in this document is built yet; each section says what exists today and what will be built, and later stages will mark what is done and tested.

## 1. Audit of the existing application

| Area | Finding |
|---|---|
| Backend | Laravel 13.45, PHP 8.3, MariaDB. Production on 20i shared hosting (PHP memory 128M, upload 128M, no SSH build tools needed: assets are built locally and uploaded). |
| Frontend | Server-rendered **Blade** + **Alpine 3** + **Tailwind 4**, bundled by **Vite 8**. No React/Vue. One entry bundle (`resources/js/app.js`, about 200 KB built in total with CSS). |
| Animation | A small in-house module (`resources/js/motion.js`: reveals, parallax, tilt, intro) plus CSS. **No GSAP, no Three.js**. Reduced-motion is respected throughout (see `ZAARI_MOTION_DESIGN_SYSTEM.md`). |
| Routing | `routes/web.php` (storefront), `routes/admin.php` (admin, `staff:<permission>` middleware). Products resolve by slug. |
| Products | `products` (brand, gender, price, sale_price, status, category_id + many-to-many categories, collections, badges, specs), `product_variants` (sku, stock, is_active, price overrides, option values: size, colour), `product_images` (ordered, optional colour). Pair-based products from the procurement system are one-product-one-variant (stock 1) with `Pre-owned` and `Grade X` badges and a `Condition` spec. |
| Inventory | Row-locked stock via `InventoryService`; one-pair products go to 0 on sale. Availability is `variants.stock` for active variants. |
| Cart/checkout | JSON `POST /cart/add` (variant id + quantity, throttled, validates stock server-side), cart drawer, `POST /checkout`, order service with transactions, idempotency and COD. Wishlist: `POST /wishlist/toggle`. Auth: Laravel sessions, existing login/register. |
| Existing JSON/HTML endpoints | `/cart/add`, `/cart/drawer`, `/wishlist/toggle`, `/search/suggest`, `/product/{slug}/quick` (quick-view HTML with buy box). No product-listing JSON API exists yet. |
| Admin | Staff roles in `config/zaari.php`; settings in the `settings` table (`Setting::get`); generic resource CRUD plus bespoke controllers; audit log via `Admin::log`; image uploads re-encoded with GD. |
| Security headers | `SecurityHeaders` middleware sets nosniff, frame, referrer, HSTS. **No Content-Security-Policy is set**, so WebGL, workers and blob URLs are not blocked. |
| SEO | Server-rendered titles, descriptions, canonical URLs, Organization/Product JSON-LD, `sitemap.xml`, `robots.txt`. Product and category pages are fully crawlable. |
| Analytics | GA4 and Meta Pixel are optional settings; consent-gated marketing is handled elsewhere. No first-party event tracking. |
| Browser test environment | The in-app browser here reports WebGL2 on an Intel Iris Xe GPU. I can therefore build and visually check the showroom on a real GPU. I cannot test on iOS Safari, macOS Safari, Android Chrome or Edge hardware from here (see section 11). |

Conclusion: the right integration is a **self-contained, lazily loaded Three.js module inside the existing Blade + Vite setup**, driven by new Laravel endpoints, and reusing the existing cart, wishlist, checkout and auth untouched. React Three Fiber is not justified: the site has no React and it would add roughly 45 KB more with nothing gained.

## 2. Guiding decisions

1. **Additive only.** New route, controllers, tables, JS chunk and admin module. Existing pages, cart, checkout, orders, auth and inventory code are not modified, except a small entrance teaser on the homepage and one menu link.
2. **Nothing loads until the visitor chooses to enter.** The homepage teaser is plain HTML/CSS. `/virtual-store` ships a lightweight page first (server-rendered, crawlable). The 3D code is a separate Vite chunk, fetched only when "Enter Showroom" is pressed and only if the device passes a capability check.
3. **Honest 3D.** The showroom building, shelves, lighting and signage are real 3D geometry. Shoes are shown as **photographic displays** (the product's real photos on lit display plinths and frames) unless a genuine GLB model has been uploaded for that product, in which case the real model is rendered. A flat photo is never presented as a 3D shoe.
4. **Real data only.** Every product, price, size, grade and availability on a display comes from the database. Nothing is hard-coded. A department with no available products is hidden.
5. **Laravel stays in charge.** Cart, wishlist, checkout, prices, stock validation and orders all go through the existing endpoints.
6. **Fallback first.** Traditional shopping is always one click away, and the no-WebGL / performance paths are complete experiences in their own right.

## 3. Technology

| Choice | Decision | Reason |
|---|---|---|
| Three.js | **Yes**, npm dependency, dynamic `import()` in its own chunk | Needed for the showroom. Tree-shaken imports only (renderer, scene, cameras, lights, geometry, materials, GLTFLoader, texture loader). |
| GSAP | **Yes, inside the showroom chunk only** | Camera timelines, entrance sequence, panel and focus transitions. Normal pages keep the small in-house `motion.js`. |
| React Three Fiber | No | No React in the stack. |
| Blender | Optional, for later | I cannot run Blender here. Stage 2 builds the architecture procedurally in code (box, extrude, plane geometry with generated textures). The asset pipeline (GLB upload, validation, display) is built so real Blender models and shoe scans drop in later. |
| Audio | Web Audio API, **synthesised** | No audio files to license or download: a soft ambient bed and short UI/entrance sounds generated in the browser, off by default. |
| Physical lighting | Baked-look lighting: a small number of real lights, emissive strips, generated light-map style gradients, cheap environment reflections | Real-time shadows only on High quality. |

New dependencies: `three`, `gsap` (both runtime, both loaded only by the showroom chunk). No PHP packages.

## 4. Experience design

**Entrance (`/virtual-store` landing).** A cinematic storefront scene: dark architectural facade, ZAARI logo as lit signage, glass doors with a faint interior glow and a slow camera push-in. Three clear buttons: **Enter Showroom**, **Explore Collections** (conventional collections page), **Continue Shopping** (home/shop). The scene starts only after a capability check; until then the page shows a static branded hero and the same three buttons.

**Interior.** One connected hall with a central atrium and department bays arranged around it: ivory walls, charcoal ceiling and floor with controlled glossy reflection, brass-gold trims, display plinths, wall shelving, glass cases for premium finds, digital screens, hanging directional signage. Style target is a boutique, not a game: no neon, no avatars, no free-flying.

**Departments (admin-configurable).** New Arrivals, Premium Finds, Nike, Adidas, Puma, New Balance, Running, Casual Sneakers, Sports Footwear, Best Deals. Each is a bay with its own accent colour/signage text and up to 8 displays (mobile: 6). A department is either **rule-based** (brand, category, collection, newest, on sale, price band, grade) or **hand-picked**, or both (pinned products first, rules fill the rest). Rules use real columns only.

**Navigation.** Two modes:
- *Cinematic tour*: an automatic path through departments with section introductions; any input pauses it.
- *Interactive*: **waypoint travel** (click/tap a hotspot, a bay sign, the mini-map, or use arrow keys / on-screen buttons) with smooth eased camera glides, plus limited drag-to-look (yaw and pitch clamped, damped). No free walking, no unbounded rotation, capped acceleration: this is how motion sickness is avoided. A persistent guide button explains controls. A visible **Exit to normal site** is always present.

**Product interaction.** Select a display: the camera eases in, the product panel slides up (mobile: bottom sheet; desktop: side panel) with real photos (swipe gallery), name, brand, price (sale price shown when active), condition grade, size selector with live stock per size, availability, **View product**, **Add to cart**, **Wishlist**. If a GLB exists: orbit, zoom, pan, lighting presets. Otherwise a photo viewer with all real photos.

**Sound.** Off by default, one clear toggle, volume slider, mute, remembered per browser. Never required for anything.

## 5. System architecture

```
Browser                                     Laravel
-------                                     -------
/virtual-store (Blade, crawlable)  <------  VirtualStoreController@show
  |  Enter pressed + capability check
  v
showroom chunk (three + gsap)      <------  Vite build (separate chunk)
  |                                
  |-- GET /virtual-store/data   ---------->  ShowroomService::payload()   (cached ~60 s)
  |-- GET /virtual-store/availability --->  live stock for visible products (never cached)
  |-- POST /cart/add (existing) ---------->  CartService  (server validates stock)
  |-- POST /wishlist/toggle (existing) --->  existing
  |-- POST /virtual-store/events --------->  ShowroomEvent (first-party, no personal data)
```

### Data model (additive migrations, later stages)

- `showroom_sections`: slug, title, tagline, accent colour, kind (`rules`/`manual`/`mixed`), `rules` JSON (brand, category ids, collection id, newest, on_sale, price_min/max, grade), link URL to the conventional page, `slot_limit`, position, `is_active`.
- `showroom_section_products`: section, product, position, `is_featured` (hand-picked displays).
- `showroom_models`: product, GLB path, size bytes, triangle count, checksum, `hotspots` JSON (label, 3D position, optional photo index), `is_active`.
- `showroom_events`: event type, product/section ids, random per-visit id (not tied to a user), quality tier, device class, created_at. No names, emails, phones or IPs.
- Settings (`settings` table, via `Setting`): showroom enabled, entrance title/subtitle/banner, audio enabled, default quality, promo screen copy and images.

### Endpoints

- `GET /virtual-store`: server-rendered page, metadata, structured data, a crawlable list of departments and product links (`<noscript>` and visible fallback list), canonical URL, `noindex` never.
- `GET /virtual-store/data`: JSON for enabled sections with their products: id, slug, name, brand, current price, original price, condition grade, up to 6 image URLs in three sizes, sizes with stock, availability, model URL and hotspots, product URL.
- `GET /virtual-store/availability?ids=1,2,3`: live stock for the products on screen; the client calls it when a panel opens and every 30 s while open. A sold pair flips to "Sold" without a reload.
- Admin routes under `admin/showroom/*`, permission `showroom` (admin, manager).

### Frontend structure (`resources/js/showroom/`)

- `index.js` (entry of the lazy chunk), `capability.js` (WebGL2/memory/cores/pointer checks, FPS probe), `quality.js` (tiers), `scene/` (building, bays, displays, lighting, screens, signage), `camera.js` (waypoints, tour, clamped look), `data.js` (fetch + caching), `panel.js` (product panel, gallery, size picker, cart), `audio.js`, `analytics.js`, `dispose.js` (releases geometries, materials, textures, listeners on exit).

## 6. Performance plan and budgets

| Budget | Target |
|---|---|
| Normal pages | No change in JS/CSS weight (showroom code never loaded there). Homepage teaser: HTML/CSS plus one optimised image. |
| `/virtual-store` landing before entering | Under 60 KB extra JS (loader and capability check only). |
| Showroom chunk, gzip | Under 280 KB JS total (three, tree-shaken ~150 KB, gsap ~25 KB, own code). |
| Scene textures and geometry | Under 3 MB combined for the building; product textures loaded on demand, 512 px (Balanced/High) or 256 px (Performance), compressed JPEG/WebP. |
| Draw calls / triangles | Mobile: under 150 calls, under 150k triangles. Desktop: under 400 calls, under 600k triangles. |
| Frame rate | Desktop 60 fps; mobile 30 fps minimum, with automatic step-down. |
| Time to interactive (enter pressed) | Under 4 s on a mid-range phone over 4G; progressive loading shows the hall first, then fills displays near the camera. |

Techniques: dynamic import and progressive scene build, instanced meshes for repeated shelves/plinths, frustum culling, distance-based loading of product textures, texture size caps, shared materials, pixel-ratio caps (2 / 1.5 / 1), render-on-demand when idle (no continuous loop when nothing moves), pause on hidden tab, explicit disposal on exit, 60 s server cache for `/data`, ETag.

**Quality tiers:** High (shadows, reflections, ambient animation), Balanced (no shadows, simpler reflections), Performance (flat lighting, reduced geometry, fewer animated objects, 30 fps cap), and **2D** (the existing shop). Auto-selected from device checks and a short frame-time probe, switchable manually any time, remembered.

## 7. Hybrid shopping integration

Add to cart uses `POST /cart/add` with the chosen variant; the server validates stock exactly as on the normal site and the existing cart drawer/count update. Wishlist and login/checkout are the existing pages. The showroom keeps no separate cart or account. Because the 3D view is visual only, a customer can always open the normal product page (link in every panel) or leave via the persistent exit button. The existing header links to Search, Wishlist, Cart and Account remain reachable (an exit/overlay bar inside the showroom exposes cart count, wishlist and account).

## 8. Admin module (Stage 7)

Enable/disable the showroom; entrance title, subtitle and banner; sections (create, order, enable, rules, pinned products, accent, signage text, destination link); promotional screen content; GLB upload per product with validation (extension and magic bytes `glTF`, size cap 15 MB, triangle and texture sanity checks on upload, stored outside executable paths, served with correct headers and never executed); hotspots; audio on/off; default quality. No code change needed to feature a product or department.

## 9. Accessibility, SEO, analytics

- Keyboard: every control reachable; arrow keys travel between waypoints; Escape exits panels; visible focus; guide dialog.
- Reduced motion: no autoplay tour, instant transitions, no ambient animation, static scene option.
- Screen readers: the product panel and department list are real HTML (not canvas); a full text version of the showroom (the crawlable list) is reachable from the landing page and in the exit menu.
- SEO: `/virtual-store` is indexable with unique title/description and canonical; product and category pages are unchanged; essential product content never lives only in WebGL.
- Analytics (first-party, anonymous plus GA4 when configured): showroom view, entry (and entry rate), department visits, product selected, product-page click, add-to-cart from showroom, and **purchases originating from the showroom** (the add-to-cart carries a `showroom` source that is carried onto the order line). No personal data in events.

## 10. Stages

| Stage | Content | Output you will see |
|---|---|---|
| 1 | This audit and architecture | This document (done) |
| 2 | Showroom environment and cinematic entrance using procedural architecture | `/virtual-store` landing + enter sequence, live in the browser |
| 3 | Navigation: waypoints, tour mode, clamped look, mobile controls, guide, departments as empty bays | Walk-through of all bays, mobile and desktop |
| 4 | Real products and inventory on the displays, live availability, product panel (photos, size, grade, stock) | Real catalogue on shelves |
| 5 | Existing cart, wishlist, checkout; showroom-source tracking | Add to cart and checkout from the showroom |
| 6 | Premium animation, lighting polish, synthesised optional audio | Final motion and sound |
| 7 | Admin module and GLB upload pipeline | Manage everything without code |
| 8 | Optimisation: tiers, mobile scene, budgets measured | Performance numbers |
| 9 | Testing and production readiness | Testing report, deployment |

Each stage ends with automated tests, a visual demonstration and a short report. Nothing is marked complete without tests.

## 11. Honest limits

- I can verify on desktop Chromium with a real GPU. I **cannot** run iOS Safari, macOS Safari, Edge, or physical Android phones from this environment. Mobile rendering will be tested with device emulation and performance throttling here, and the testing report will list exactly what still needs a physical-device check by you (a checklist will be provided).
- I cannot produce Blender-modelled shoes or scans. The showroom architecture will be procedural; shoes are photo displays until you supply real GLB models, which the system will support.
- Audio is synthesised (ambient and UI sounds), not recorded music.
- Hosting is shared: the experience is client-side rendered, so server load stays low; the only new server work is two cached JSON endpoints.

## 12. Decisions needed before Stage 2

1. **Dependencies:** approve adding `three` and `gsap` (lazy-loaded, showroom only).
2. **Procedural showroom now, real Blender assets later:** approve building the architecture in code.
3. **Photo displays for shoes** until real GLB models exist.
4. **Homepage entrance:** a cinematic teaser band under the hero plus a header link, rather than replacing the hero. (Hero stays; the teaser opens `/virtual-store`.)
5. **Analytics:** first-party anonymous events plus GA4 events when GA4 is configured.

## 13. Stage 2 status (built and tested)

Built: `/virtual-store` landing page (plain HTML: three choices, crawlable department list), lazy loader, capability check with three quality tiers, the procedural boutique (street, glass facade with the real ZAARI wordmark sign, sliding glass doors, hall with ceiling light strips, ten department bays with signage, shelves, plinths and lit floor pools, central atrium with bench and ring chandelier, hanging direction boards, animated digital wall screen), the cinematic entrance sequence (street push-in, doors open, glide into the hall), Skip intro, Exit showroom, reduced-motion path, disposal on exit, and a homepage teaser band that loads no 3D code. Shelves and plinths are empty display positions ready for real products in Stage 4.

Measured here (desktop Chromium, Intel Iris Xe, 1280x720):
- Showroom chunk (three + gsap + scene) **167 KB gzip** (budget 280 KB). Loader **2.2 KB gzip**. Main storefront bundle **unchanged** (25.6 KB gzip).
- Time from pressing Enter to ready scene: about **0.7 s** locally (no network latency).
- Render cost per frame: High 7.6 ms, Performance 5.5 ms (GPU included), 125–139 draw calls, about 11–13k triangles, 104 geometries, 27 textures. Budgets met by a wide margin. Note: the in-app browser caps animation at about 17 fps regardless of the page, so frame cost was measured with a synchronous render benchmark instead of watching the frame rate.
- Tests: `tests/Feature/Showroom/Stage2VirtualStoreTest.php` (landing content, nothing 3D on other pages, off switch, teaser, assets, bundle budgets).

Not yet built (later stages): navigation and tour (Stage 3), real products and live availability (Stage 4), cart/wishlist inside the showroom (Stage 5), audio and final polish (Stage 6), admin module and GLB uploads (Stage 7), manual quality switcher and mobile-specific simplification (Stage 8). Not tested on physical iOS, Safari, Edge or Android hardware; the Performance tier is dark outdoors by design and will be tuned in Stage 8.

## 14. Stage 3 status (built and tested)

Built: waypoint navigation (the hall plus ten department vantage points) with eased glides whose duration grows with distance and is capped, drag-to-look with hard limits (yaw about 57 degrees, pitch about 23 degrees, damped, no roll), optional cinematic tour that stops the instant the visitor drags, taps, presses a key or opens the guide, glowing ring hotspots over each department display (tap or click to travel, hover label on desktop), department section card (number, name, tagline, link to the ordinary page), department menu with a clickable floor plan, first-visit navigation guide (reopen with the `?` button or key), screen-reader announcements on arrival, large touch controls (Previous, Departments, Next, Tour, Guide), keyboard control (arrows, Home, End, T, M, H or ?, Esc closes guide then menu then exits), reduced-motion path (instant moves, no tour), nothing moves while the entrance is still playing.

Checked in the browser (desktop and 390 px phone width): guide, arrival at departments with card and announcement, menu and floor plan, tour stepping through departments and stopping on drag, drag-to-look, hotspot hover label and tap travel, mobile layout. Tests: `tests/Feature/Showroom/Stage3NavigationTest.php`.

Known behaviour: from the hall vantage the department rings sit outside the view, so the hall is navigated with the arrows, the menu, the floor plan, the tour, or by dragging to look to either side where the rings come into view. The Stage 4 product displays make the rings more prominent. Showroom chunk is now about 173 KB gzip (budget 280 KB).

## 15. Stage 4 status (built and tested): real products and live inventory

Built: `ShowroomService` (department rules, product description, live availability), endpoints `GET /virtual-store/data` (departments with products, cached 60 s, throttled) and `GET /virtual-store/availability?ids=` (never cached, at most 60 ids, throttled), the crawlable landing page now lists real products per department, empty departments are neither listed nor built, variable bay layout (departments are split between the walls and centred), photographic product displays on the shelves and a feature plinth, product selection (camera eases in, panel opens), product panel (real photo gallery, price and sale price, condition grade, pre-owned flag, colour and size choice with stock per variant, availability line, link to the ordinary product page in a new tab), live refresh when the panel opens and every 30 seconds, and a SOLD overlay on every display of a product the moment the server says it is gone.

Department rules use only real columns: New Arrivals (published in the last 45 days), Premium Finds (featured or Grade A), brand departments (brand equals), Running / Casual Sneakers / Sports (words in the category, name or product type), Best Deals (a sale that is active now). Up to 13 products per department (feature plinth plus 12 shelf places); balanced quality shows 10, performance 6.

Honest limits: the displays are photographs of the real products on lit cards, not 3D shoe models (3D model support arrives with the upload pipeline in Stage 7). Photo textures are loaded only for the current department and its neighbours and released when far away. Add to cart and wishlist are Stage 5; the size and colour choice in the panel is already tracked per variant for that. Checked in the browser with the local demo catalogue at desktop and 390 px widths, including a simulated sell-out. Tests: `Stage4DataTest`, `Stage4PanelTest`.

## 16. Stage 5 status (built and tested): cart, wishlist, checkout and attribution

Built: **Add to bag** in the product panel (enabled only for a real in-stock size, and colour where there is more than one; a single remaining choice is pre-selected; the button shows the real price). It calls the existing `POST /cart/add`, so the showroom has no cart of its own: the same bag, the same count, the same server-side stock checks (out of stock, only N left, no longer available) with the server's own wording shown in the panel, and a fresh availability check after any refusal. After adding: View bag and Checkout links (the existing pages). **Wishlist** uses the existing `POST /wishlist/toggle`; signed-in customers see the real saved state (returned by the availability endpoint), guests are offered Sign in. The showroom bar shows bag count, wishlist, account, normal shop and exit, and the bag count stays in step with the normal site. Guests can shop without an account.

Attribution: a line added from the showroom carries `source = showroom` (cart line, then order line); an order containing any such line gets `orders.source = showroom`; ordinary orders stay null. Re-adding the same item the ordinary way does not erase the source. Only the value `showroom` is accepted.

Analytics: `showroom_events` (anonymous: random per-tab visit id, event name, optional product id and department, quality tier, mobile/desktop; no names, emails, phones, user ids or IPs) via `POST /virtual-store/events` (batched, validated, throttled). Events: view, enter, section, select, view_product, add_to_cart, wishlist, checkout_click, exit. Mirrored to Google Analytics only if the site already loads it. Purchases from the showroom are the orders with `source = showroom`. Admin reporting on these arrives with the admin module (Stage 7).

Not changed: checkout, order processing, authentication and stock logic. Tests: `Stage5ShoppingTest` (11 tests).

## 17. Stage 6 status (built and tested): motion, lighting and optional sound

Motion (purposeful, nothing loops for decoration except very quiet ambience):
- **Entrance:** the building switches on. The ZAARI sign fades up first, the hall lights rise from dim to full while the camera approaches, a soft chime sounds as the doors open (only if sound is on). After the entrance the lights breathe by about 3 percent, barely perceptible.
- **Displays:** product displays and plinth cards appear one after another as the hall opens, with a gentle overshoot; choosing a shoe gives that card a small lift before the camera eases in. A soft halo glows behind each feature display (not on the lowest quality). The plinth rings turn slowly and the feature display sways a little.
- **Interface:** department card and product panel slide in; the loading screen and the stage fade rather than cut; adding to the bag bumps the bag icon.
- **Dust:** about 70 slow motes drift through the light on High quality only.
- **Reduced motion:** no entrance animation (lights simply on), displays appear instantly, no pulse, no dust, no ambient breathing, no bag bump, no tour.
- **Lighting:** the floor is darker and glossier so the lit cards and brass read clearly.

Sound (Web Audio, synthesised, no files):
- **Off by default.** No audio context exists until the visitor presses the speaker button (verified: zero contexts before the click, one running afterwards, suspended again when turned off). The button is always visible in the showroom bar, shows its state, has a labelled volume slider once on, and `S` toggles it. The silent experience is complete and nothing depends on sound.
- A remembered "on" never starts by itself: it waits for the first tap or key press. Sounds: quiet pad and room tone, entrance chime, soft travel swoosh, selection tick, bag confirmation. A compressor keeps everything gentle; audio is released when leaving the showroom.
- Admin switch: `SHOWROOM_AUDIO=false` removes the controls entirely (Stage 7 puts this in the dashboard).

Measured: showroom chunk about 182 KB gzip (budget 280 KB), loader 3.0 KB. Tests: `Stage6PolishTest`. Known: on a very narrow screen the department card still sits over the lower part of the plinth display; the compact mobile card is part of Stage 8.

## 18. Stage 7 status (built and tested): administration and 3D models

Built: an admin module (permission `showroom`, admin and manager) with **settings** (on/off, sound on/off, entrance headline and text, big-screen text, starting quality, optional banner image), **departments** (create, edit, order, switch off, delete; rule, hand-picked or both; accent colour; ordinary-page link; 1 to 13 display places; the ten defaults are seeded), **pinning** with explicit order, **3D models** (upload, replace, hide, delete, up to eight hotspots), and a **report** (funnel, departments, products, device and quality split, showroom orders and revenue). The scene and landing page read all of this from the database; the department cache is cleared on every admin change.

Model uploads are checked before storage (`GlbInspector`): `.glb` only, `glTF` header, version 2, declared length, readable description, no external references, only allowed required extensions, at least one mesh, triangle count computed from the file, size cap, texture cap. Stored under a random name with a checksum; never executed. The viewer (rotate, zoom, pan, reset, lighting presets, hotspots, keyboard) is its own small lazy chunk (about 19 KB gzip) loaded only when "View in 3D" is pressed, and exists only for products with an approved model.

Verified in the browser with a test cube model (viewer opened, hotspots shown, controls present, no errors; test data removed afterwards). Tests: `Stage7AdminTest` (13), `Stage7ViewerTest` (2). Documents: `ZAARI_3D_ASSET_GUIDELINES.md`, `ZAARI_SHOWROOM_ADMIN_GUIDE.md`.

## 19. Stage 8 status: optimisation (done)
- `perf.js` frame-time watchdog with automatic one-step quality reduction; manual choice always wins.
- Quality menu in the HUD switches tiers in place (scene disposed and rebuilt at the current waypoint).
- Idle throttle (24 FPS after 4 s without input on Balanced/Performance), hidden-tab pause.
- Data Saver / slow-connection handling, retry-lighter path, compact mobile section card.
- Budgets enforced by `tests/Feature/Showroom/Stage8OptimiseTest.php`; measurements in `ZAARI_3D_PERFORMANCE_REPORT.md`.
- Not covered: physical-device testing (Stage 9 checklist).
