# ZAARI Lead Management: Architecture

How the customer-lead system is built and how it plugs into the existing ZAARI application. Companion documents: `ZAARI_CUSTOMER_SEGMENTATION.md`, `ZAARI_MARKETING_AUTOMATION.md`, `ZAARI_DEMAND_INTELLIGENCE.md`, `ZAARI_IMPLEMENTATION_REPORT.md`. Original plan: `ZAARI_LEAD_PLAN.md`.

## Principles

- A **lead** is a person who said they are interested. It is separate from a registered **customer** (`users`) and from an **order**. A lead is linked to an account or order only through an exact, explainable match (see conversion rules).
- **Stated interest is not a sale.** Interest and sales are never added together anywhere in the system.
- **Consent is explicit and separate.** Permission to answer an enquiry is stored separately from permission to send promotions.
- Reuse what exists: `users`, `orders`, `Admin::log` audit trail, the staff-role middleware, the CSV and throttle conventions. No new packages.

## Data model (migrations `2026_12_12_000001`–`000004`)

| Table | Purpose |
|---|---|
| `leads` | One row per phone number (unique `phone_e164`). Name, gender, UK size, budget band, status, assignee, source, landing page, UTM fields, consent fields, follow-up and contact dates, `user_id` link, conversion fields (`first_order_id`, `converted_at`, `conversion_basis`), soft delete. |
| `lead_categories`, `lead_brands` | One row per chosen category / brand key, so segments are indexed queries. |
| `lead_submissions` | Every form submission (kept even when the same number returns). The stored payload masks the phone number. |
| `lead_activities` | Timeline: submitted, resubmitted, status, note, assigned, follow-up, contacted, edited, linked, converted, consent, opt-out, campaign. |
| `lead_segments` | Saved filter definitions. Members are always computed live. |
| `lead_campaigns`, `lead_messages` | New-arrival campaigns and the per-customer message log. |

Money and phone conventions: phone numbers are stored in E.164 (`+923001234567`). Existing users/orders keep the local form `03001234567`; `Phone::local()` converts for matching.

## Code map

- **Capture:** `LeadController` (public `POST /leads`, opt-out link), `StoreLeadRequest` (validation, honeypot, timestamp check), `LeadService::capture()` (upsert in a transaction), `Support\Phone`.
- **Popup:** `resources/views/partials/lead-popup.blade.php` + `resources/js/lead-popup.js` (Alpine). Shown only on the home route.
- **Admin:** `Admin\LeadController` (list, profile, edit, status, notes, assign, follow-up, contacted, bulk, export), `LeadSegmentController`, `ProductMatchController`, `CampaignController`, `LeadInsightsController`.
- **Services:** `LeadSegmentService` (filters, breakdown, overview), `LeadMatchingService` (product → leads), `CampaignService`, `LeadConversionService`, `LeadInsightsService`, `WhatsApp\{WhatsAppSender, ManualSender, MetaCloudSender}`.
- **Jobs:** `SendCampaignMessage` (one queued job per message).
- **Webhook:** `WhatsAppWebhookController` (`/webhooks/whatsapp`).
- **Hooks into existing code:** `OrderService::place()` and `changeStatus()` call `LeadConversionService::forOrder()`; `AuthController::register()` and `AccountController::updateProfile()` call `forUser()`. All are wrapped so a failure can never block an order or a registration.

## Duplicate handling

One lead per normalised phone number. A repeat submission (any format of the same number) updates name and preferences to the latest values, appends a `lead_submissions` row and a timeline entry, restores a soft-deleted lead, and never overwrites first-touch source, landing page or campaign. Consent only moves forward on an explicit tick: not ticking again neither withdraws nor re-grants it, and an opted-out lead stays opted out until they tick the marketing box again.

## Permissions

| Permission | Roles | Grants |
|---|---|---|
| `leads` | admin, manager | Customer leads, segments, matching customers, demand insights, conversion |
| `leads_marketing` | admin, manager | Campaigns, CSV export |

Floor `staff` and customers get 403 on every lead URL. Enforced in routes (`staff:leads`, `staff:leads_marketing`) and tested for guest, customer, staff.

## Security and privacy

- Server-side validation (Form Request), CSRF on every form, throttles: 12/min per IP on the form, 5/hour per phone number.
- Spam: hidden honeypot field plus a signed form-open timestamp (rejects instant, forged and stale submissions). Bots receive a normal-looking success and nothing is stored.
- Phone numbers are masked in stored submission payloads; consent IP addresses are stored only as salted hashes.
- Webhook calls are accepted only with a valid HMAC signature; with no app secret configured, every call is rejected.
- CSV export neutralises spreadsheet formulas, logs the export, and needs `leads_marketing`.
- Opt-out: public tokenised link, STOP reply on WhatsApp, or staff action. Opt-out is final until the person re-consents.

## Statuses

New, Contacted, Interested, Follow-up Required, Converted, Not Interested, Inactive (configurable in `config/leads.php`). A submit from an Inactive lead returns it to New. Converted is set automatically from orders (and can be set by hand).

## Configuration

All lead options (brands, categories, budgets, UK sizes and the UK↔EU table, country codes, consent wording and version, popup timing) live in `config/leads.php`. WhatsApp settings live in `config/whatsapp.php` and `.env`.
