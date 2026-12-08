# ZAARI Phase 7: Implementation Report (Lead Generation, Lead Manager, Marketing Intelligence)

Status: built and tested locally; stages 1 to 3 and the popup/hero changes are deployed to zaari.pk; stages 4 to 7 are committed but **not yet deployed**.

## Delivered, by stage

| Stage | Delivered | Commit |
|---|---|---|
| Audit and plan | `ZAARI_LEAD_PLAN.md`, five decisions agreed | n/a |
| 1 Capture | Lead tables, phone/consent rules, duplicate handling, homepage popup, public endpoint, opt-out link | b83371b |
| 2 Lead manager | Admin Customer leads: overview cards, filters, profile, status, notes, assignment, follow-ups, bulk actions, CSV export | 7bed719 |
| 3 Segmentation | Breakdowns by size, brand, budget, category, gender; combined filters; saved segments | 2266dd6 |
| 4 Matching | Product→lead matching, "N customers match" on the product page, matching-customers list | 7eebf0f |
| 5 Campaigns | Campaigns, message log, manual mode, Meta Cloud API driver, queued jobs, signed webhook, STOP opt-out | 6624c24 |
| 6 Insights | Conversion tracking and reports, demand insights, unfulfilled demand | 11934f6 |
| 7 Journey and docs | End-to-end test, five documents, a matching fix found by the journey test | this commit |

Popup and hero work (compact single-step card, dropdowns, no scrollbar, refined button, hero accents, trust strip, first-access link): 7f65cbd, 240468e, 9870a78, 75e11d9, 8416fd6.

## Tests

Full suite: **260 tests, 7,503 assertions, all passing**. Lead-specific tests: 8 files in `tests/Feature/Leads/`.

- The complete journey test drives the brief's 11 steps through real routes: visitor, popup, saved lead, admin view, filters, new product through the admin form, matching customers, campaign, checkout, conversion, reports.
- Negative paths: duplicate submissions, invalid and foreign numbers, missing consent, honeypot and timing spam, rate limits, opt-out finality, no marketing without consent, guest/customer/staff access to every admin URL.
- Numbers (segments, matching, conversion revenue and rates, demand gaps) are checked against figures worked out by hand.
- Meta automatic sending is tested against simulated responses (payload, retries, failures, signed webhooks, STOP).

The journey test found one real defect, now fixed: product matching read only the many-to-many category list, but the admin form stores a single main category, so every lead with a category preference was wrongly excluded. Matching now reads the main category and its parents.

An old Phase 5 test that failed intermittently (order-history ordering on equal timestamps) was fixed along the way.

## Decisions taken (from the plan)

1. UK sizes stored as entered, converted to EU through an editable table (the shop's sizes are EU 36–46).
2. International numbers accepted; stored as E.164; Pakistan validated strictly.
3. Two separate, unticked consent boxes: contact about the enquiry (required) and WhatsApp marketing (optional).
4. WhatsApp: manual by default; Meta Cloud API driver included but off until configured.
5. Brand, category, budget and country lists live in `config/leads.php`.

Changes you asked for during the build: single compact popup with dropdowns and no scrollbar; subtitle and privacy paragraph removed from the card (a small Privacy policy link remains on the contact consent line); refined join button; hero enhancements; store WhatsApp number set to +923395033833.

## What you must configure before relying on it

| Item | Why |
|---|---|
| Deploy stages 4 to 7 | Not on live yet; 2 more migrations (`…000003`, `…000004`) run on deploy |
| Cron `schedule:run` in 20i, then `QUEUE_CONNECTION=database` | Needed for automatic campaigns, queued mail and reservation expiry; the scheduler then runs the queue worker every minute. Automatic sending is refused while the queue is `sync` |
| Meta WhatsApp Business account, approved template, `.env` values | Only needed for automatic sending; manual mode works without them. See `ZAARI_MARKETING_AUTOMATION.md` |
| Real privacy policy page text (`/page/privacy-policy`) | The seeded page is a placeholder; the popup links to it |
| Review consent wording and version in `config/leads.php` | Wording is yours to approve; bump the version when it changes |
| Replace demo products/photos, set real phone and bank details | Carried over from earlier phases |

## Known limitations

- One UK size per lead (matches the popup); editing allows only that one size.
- Automatic WhatsApp sending is unproven against a live Meta account.
- Campaign sales are not attributed to individual campaigns (deliberately; only signup source/campaign).
- Matching depends on category and brand words: brands outside the form's list count as "unknown", and categories are recognised by keywords in their names (editable in `config/leads.php`).
- No data-erasure screen for leads yet (soft delete exists in the model; a staff delete action is not exposed).
- Demand insights are only as good as the form answers; small samples are noisy.
- Visual checks of the admin screens were limited to tests; the popup and hero were checked in a browser at phone and short-desktop sizes.

## Deployment history for this phase

- Deployed to live (backup `zaari-db-before-phase7.sql` / `zaari-code-before-phase7.tgz`): stages 1 to 3, popup, hero, WhatsApp number. Smoke checks passed; no test leads were created on live.
- Not deployed: stages 4 to 7.
