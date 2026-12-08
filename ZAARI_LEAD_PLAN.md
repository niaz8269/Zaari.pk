# ZAARI Phase 7 — Lead Generation and Customer Intelligence: Audit and Plan

Status: plan only. No code or database changes made. Awaiting approval.

## 1. Audit findings (what exists)

- Laravel 13 / PHP 8.3 / MariaDB, Blade + Alpine 3 + Tailwind 4, no third-party runtime packages.
- Queue tables exist (`jobs`); `.env.example` uses `QUEUE_CONNECTION=database`. **Live currently runs sync** until the cron/worker is configured. Mail on live logs only until SMTP is set.
- **Customers:** `users` (phone, `marketing_consent`, role, segment, admin_notes). Orders keep their own `phone`, `email`, `user_id` (guest checkout allowed). `/admin/customers` exists (permission `customers`).
- **Phone handling:** `CheckoutController::normalizePhone` + `PakistaniMobile` rule accept **Pakistani mobiles only** and store as `03XXXXXXXXX`. Orders, users and addresses are already normalised.
- **Consent:** `newsletter_subscribers` (email-keyed: `email_consent`, `whatsapp_consent`, `source`, `token`, `unsubscribed_at`) with a working unsubscribe link. It cannot hold a phone-only lead, and it records no consent text, time or IP.
- **Products:** `brand` (free text), `gender` (men/women/unisex/kids), `category`, price. Size is an option value on variants: **EU 36–46** (plus XS–XL). Procurement pairs store size + `size_system`.
- **Admin:** declarative resources, `staff:<permission>` middleware, roles in `config/zaari.php` (marketing for admin and manager), audit via `Admin::log`, CSV export pattern with formula-injection guard.
- **Storefront:** `layouts/app.blade.php` with Alpine store `ui`; no existing popup. Throttle named buckets are the convention.
- **WhatsApp:** only a `whatsapp_number` setting (wa.me link). No API integration.

## 2. Decisions needed from you (these change the design)

1. **Size system.** You asked for UK 3–13, but the catalogue and pairs use EU 36–46. Proposal: store UK as entered, keep a UK↔EU table (UK 6=EU 39 … UK 10=EU 44, editable in config), and match against product sizes through it. Do you want that, or to switch the shop to UK?
2. **International numbers.** You asked for a country-code input. Proposal: Pakistan default, other countries accepted in E.164 format (digits, 8–15 long), stored as E.164 (`+923001234567`). Existing local format `03…` is converted for matching. OK?
3. **Consent wording.** Proposal: two separate unticked options on the popup: (a) "Contact me about my enquiry" (required to submit) and (b) "Send me new arrivals and offers on WhatsApp" (optional, default off). Marketing messages only to those with (b). Is default-off acceptable even though it lowers the marketing audience?
4. **WhatsApp sending.** Proposal: build the provider-neutral sender and message log, with a Meta WhatsApp Cloud API driver that stays **disabled** until you provide a business account, token and approved templates. Until then the admin gets a manual `wa.me` button with a prefilled message and a "mark as contacted" action. No fake sends. OK?
5. **Brand list.** Fixed list as given (plus "Other / No preference"), kept in config so it can be edited without code.

## 3. Data model (all new tables, additive migrations)

- `leads`: id, `lead_code` (e.g. `LD-000123`), name, phone_e164 (unique), phone_display, country_code, gender (men/women/both), size_uk (nullable) + `size_other` flag, budget_band, status, assigned_to (users), user_id (nullable link to account), source, landing_page, utm_source/medium/campaign, first_seen_at, last_submission_at, last_contacted_at, next_follow_up_at, converted_at, first_order_id, internal_notes, `contact_consent_at`, `marketing_consent` (bool), `marketing_consent_at`, `marketing_consent_text_version`, `opted_out_at`, consent_ip_hash, soft deletes.
- `lead_categories` (lead_id, category key) and `lead_brands` (lead_id, brand key): normalised so segments are indexed queries, not JSON scans.
- `lead_submissions`: every form submission kept (payload, page, campaign, ip hash, user agent) — preserves history when the same number returns.
- `lead_activities`: status changes, notes, assignments, follow-ups, contacts, link/conversion events, who and when.
- `lead_campaigns`: name, filter definition, product_id (optional), template, created_by, status.
- `lead_messages`: campaign_id, lead_id, channel, provider, template, status (queued/sent/delivered/read/failed), provider_message_id, error, timestamps. Delivery is only ever recorded from the provider's response or webhook.
- Reuses: `users` (link, no duplication), `orders` (conversion through `user_id` or matching normalised phone), `newsletter_subscribers` (untouched; email list stays separate).

