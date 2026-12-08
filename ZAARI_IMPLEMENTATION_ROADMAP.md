# ZAARI Implementation Roadmap (for your approval)

Much of the brief is already built (Phases 6 to 8 of our earlier numbering). This roadmap covers only what remains, in the brief's phase order. Nothing below has been started.

## What maps to what
| Brief phase | State |
|---|---|
| 0 Audit | This document set |
| 1 Design system | Partial |
| 2 Procurement and inventory | **Done** (our Phase 6) |
| 3 CMS | Partial |
| 4 SEO | Partial |
| 5 Blog, leads, marketing | Leads done (our Phase 7); blog and abandoned-cart recovery remain |
| 6 and 7 Showroom | **Done** (our Phase 8) except admin preview and placement presets |
| 8 Performance | 3D done; normal site unmeasured |
| 9 Security | Re-audit needed |
| 10 Final QA | Not started |

## Recommended sequence

| Step | Scope | Complexity | DB changes | New dependencies | Main risk |
|---|---|---|---|---|---|
| A. Foundations | Host cron, queue to database (**you** do the 20i step), 301 redirect manager, shop analytics events, self-hosted fonts | Medium | `redirects` | none | Analytics consent wording; redirect loops (guarded by tests) |
| B. Performance baseline | Lighthouse and PageSpeed on 4 key pages, responsive images (`srcset`, widths), fixes, before/after report | Medium | `image_variants` or generated files only | none (GD already present; AVIF only if the host supports it) | Host GD may lack AVIF: WebP stays the fallback |
| C. SEO foundation | Shared SEO fields (noindex, canonical, OG), SERP preview, sitemap improvements, `WebSite` JSON-LD, sold-pair policy, brand pages, validation notes | Medium | SEO columns on products, categories, collections, pages, posts | none | Duplicate or thin brand pages; rule: publish only with stock |
| D. CMS upgrade | Draft/published/scheduled/archived status, preview, duplicate, drag-and-drop ordering for homepage sections, banners, menus, showroom departments | High | `status`, `publish_at` columns; revision table optional | small sortable library (about 10 KB, admin only) | Regressions on the live home page; mitigated by tests and staging copy |
| E. Content and trust | Blog taxonomy, authors, related products, review replies and reports, abandoned-cart email | Medium | taxonomy tables, review reply columns | none | Email deliverability depends on your mail setup |
| F. Showroom admin v2 | Placement presets, lighting presets, preview before publish | Medium | showroom draft columns | none | Scope creep into raw coordinates (not doing that) |
| G. Security re-audit | New upload paths, roles, endpoints, backup restore test | Medium | none | none | Findings may need schema fixes |
| H. Final QA | Playwright suite with screenshots at 4 viewports, accessibility checks, docs, readiness checklist | Medium | none | Playwright (dev only) | Needs Node browsers installed locally |

## Out of scope unless you decide otherwise
Online payment gateway, React/Vue migration (not needed), VR/WebXR, any change to checkout, procurement or lead logic.

## Testing strategy
Every step adds PHPUnit tests (including failure cases such as double sale, invalid uploads, redirect loops), runs the full suite, checks the real browser at phone and desktop width, and ends with a short report. No deploy without your explicit yes; backup before each deploy.

## Documents
I will create the brief's named documents as each area is built, from what actually exists (admin guide, CMS guide, inventory guide, SEO setup guide, deployment, security checklist, testing guide, final QA). Existing files stay; the new ones will not overwrite `ZAARI_ARCHITECTURE.md`, `ZAARI_DEPLOYMENT.md` or the earlier reports.

## Decisions I need from you
1. Approve this order, or reorder.
2. Product URLs: keep `/product/{slug}` (recommended, already indexed) or move to `/products/{slug}` with 301s.
3. Add the 20i cron job when step A starts.
4. Do you want an online payment gateway in this programme? (Recommendation: not yet.)
