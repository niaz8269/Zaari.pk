# ZAARI Bulk Procurement and Pair-Level Inventory — Status

Status: built, tested locally, committed locally (not pushed, not deployed).
Design record: `ZAARI_PROCUREMENT_PLAN.md`.

## What was built

| Stage | Delivered | Commit |
|---|---|---|
| 1 Purchases | Suppliers, bulk purchases (lot number, bales, expected pairs, USD/other currency + exchange rate, transport, customs, other costs, landed cost in PKR, payment status derived from amounts, invoice/document uploads) | 9a868fd |
| 2 Receiving and sorting | Per-bale counts, discrepancy (note required), workflow statuses, status machine, history | 7ba00a6 |
| 3 Individual pairs | Unique SKU `ZP-{LOT}-{0001}`, unknown brand/model allowed, photos (max 12), grade, defects, notes, inspection, bulk edit | 0bd19bf |
| 4 Cost allocation | Equal / weighted-by-value / manual; preview before saving; append-only cost ledger; pair-specific cleaning/repair costs | 3bf8a23 |
| 5 Storefront | Publish approved pairs, one pair = one product + one variant (stock 1), reservation, sale, cancellation, return | f2efaf0 |
| 6 Reports | Lot profitability, suppliers, inventory, bales, sales ledger, CSV exports | 3fe654e |
| 7 End to end | Full-lifecycle test, concurrency test, this document | (this commit) |

## Business rules

- Pair cost basis = allocated acquisition cost + pair-specific processing costs (cleaning, repair, other).
- Allocation always sums exactly to the lot landed cost (largest-remainder split to the paisa). Rejected pairs carry nothing.
- Unsellable pairs keep their own share, visible as a write-off. They are only moved to other pairs if the admin ticks "exclude unsellable", and the run records it.
- A re-run supersedes the old run; old lines are voided, never deleted. Allocation freezes when any pair is reserved or sold.
- Sale net revenue = price − that line's share of the order discount. Shipping and COD fees are not revenue.
- Gross profit = net revenue − cost basis. Contribution profit = gross profit − packaging − payment fee − other selling expense.
- A sale is frozen (cost snapshot) at delivery. Later cost corrections never change it; they are flagged.
- A returned pair goes to inspection, never straight back to stock. The original sale is reversed and excluded from revenue.
- The cart does not hold stock. Checkout takes a row lock, so one pair can only be sold once. Unpaid reservations expire (`zaari:release-reservations`, every 15 minutes).

## Roles

- `procurement` (admin, manager): everything including money.
- `sorting` (admin, manager, staff): receiving, sorting, inspection, photos. No cost or price fields, enforced in the controllers.

## Test results (local)

- Full suite: all passing (see final run in the stage report).
- Stage 7 end-to-end test: purchase in USD, receiving with a missing pair, 11 pairs registered, sorting/inspection, cleaning and repair costs, weighted allocation, publishing, coupon order, customer cancellation, delivery, return, re-inspection, resale, selling expenses, then every report figure reconciled against raw database sums.
- Concurrency: 6 processes tried to take the last unit of one variant at the same instant on MariaDB: 1 won, 5 refused, stock 0, one movement recorded. Test data restored afterwards.

## Limitations

- No `pair_sales` link on the legacy admin order page yet.
- Cart does not reserve stock; a one-pair order is deducted at placement.
- Purchase price is in the supplier currency and expenses in PKR; exchange rate is entered by hand.
- Selling expenses (packaging, payment fees) are entered by staff, not derived.
- Storefront prices and orders are whole rupees.
- Admin screens were covered by feature tests, not yet by a visual browser pass.

## Before going live

1. Back up the live database (the deploy runs 5 additive migrations).
2. Deploy, run `migrate --force`, rebuild caches, run `npm run build` assets.
3. Add the cron `schedule:run` so reservations expire.
4. Enter a first real lot and walk it through with real figures.
