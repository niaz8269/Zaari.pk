# ZAARI — Performance report (Step B)

## Baseline (before Step B)
Lighthouse 12, mobile emulation, simulated slow 4G, run from a local Chrome against the live site on 2026-12-09.

| Page | Score | LCP | TBT | CLS | Page weight | Lighthouse "properly size images" saving |
|---|---|---|---|---|---|---|
| Home | 70 | 6.2 s | 140 ms | 0 | 3,154 KB | 2,102 KiB |
| Shop | 79 | 5.0 s | 70 ms | 0 | 1,979 KB | 1,270 KiB |
| Virtual Store landing | 83 | 1.8 s | 540 ms | 0.002 | 995 KB | 385 KiB |
| Product | 73 | 5.0 s | 230 ms | 0 | 1,671 KB | 451 KiB |

Finding: the weight is almost entirely images. Every phone downloaded the full-size photo (up to 340 KB each) for 150-pixel product cards. Scripts and CSS are not the bottleneck. These numbers are lab measurements on a throttled profile and vary by about ±5 points between runs.

## What Step B changes
- Every image uploaded through the admin now also gets smaller WebP copies (`name.w480.webp`, `.w800.webp`, `.w1200.webp`). Only widths smaller than the original are written. The original is untouched.
- Pages offer them to the browser with `srcset` and `sizes`, so a phone picks a ~480 px copy and a desktop picks a larger one. Applied to: product cards, product gallery main image and thumbnails, home hero (desktop and mobile), home category and collection tiles, collections page.
- `php artisan zaari:image-variants` creates the copies for images uploaded earlier (safe to repeat; `--force` rewrites). Until it is run on the server nothing changes, because pages only list copies that exist.
- No new dependency. Needs GD with WebP, which the host has. AVIF was not added.

## Not done in Step B
- After-numbers: they can only be measured once this is live and the backfill command has run. They will be added below.
- Real-device measurement and real-user Core Web Vitals (needs Search Console data over time).
- Showroom 3D textures are not touched (they have their own quality tiers).

## After (to be filled in after deploy)
