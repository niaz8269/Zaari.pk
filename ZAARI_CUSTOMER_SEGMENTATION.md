# ZAARI Customer Segmentation

## Where to find it

Admin → **Lead segments**, and the filter bar on **Customer leads**.

## Ready-made segments (live counts)

| Group | Segments |
|---|---|
| By shoe size | UK 6, 7, 8, 9, 10 customers, and "Other sizes" (UK 3, 4, 5, 11, 12, 13 and "Other / not sure") |
| By brand | Enthusiasts of each brand in the form (Nike, Adidas, Puma, New Balance, Reebok, Asics, Converse, Vans, Skechers, Under Armour) and "Other brand preferences" |
| By budget | Budget shoppers (under Rs. 3,000 and Rs. 3,000–5,000), Mid-range (Rs. 5,000–8,000 and 8,000–12,000), Premium (Rs. 12,000+), Flexible |
| By category | One segment per category, including sneaker, running, sports and casual buyers |
| By gender | Men, Women (both include people who chose "Both"), Both |

Click any row to open the matching leads. Counts exclude deleted leads.

## Combining filters

The builder combines sizes, brands, categories, budget bands, gender and marketing consent. Rules:

- Within one group any choice matches (Nike **or** Adidas).
- Different groups must all match (Nike or Adidas **and** UK 8 **and** Rs. 5,000–8,000).
- The result shows total matches and how many of them agreed to WhatsApp marketing.

Example from the brief (Nike, UK 8, Rs. 5,000–8,000) is covered by an automated test with a hand-counted lead set.

The Customer leads table additionally filters by status, assigned staff, source, campaign, registration dates, follow-up due and whether the lead is linked to an account.

## Saved segments

Name and save any combination. Only the filter definition is stored; membership is recalculated every time, so new leads join automatically and edits move people in or out. Deleting a segment never touches the leads. Names are unique; an empty filter cannot be saved; unknown filter keys are discarded.

## Rules worth knowing

- "Both" counts as men's and women's interest (stated in the labels).
- Budget bands overlap at their edges: Rs. 5,000 belongs to both Rs. 3,000–5,000 and Rs. 5,000–8,000.
- Segments describe stated interest. They are not purchase history.
- Segments and the product matcher are separate: segments are for exploring; the matcher decides who is told about a specific product (see `ZAARI_MARKETING_AUTOMATION.md`).