## 4. Components

- **Popup:** Alpine component in the layout, shown on the home page only, after about 3 s. Session once, dismissal 7 days, submission suppresses permanently (localStorage, plus a signed cookie so a server decision survives storage clearing). Not shown on admin, login, checkout, or while another form field has focus. Accessible dialog, focus trap, Esc to close, mobile bottom-sheet layout.
- **Endpoint:** `POST /leads` (JSON), Form Request validation, CSRF, throttle per IP and per phone, honeypot field and minimum-fill-time check (spam protection without third-party CAPTCHA).
- **`LeadService`:** upsert by `phone_e164` in a transaction. A repeat submission updates preferences, appends a submission row, and never downgrades or silently re-grants consent (a withdrawn consent stays withdrawn unless the person ticks it again). Links to an existing user by normalised phone only.
- **`LeadSegmentService`:** one query builder for filters (size, brand, category, budget band, gender, status, consent, source, dates), used by lists, exports, counts and campaigns.
- **`LeadMatchingService`:** product → matching leads (size via UK↔EU table, brand, category, gender, budget band containing the price). Shows "N customers match" on the product admin page. Count uses all matches; sending uses only marketing-consented ones, and the screen shows both numbers.
- **Messaging:** `WhatsAppSender` interface with a `ManualWhatsApp` driver (default) and a `MetaCloud` driver (disabled until configured). Campaign send is a queued job per lead, honours opt-out at send time, and throttles.
- **Conversion:** on order placement and on registration, link by user id or normalised phone; record `first_order_id`, `converted_at`, and activity. Revenue is attributed only to leads with such a link.
- **Opt-out:** tokenised public link, plus staff "mark opted out"; opt-out is final until the person re-consents.
- **Permissions:** new `leads` permission (view/edit/assign) for admin and manager; `leads_marketing` (send campaigns, export) for admin and manager only; staff role gets none. Controllers enforce, not just views. Phone numbers are masked for users without `leads`.
- **Admin screens:** Customer Leads (overview cards, table, filters, profile, notes, follow-ups, status, assign, WhatsApp button, history, CSV export), Segments, Campaigns and message log, Customer Demand Insights (date range; interest clearly labelled as not sales; unfulfilled demand = consented leads with no in-stock matching product).

## 5. Stages (each tested and reported; I will stop after each)

1. Migrations, models, `LeadService`, phone/consent rules, popup and public endpoint, tests.
2. Admin Customer Leads: overview, table, profile, status, notes, assignment, follow-ups, export.
3. Segmentation filters and saved segments.
4. Product matching and the product-page count.
5. Campaigns, message log, manual WhatsApp, queue jobs, provider interface (Meta driver off by default), opt-out.
6. Demand insights and conversion tracking and reports.
7. End-to-end journey test, the five documents, implementation report.

## 6. Testing plan

The full 11-step journey from the brief, plus duplicates, invalid numbers, honeypot and rate limit, missing consent, opt-out respected at send time, no sends without consent or without a configured provider, unauthorised access (guest, customer, staff), and exact-number checks on the segment, matching and conversion figures.

## 7. Risks and limits

- Live sends need your own Meta business setup and approved templates; that cannot be built or tested without your credentials, and credentials must not be shared in chat.
- The queue needs the cron/worker you still have pending in 20i.
- Pakistan has no GDPR-style statute applying here today, but the consent log and opt-out are built to a strict standard anyway.
- Lead preferences are stated interest. Reports label them that way and never count them as sales.
