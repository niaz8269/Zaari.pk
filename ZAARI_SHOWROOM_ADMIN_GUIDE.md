# ZAARI Virtual Store: Admin Guide

Everything about the virtual store is managed in the admin dashboard, so no developer is needed to feature a new product or collection. Menu entries (admin and manager roles): **Virtual store**, **Showroom departments**, **Showroom 3D models**, **Showroom report**.

## Virtual store (settings)

| Setting | What it does |
|---|---|
| Virtual store is on | When off, `/virtual-store`, the homepage entrance and the data it uses all disappear; visitors simply see the normal shop. |
| Offer optional sound | Sound is always off until a visitor turns it on. Untick to remove the sound controls completely. |
| Entrance headline / text | The wording on the entrance page. |
| Text on the big screen | The line shown under the ZAARI wordmark on the digital wall inside the store. |
| Starting quality | Automatic (recommended), High, Balanced or Performance mode. Visitors can change it, and their choice is remembered. |
| Entrance banner | Optional background image (JPG/PNG/WebP, up to 6 MB, checked and re-encoded). |

The right-hand panel lists what visitors see right now: each department and how many products it is showing. It refreshes about every minute.

## Departments

The store starts with ten departments: New Arrivals, Premium Finds, Nike, Adidas, Puma, New Balance, Running Shoes, Casual Sneakers, Sports Footwear and Best Deals. Add, edit, reorder, switch off or delete them. A department with nothing available is hidden automatically.

**Name, tagline, colour, page.** The sign text, its accent colour, and the ordinary shop page that "Browse …" links to (a page on this site, starting with `/`).

**How it is filled.**
- *By rule only:* newest products (within N days), featured or Grade A, a brand, words in the category/name/type, or on sale right now.
- *Hand-picked products first, then the rule:* pinned products appear first, in the order you set; the rule fills the rest.
- *Hand-picked products only.*

**Display places.** 1 to 13 per department: one feature plinth and up to twelve shelf places. On phones in Balanced mode ten are shown; in Performance mode six.

**Pinning.** On a department's edit page choose a product and press **Pin**. Change the number beside a pinned product to reorder (the first one stands on the plinth); **Remove** unpins. Pinned products that are sold out or unpublished are skipped, never shown as available.

Rules use real product data only (brand, category, product type, sale dates, featured flag, condition grade). Nothing is invented. Changes appear for visitors immediately.

## 3D models

Choose a product, choose a `.glb` file, **Upload**. The file is checked (format, size, triangle count, no external references, no unsupported compression); a refusal tells you why. See `ZAARI_3D_ASSET_GUIDELINES.md` for how to prepare models. Each product has at most one model. For each model you can add up to eight **hotspots**, hide it without deleting it, or delete it. The product's photographs are never affected.

## Report

Choose a date range. You see how many people opened the page, entered the showroom (and the entry rate), selected a shoe, opened a product page and added to the bag; which departments and products are most visited; device and quality split; and the **orders that began in the showroom** (any order containing an item added from the store; cancelled and returned orders are excluded) with their revenue and share of all orders. Counts are distinct visits using a random per-tab id: no personal data is collected.

## Who can do what

Admin and manager roles. Floor staff and customers cannot open these screens or change anything. Every change is written to the activity log.

## Everyday tasks

- **Feature a product:** Departments ▸ choose a department ▸ Pin the product ▸ set its position to 1 to put it on the feature plinth.
- **Add a brand wall:** Departments ▸ New department ▸ rule *A brand* ▸ enter the brand exactly as it is spelled on your products.
- **Run a promotion:** New department ▸ rule *On sale right now*, or pin the discounted products.
- **Pause the store:** Virtual store ▸ untick "Virtual store is on" ▸ Save.
- **Fix something that looks wrong:** check the product is published and in stock, and that its brand/category match the department's rule.

## Configuration outside the dashboard

`.env` / `config/showroom.php`: `SHOWROOM_ENABLED`, `SHOWROOM_AUDIO` (defaults used until a value is saved in the dashboard), `model_max_mb`, `model_max_triangles`, `cache_seconds` (how long department listings are cached; availability is never cached).
