# ZAARI Motion Design System

Phase 3. One motion language for the whole storefront: quiet, slow to settle, never in the way of buying.

## 1. Technology decision

| Option | Decision | Why |
|---|---|---|
| CSS transitions + keyframes | **Used** | Runs off the main thread, zero bytes of library, works on low-end phones |
| One vanilla module, `resources/js/motion.js` (~270 lines) | **Used** | Scroll reveal, stagger, split headlines, parallax, tilt (tiles only), fly-to-bag, navigation progress, dialog focus handling |
| Alpine.js (already in the project) | **Used** | State for drawers, gallery, buy box. No second state system |
| View Transitions API | **Used** | Cross-page fade and product image morph. Browsers without it simply navigate normally |
| GSAP / Framer Motion | Not used | The site is server-rendered Blade. Nothing here needs a timeline engine |
| Three.js / WebGL | Not used | Depth is done with CSS perspective. A 3D scene is not justified for a shoe catalogue on mobile data |

Built size after Phase 3: CSS 21.7 kB gzip, JS 24.2 kB gzip (Alpine included). No new dependencies.

## 2. Tokens (`resources/css/motion.css`, `:root`)

| Token | Value | Use |
|---|---|---|
| `--m-instant` | 120ms | Press / tap feedback |
| `--m-fast` | 220ms | Hover, colour, small state changes |
| `--m-base` | 420ms | Drawers, sheets, menus, image swaps |
| `--m-slow` | 800ms | Scroll reveals, headline words |
| `--m-cine` | 1400ms | Hero, brand-story mask |
| `--m-stagger` | 80ms | Gap between siblings |
| `--e-out` | `cubic-bezier(.16,1,.3,1)` | Default. Fast start, long settle |
| `--e-in-out` | `cubic-bezier(.65,0,.35,1)` | Masks, curtains, fly-to-bag |
| `--e-soft` | `cubic-bezier(.25,.6,.3,1)` | Hovers |
| `--e-spring` | `cubic-bezier(.34,1.56,.64,1)` | Small confirmations only: heart, bag count, selected size |

Rules: animate `transform` and `opacity` (plus `clip-path` for one mask). Never animate layout properties, except the `grid-template-rows` collapsible, which is cheap and contained.

## 3. Declarative hooks (HTML attributes)

| Attribute | Effect |
|---|---|
| `data-reveal="up\|left\|right\|scale\|mask"` | Reveals once when scrolled into view |
| `data-stagger` | Children reveal one after another, restarting per visual row |
| `data-split` | Headline words rise out of a mask. Full text stays in `aria-label` |
| `data-parallax="0.06"` | Depth parallax. Desktop fine pointers only |
| `data-tilt="4"` | 3D tilt toward the pointer, max degrees. Desktop only. Collection tiles only, never product cards |
| `data-flash` | Brief gold flash when the element's text changes |
| `data-cart-badge` | Bag count bumps when it changes |
| `data-gallery-main`, `data-product` | Source image for fly-to-bag and the shared product transition |
| `data-no-busy` (on a form) | Opt out of the automatic submit spinner |

Automatic: every page `h1` with plain text is split, and any grid made only of product cards is staggered, so pages without explicit hooks still match.

`window.zaariMotion.refresh(element)` applies the hooks to content injected later (quick view).

## 4. Component classes

| Area | Classes |
|---|---|
| Overlays | `.ov-t` + `.ov-closed` on the wrapper (Alpine `x-transition`), `.ov-backdrop`, `.ov-panel` with `.ov-right` (bag), `.ov-left` (menu), `.ov-top` (search), `.ov-sheet` (quick view: bottom sheet on phones, modal on desktop), `.ov-sheet-lg` (filters), `.ov-pop` (lightbox), `.sheet-grip` |
| Hero | `.hero-media`, `.hero-copy`, `.hero-float`, `.scroll-cue`, `.hero-dot` |
| Cards / tiles | `.card-media`, `.card-view` (Alpine `cardViews`), `.card-badges`, `.card-swatch`, `.card-quick`, `.tile`, `.tile-copy` |
| Product page | `.is-swapping`, `.thumb`, `.sticky-t` / `.sticky-closed`, `.fly-img`, `.nudge`, `.check-draw`, `.is-done` |
| Cart | `.cart-line`, `.is-fresh`, `.is-removing`, `.empty-bag` |
| Feedback | `.spinner`, `.shimmer`, `.flash-in`, `.err`, `.value-flash`, `.bump`, `#nav-progress` |
| Navigation | `.link-u`, `.mega-t` / `.mega-closed` / `.mega-panel`, `.collapse-z`, `.marquee` |
| Misc | `.chip`, `.snap-x-z` (slider), `.step-dot`, `.step-line`, `.rule` |

