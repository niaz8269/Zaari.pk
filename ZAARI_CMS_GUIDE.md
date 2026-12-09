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

---

# Step E — Journal topics, review replies and reports, abandoned-cart email

## Journal topics, authors and "Shop the story"
- **Blog categories** (Admin → Blog categories): topics such as "Care guides". Each has a page at `/journal/category/<slug>`, shown as topic buttons on the Journal. A category with no published post is hidden (404) and left out of the sitemap.
- On a post, choose its **Category**, an optional **Author** (the byline; empty means "ZAARI"; it also goes into the search-engine markup) and **Shop the story**: up to four product SKUs, comma separated. Only products that really exist and are in stock are shown; unknown or sold-out SKUs are skipped silently.

## Reviews
- Only customers whose order was delivered can write a review (unchanged); you still approve each one.
- **Reply:** Admin → Reviews → "Public reply from ZAARI" (up to 600 characters, plain text). It shows under the review on the product page once the review is approved. Clear the box to remove it.
- **Report:** every published review has "Report this review" (reason + optional note). One report per person per review, recognised by a hash (no IP address stored). Nothing is hidden automatically. In Admin → Reviews choose **Reported by customers** to see the open ones; reject or delete the review if it breaks your rules, then "Mark reports as handled".

## Abandoned-cart email (OFF until you switch it on)
- Admin → Settings → Customer emails. It stays off until you tick it.
- Who gets it: **signed-in** customers with an active account who **agreed to marketing email** (account setting or the checkout tick box) and left in-stock items in their bag 6 hours to 3 days ago, and have not ordered since. **One** reminder per bag. Guest bags are never emailed (we have no email or consent for them).
- The email lists the pairs and links back to the bag. It contains **no discount and no invented urgency**, and has a one-click Unsubscribe link (also stops other marketing email to that account; order emails are unaffected).
- It runs hourly from the scheduler, so it **needs the host cron job** (see the earlier cron command). `php artisan zaari:abandoned-carts --dry` lists who would be emailed without sending.
- Delivery depends on the mail account configured on the host. Not tested against a real inbox from here.
