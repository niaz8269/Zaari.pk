# ZAARI Marketing Automation (new-arrival WhatsApp campaigns)

## What exists

1. **Matching:** for any product, the system finds leads who would want it. The product admin page shows "N customers match this product" and links to the list.
2. **Campaigns:** an admin turns that match into a campaign. Admin → **Campaigns**, or the "Start a campaign" button on the matching-customers page.
3. **Message log:** every campaign message is a row with a status and, where WhatsApp supports it, delivery state.

## Who is matched

A lead matches a product when their UK size equals an in-stock size (UK↔EU table in `config/leads.php`; pairs sized in UK are used as is; US sizes are never guessed) **and** nothing they stated contradicts the product: gender, budget band (using the sale price when there is one), brand, category. A field the lead left blank, or "No preference" / "Any Interesting Finds", never blocks a match. Unrecognised brands or categories match only leads who did not ask for a specific brand or category. Leads marked Not interested or Inactive are never matched. The product's category is read from its main category and its parents.

## Who is messaged (consent)

Only leads who **agreed to marketing and have not opted out**. Checked three times: when the draft is created (counts), at launch (message rows are created only for them) and again immediately before each message is sent or marked sent. Everyone else who matches is shown in the count but cannot be messaged in a campaign; they can only be contacted by hand about their own enquiry.

## Two modes

| | Manual (default) | Automatic (Meta WhatsApp Cloud API) |
|---|---|---|
| Needs | nothing | Meta business account, approved template, credentials in `.env`, a queue worker |
| What the system does | prepares one message per consented lead | queues one job per lead, sends a few seconds apart with retries |
| Staff action | open each chat ("Open WhatsApp" with the text prefilled), then "Mark sent" or "Skip" | none |
| Recorded as | "Sent by hand" | "Sent" (accepted by WhatsApp), then delivered/read from WhatsApp's reports |

Nothing is ever recorded as delivered by assumption. If the API is not fully configured the campaign page says exactly which setting is missing and the campaign runs in manual mode.

## Enabling automatic sending (your side)

Set in the server `.env` (never in chat, never in git):

```
WHATSAPP_PROVIDER=meta
WHATSAPP_TOKEN=...                  # permanent access token
WHATSAPP_PHONE_NUMBER_ID=...
WHATSAPP_APP_SECRET=...             # used to verify webhook signatures
WHATSAPP_VERIFY_TOKEN=...           # any random string, entered at Meta when subscribing the webhook
WHATSAPP_TEMPLATE_NEW_ARRIVAL=...   # name of your approved template
WHATSAPP_TEMPLATE_LANGUAGE=en
WHATSAPP_DAILY_CAP=200              # optional safety limit
```

Template body (category: Marketing), variables in order: `{{1}}` first name, `{{2}}` product, `{{3}}` price, `{{4}}` link. Suggested wording, which must include the opt-out line:

> Hi {{1}}, a pair you may like just arrived at ZAARI: {{2}} (Rs. {{3}}). View it here: {{4}}  Reply STOP to opt out.

Webhook URL to give Meta: `https://zaari.pk/webhooks/whatsapp` (subscribe to message and message-status events). Also required: a working queue. Set `QUEUE_CONNECTION=database` and add the one cron entry `* * * * * php /path/to/artisan schedule:run` in 20i (Scheduled Tasks). The scheduler (`routes/console.php`) then runs `queue:work --stop-when-empty` every minute whenever the queue is not `sync`. With the queue on `sync`, automatic campaigns are refused.

## Safeguards

- Draft sends nothing; launching needs an explicit confirmation tick.
- Daily cap and per-message spacing; campaigns refuse to start if over the cap.
- Cancelling a campaign skips every unsent message.
- At send time a message is skipped (with the reason logged) if the customer opted out, the campaign was cancelled, or the product is no longer active or in stock.
- Provider errors are stored verbatim; temporary errors retry up to three times, permanent ones fail immediately.
- Delivery statuses only move forward (sent → delivered → read). A late "delivered" cannot undo "read"; a failure cannot undo a delivery.
- Customers who reply STOP (or unsubscribe / opt out / cancel) are opted out immediately and their pending messages are skipped.
- Webhook requests without a valid signature are rejected.

## Opt-out and consent history

Opt-out channels: the public link `/whatsapp-optout/{token}`, replying STOP, or staff action. Consent text and version are recorded when given (`config/leads.php`: `consent_version`). If you change the wording, change the version so old consents stay traceable.

## Message history

Per customer: lead profile → "Campaign messages". Per campaign: campaign page (counts waiting / sent / delivered / read / failed / skipped, then the full table).

## Not built

- Automatic delivery has been tested against simulated Meta responses only. It needs your real account to be proven end to end.
- No inbound conversation inbox beyond reading STOP replies.
- No scheduled (future-dated) campaigns and no A/B testing.
