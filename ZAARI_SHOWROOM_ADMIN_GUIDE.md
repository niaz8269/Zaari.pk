# ZAARI — Virtual Store admin guide (Step F)

For staff with the Showroom permission (Manager, Admin). All screens are under Admin → Virtual store.

## Layouts (per department)
Admin → Virtual store → Departments → open a department → **Layout**. Three ready-made arrangements; you never type positions or coordinates.

| Layout | What visitors see |
|---|---|
| **Standard** (default) | The first product on the central stand, up to 12 more on the three shelves, eye-level shelf first. |
| **Gallery** | The first product on the stand and only the eye-level shelf filled (5 products). More room around each pair. |
| **Shelves only** | No feature stand; up to 12 products across the shelves, eye level first. |

"Display places" still caps how many products a department uses; the layout then limits it further if the layout has fewer places. Products are always the real ones chosen by the department's rule or your pins.

## Lighting
Admin → Virtual store → Settings → **Lighting** (store-wide): **Warm boutique** (the original look), **Bright daylight**, **Evening spotlight**. Only colour and brightness change; nothing moves. The performance tiers (High / Balanced / Performance) still decide how many lights a phone gets.

## Preview before you publish
- A department with "Department is on" unticked is a **draft**: visitors never see it.
- **Departments → "Preview (includes switched-off)"** opens the real store as a staff-only preview that also shows the drafts, with a gold bar. Build or change a department, keep it off, preview it, then tick it on.
- **Settings → Lighting → "Try it"** opens the store with that lighting **without saving**. Pick the one you like and press Save.
- Previews are staff-only (visitors adding `?preview=1` get the normal store), never cached, hidden from search engines, and **not counted** in the usage report.
- A preview shows saved departments. Save first, then preview. Departments with nothing in stock are still left out, as for visitors.

## Not in Step F
- Free placement of products by coordinates (deliberately not offered: it is easy to break the scene).
- Per-department lighting, or custom colours for lights.
- Scheduled go-live for a department.
- Real-device and screenshot checks of every layout × lighting combination (Step H). Tested here by automated tests and one in-browser render of the Evening look with no errors.
