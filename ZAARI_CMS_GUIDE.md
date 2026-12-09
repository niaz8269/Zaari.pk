# ZAARI — Content management guide (Step D)

For staff with the Manager or Admin role (permission "cms").

## Status and scheduling (pages and journal posts)
| Status | Visible to visitors? |
|---|---|
| **Draft** | No. Work in progress. |
| **Published** | Yes, once its "Go live at" time has passed. If the time is in the future it shows as **Scheduled** in the list and appears by itself at that time. |
| **Archived** | No. Kept for later; not deleted. |

- Pages: Admin → Pages → set Status and (optionally) "Go live at".
- Journal posts: set Status. With Published, a past or empty "Go live at" means now; a future time schedules it.
- Hidden items are also left out of the sitemap, the journal list and search engines.
- Scheduled items appear when the time passes; no cron job is needed for pages and posts, because the check happens when someone opens the page. (Cached copies on the host's CDN may delay it by a few minutes.)

## Preview
Each page and post has a **Preview** link (in the list and at the top of the edit form). It opens the **saved** version in any status, with a gold "Staff preview" bar, visible to logged-in staff only and marked noindex. Save first, then preview.

## Duplicate
**Duplicate** (in the list) copies a page, post, banner or homepage section as a hidden draft: the title gets "(copy)", the web address gets "-copy", images are copied, banners and sections start switched off. Nothing goes live until you publish it.

## Drag-and-drop order
Homepage sections, banners, menu items and Virtual Store departments have a ⋮⋮ handle and ▲ ▼ buttons. Drag a row (or use the buttons) and the order saves at once. Banners are ordered within their placement and menu items within their menu location.

## Not in Step D (still open)
- Scheduling for homepage sections and banner sets beyond the existing "show from / show until" on banners.
- Revision history ("undo to an earlier version").
- Preview of homepage section changes before they go live (use Duplicate: build the new section as a copy, switched off, then swap).
- Drag-and-drop for products' photos and for categories.
- Tested with automated tests and a stubbed browser check of the up/down logic; mouse dragging itself was not exercised in a real browser.
