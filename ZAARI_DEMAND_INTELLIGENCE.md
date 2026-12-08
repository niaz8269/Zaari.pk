# ZAARI Demand Intelligence

Admin → **Demand insights** and **Lead conversion**. Purpose: help decide what to buy in the next bulk lot.

## Read this first: interest is not sales

Every figure on the Demand insights screen counts what people **said they want** when they joined. It is not a forecast and not a sales number. The only real sales figure on that screen is the "Sold" column beside brands, drawn from actual orders and labelled as such. A lead preference never counts as a purchase anywhere in the system.

## Demand insights

Date range filter (default: last 90 days; quick buttons for 30 days, 90 days, this year). Each table compares the period with the previous period of equal length.

| Section | Meaning |
|---|---|
| Most requested sizes | Leads per UK size, share of all leads in the period, change vs the previous period |
| Most requested brands | Leads per brand (a lead who likes several brands counts under each); plus units actually sold of that brand in the same period |
| Most requested categories | Leads per category (multi-select, so counts add up to more than the lead total) |
| Popular budgets | Leads per budget band |
| Gender preference | Men / Women / Both |
| New leads per week | Signup volume across the range |
| Unfulfilled demand right now | Live snapshot, not limited by the dates |
| What the numbers say | Plain sentences generated from the tables |

### Unfulfilled demand

For each UK size and each brand: **waiting** leads (not yet customers, not marked Not interested or Inactive) against **units in stock** on the shop today (active products, active variants, stock above zero). Shortfall = waiting − in stock, never below zero. "Other / not sure" sizes and the "Other" brand are left out because they cannot be compared with stock. Pair products count by their own size (UK as is, EU converted, US skipped).

### Trend sentences

A change is mentioned only when the previous and current counts are both at least 3 and the move is at least 20%, so small numbers do not produce dramatic headlines.

Example sentences the system produces: "UK 8 is the most requested size (4 of 8 leads, 50%)", "Nike is the most requested brand (4 leads)", "Interest in Running Shoes (category) is up 33% on the previous period (3 → 4 leads)", "UK 8 has the biggest shortfall: 6 leads are waiting and 2 unit(s) are in stock".

## Lead conversion

Cohort view: leads who signed up in the chosen dates and what they did afterwards (as of today).

**When a sale is credited to a lead** (all must be true):
1. the order is on the lead's linked account, **or** the order's customer phone equals the lead's WhatsApp number;
2. the order was placed after the lead signed up;
3. the order is not cancelled or returned.

Anything weaker is not attributed. A lead is linked to an account only when exactly one account has the same phone number.

Figures: leads, accounts created, contacted, bought, conversion rate, revenue (sum of counted orders' totals, which include shipping), average days from signup to first purchase, and how many sales matched by account vs by phone number. Breakdowns by source, signup campaign, preferred brand and budget band. Brand rows overlap (a lead liking two brands appears in both).

Behaviour over time: if the only counted order is cancelled or returned, the conversion is removed and the lead goes back to Interested; a later valid order converts it again. A lead marked Converted by hand (for example an in-person sale) is left alone.

**Not attributed:** sales to WhatsApp campaigns. A message followed by an order is not reliable evidence; the report credits only signup source/campaign.

## Using it for sourcing

1. Look at **shortfall by size and brand**: those are the pairs people asked for that you do not have.
2. Compare **interest vs sold** per brand: high interest and low sales may mean you lacked stock, price or photos, not demand.
3. Check **budgets**: a concentration in Rs. 5,000–8,000 with stock priced above that explains weak conversion.
4. Check **trend sentences** before a bulk purchase, then confirm with the lot profitability report (Phase 6) which tells you what past lots actually earned.

## Limits

- Lead preferences come from a short form and can be wrong or aspirational.
- Small samples are noisy: under about 30 leads, treat percentages as direction only.
- UK sizes convert to EU through a fixed table; edit it in `config/leads.php` if your suppliers size differently.