## 5. Behaviour by area

- **First visit**: a 1.1 s ivory curtain with the wordmark, once per session, homepage only. `pointer-events: none`, so it never blocks input.
- **Hero**: image settles from 114% scale, headline words rise, copy and buttons follow, a layered second image floats on wide screens, light parallax on desktop. Slides change every 7 s and pause on hover, focus, hidden tab and reduced motion.
- **Product card**: the card itself stays flat and still (no zoom, no tilt). On hover it cross-fades through the product's other angles (up to 4 photos of the cover colourway, 1.3 s each, with a thin progress indicator) and returns to the cover on leave. The extra photos are downloaded only on first hover, focus or touch. On touch, a horizontal swipe on the photo browses the angles. Desktop also gets a lifted shadow and a Quick view bar; touch gets an always-visible 44 px quick-view button.
- **Product page**: image cross-fade on thumbnail, swipe or colour change; hover zoom on desktop; fullscreen viewer with arrows, swipe, counter and Esc; selected size and colour pop.
- **Add to bag**: `Select a size` → shake and inline message if no size → `Adding…` with spinner → server responds → `Added to bag` with drawn tick. On desktop the product image then flies to the bag icon, the count bumps and the drawer opens about 0.5 s later. **All success feedback sits after the `await` on `/cart/add`. If the request fails, the button returns to `Add to bag`, the server's message is shown and nothing animates.**
- **Wishlist**: the heart fills and pops only after `/wishlist/toggle` answers.
- **Bag drawer**: slides from the right, lines stagger in on open only, skeleton while loading, removed line slides out, drawn empty state.
- **Search**: panel drops from the top, skeleton rows, results stagger.
- **Filters**: bottom sheet on phones with sticky Apply bar, static sidebar on desktop.
- **Menus**: mobile drawer from the left with collapsible sub-menus; desktop mega menu with staggered links.
- **Forms**: focus ring, shake on invalid, submit buttons show a spinner and lock on classic form posts.
- **Page changes**: 2 px gold progress bar plus a short cross-fade. No full-screen loader. Back/forward and deep links are untouched.

## 6. Mobile rules

- No parallax, no tilt, no fly-to-bag on touch devices or below 1024 px.
- Reveal travel is 16 px instead of 28 px and runs 560 ms instead of 800 ms.
- No scroll-jacking anywhere. Swipe handlers only react to clearly horizontal gestures.
- Tap targets on product controls are at least 44 px.

## 7. Accessibility and resilience

- `prefers-reduced-motion: reduce`: the `motion` class is never added, so nothing is hidden; all durations collapse; hero auto-rotation, marquee, parallax, tilt and fly-to-bag stop. Switching the setting mid-session takes effect immediately.
- Nothing is hidden without JavaScript. If the script fails to load, a 4 s failsafe removes the `motion` class; a `<noscript>` rule does the same.
- Split headlines keep their full text in `aria-label`; the word spans are `aria-hidden`.
- The marquee repeats are `aria-hidden`; it pauses on hover and when the tab is hidden.
- Product grids are plain server-rendered HTML. Reveal only changes opacity and transform, so crawlers see everything.

## 8. Performance

- One `IntersectionObserver` for all reveals; elements are unobserved after revealing.
- Parallax and tilt share `requestAnimationFrame`, run only for in-view elements and are skipped on hidden tabs.
- Listeners are passive; all are removed if reduced motion is switched on.
- `will-change` is set only while an element waits to reveal.

## 9. Adding motion to a new page

1. Put `data-reveal="up"` on section headers and `data-stagger` on grids.
2. Use `.ov-*` for any new overlay instead of writing new transitions.
3. Use the tokens. Do not introduce new durations or easings.
4. Run `npm run build`.

## Rules added after the customer walkthrough

- **Overlays** (`aria-modal="true"`): the page behind does not scroll, focus moves in and is trapped, focus returns to the opener on close. This is automatic for any element with `aria-modal`.
- **Headings** animate only when marked `data-split`. Do not animate every page title.
- **Sticky buy bar** appears once `[data-buy-anchor]` has scrolled above the viewport, and the WhatsApp button moves above it.
- **Tap targets** are at least 44 px even when the visible control is smaller.
- **Product cards** never zoom or tilt; hover and swipe show other photos of the same product.
