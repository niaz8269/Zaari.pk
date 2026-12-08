# ZAARI 3D Showroom: Performance Report (Stage 8)

All figures were measured on the development machine (Intel Iris Xe integrated graphics, Windows 11) in the Claude desktop app's built-in browser, against `npm run build` output. **No real phone, Safari or Edge hardware was available**, so mobile numbers come from viewport/DPR emulation and the lighter tiers, not from a physical device. Treat them as indicative; the device checklist in the testing report covers real hardware.

## Download budgets (gzip)
| Asset | Size | Budget | Loaded when |
|---|---|---|---|
| `showroom-loader` | about 4 KB | 8 KB | Every `/virtual-store` visit |
| `showroom` chunk (three + gsap + scene) | about 185 KB | 280 KB | Only after "Enter Showroom" |
| `modelviewer` chunk | about 19 KB | none | Only when a product with an approved GLB is opened |

The normal shop and home page do not load any 3D code. Budgets for the loader and showroom chunk are enforced by `Stage8OptimiseTest`.

## Quality tiers
| Tier | Pixel ratio | Lights / detail | Screens | Products per bay | FPS cap |
|---|---|---|---|---|---|
| High | 2 | full | yes | 13 | none |
| Balanced | 1.5 | reduced | yes | 10 | none |
| Performance | 1 | minimal | no | 6 | 30 |

Start tier is chosen from device hints (cores, memory, touch, Data Saver, slow connection) and the admin default; a visitor's manual choice (`zs_quality`) always wins.

## Measured render cost (desktop, per frame, CPU submit time)
- High: about 7.6 ms; Performance: about 5.5 ms.
- Draw calls about 125-139, triangles about 11-13k in the hall (High).
- Emulated mobile viewport (390x780, Balanced): 44 draw calls, about 1.4k triangles, 28 textures, 0.21 ms per frame. Visual check: product card, HUD, quality button and Departments bar all fit without overlap.

## Runtime protections added in Stage 8
- **Watchdog (`perf.js`)**: after a 3 s grace period and 60 warm-up frames, if 60% of a 120-frame window runs slower than 22 FPS, the showroom steps down one tier (High to Balanced to Performance), shows a toast and remembers it (`zs_quality_auto`). It never overrides a manual choice. Verified by blocking the main thread: High switched to Balanced with the toast shown.
- **Idle throttle**: on non-High tiers, after 4 s without input and with no movement or open panel, rendering drops to 24 FPS. Hidden tabs render nothing.
- **In-place tier switching**: the quality menu rebuilds the scene at the visitor's current waypoint without a page reload. Memory was stable over 5 consecutive switches (the previous scene is fully disposed).
- **Connection awareness**: Data Saver forces Performance; slow connections get a note recommending the normal shop.
- **Failure path**: "Try again, lighter" relaunches at Performance; "Continue Shopping" is always visible.

## Known limits
- Real-device frame rates on mid-range Android and iOS Safari are unmeasured.
- The in-app browser throttles timers when its pane is hidden, so timing was taken with the pane visible.
- GPU time is not measurable from the page; the figures are CPU submit time plus visual smoothness.
