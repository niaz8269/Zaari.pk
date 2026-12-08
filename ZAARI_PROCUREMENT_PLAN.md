# ZAARI Phase 6: Bulk Procurement and Pair-Level Inventory: Audit and Plan

Date: 2026-12-08. This is the plan that the build follows, stage by stage. Each stage is tested before the next starts; results are recorded in `ZAARI_PROCUREMENT_STATUS.md`.

## 1. Audit of what already exists (and will be reused)

| Area | What exists | Decision |
|---|---|---|
| Framework | Laravel 13.45, PHP 8.3, MariaDB/InnoDB, Blade + Alpine, no third-party runtime packages; BCMath available on both the local and live PHP | Use BCMath for money. No new packages |
| Catalogue | `products` + `product_variants` (size/colour as option values) + `product_images`; storefront, search, filters, cart, checkout, wishlist all driven by these | **Reuse**: a published pair becomes one product with one variant of stock 1 |
| Stock | `InventoryService::adjust()` locks the variant row, refuses negative stock, writes `inventory_movements`; database `CHECK (stock >= 0)` | **Reuse**: this is what prevents two customers buying the same pair |
| Orders | Transactional placement, price snapshot on `order_items`, status machine with history, stock deduct on placement and restore on cancel, events, refunds as payment rows | **Hook into** the deduct, restore and delivered points (inside the same transaction) |
| Returns | `ReturnService` restocks returned items | **Change for pairs**: a returned pair is not auto-restocked; it goes back to inspection |
| Admin | Custom Blade admin, permission keys per role in `config/zaari.php`, generic CRUD (`config/admin_resources.php`), activity log (`Admin::log`), CSV export patterns | Add a `procurement` permission (finance) and a `sorting` permission (floor work); reuse the generic CRUD for suppliers |
| Tests | 88 passing tests (SQLite, array cache) | Add tests per stage |
| Money | Storefront prices and orders are whole rupees (integer) | Keep. Procurement and cost use `DECIMAL(14,2)` via BCMath, in paisa-exact arithmetic |

Nothing existing is rebuilt. The storefront, cart and checkout are not touched except for three small hooks in `OrderService` and one in `ReturnService`.

## 2. Core design decisions

1. **Pairs are their own domain; the storefront item is derived.** A `pairs` row is the source of truth (SKU, lot, brand, model, size, grade, defects, photos, costs, status). When an approved pair is published, the system creates (or updates) one `products` row and one `product_variants` row (stock 1, SKU equals the pair SKU) and copies the pair's photos to `product_images`. From then on cart, checkout, search and stock locking work with no new storefront code.
2. **Every pair has its own SKU and record**, even if several pairs are the same model: `ZP-{LOT}-{0001}` (unique). Brand and model may be empty ("Unbranded").
3. **Costs are a ledger, not a field.** Each cost is an append-only entry (`pair_cost_entries`: acquisition, cleaning, repair, other, adjustment) with who, when and why. A pair's cost basis is the sum of its non-voided entries. Entries are never edited or deleted; a correction is a new entry or a void with a reason.
4. **Money is exact.** `DECIMAL(14,2)` columns, BCMath, and allocation by the largest-remainder method in paisa so shares always add up to the landed cost to the paisa. No floats anywhere in cost code.
5. **History is frozen at sale.** When an order is delivered a `pair_sales` row stores the revenue, discount share, the cost basis at that moment and the selling expenses. Later changes to cost cannot rewrite it; a post-sale correction is a flagged `adjustment` entry that reports show separately.
6. **Unsellable cost is never hidden.** Allocation runs over every accepted (not rejected) pair, so an unsellable pair carries its own share, visible as a write-off in lot profitability. Redistribution to sellable pairs happens only if an admin re-runs allocation with "exclude unsellable" ticked, and the run records exactly how much was moved.
7. **No overselling by construction.** The existing locked stock adjustment is the gate; the pair row is locked as well when its status changes, and the order hook runs inside the order transaction.

## 3. Data model (new tables, all additive)

| Table | Purpose | Key columns |
|---|---|---|
| `suppliers` | Who we buy from | name, contact, phone, email, country, city, notes, is_active |
| `purchases` | A bulk lot | lot_number (unique), supplier_id, purchase_date, status, currency, exchange_rate (decimal 14,6), purchase_price (in currency), transport/customs/other costs (PKR), landed_cost_pkr, payment_status, amount_paid_pkr, bales_expected, pairs_expected, notes, created_by |
| `purchase_documents` | Invoice and supporting files (private disk) | purchase_id, type, path, original_name, uploaded_by |
| `bales` | Bales inside a purchase | purchase_id, code (unique), pairs_expected, pairs_received, status, received_at, discrepancy_note |
| `pairs` | One physical pair | sku (unique), purchase_id, bale_id, brand, model, shoe_type, size, size_system, colour, grade, defects, inspection_notes, estimated_value, selling_price (int PKR), status, cached cost totals, product_id, product_variant_id, reserved_until, cost_locked_at, timestamps |
| `pair_photos` | Real photographs | pair_id, path (public disk), position, is_primary, caption |
| `pair_cost_entries` | Append-only cost ledger | pair_id, kind, amount (signed decimal), reason, allocation_run_id, voided_at, voided_reason, post_sale, user_id |
| `allocation_runs` | Each allocation of a lot's cost | purchase_id, method, total_allocated, pairs_count, excluded_unsellable, moved_writeoff, superseded_at, user_id |
| `pair_status_histories` | Every status change | pair_id, from, to, note, user_id |
| `pair_sales` | Frozen sale record | pair_id, order_id, order_item_id, gross_price, discount_share, net_revenue, cost_basis, packaging_cost, payment_fee, other_expense, gross_profit, contribution_profit, sold_at, reversed_at |

Foreign keys with explicit delete rules, indexes on every filter used by the admin lists, `CHECK` constraints for non-negative amounts, and a unique SKU. Existing tables are not altered.

## 4. Pair status workflow

Requested statuses, plus three commercial states:

`received` → `awaiting_sorting` → `awaiting_inspection` → `sellable` / `requires_cleaning` / `requires_repair` / `unsellable` / `rejected`, then `listed` (published), `reserved`, `sold`.

Allowed moves are enforced in one place (`PairService`): for example `sellable → listed`, `listed → reserved/sold/sellable`, `sold → awaiting_inspection` (a return), `requires_cleaning → awaiting_inspection/sellable/unsellable`. Every change is recorded with user, time and note.

Receiving counts are kept at bale level (expected vs received, with the discrepancy and a note). Pair records are created when bales are opened: "register N pairs" creates N blank pairs in `received` status with their SKUs, which staff then identify, photograph and inspect.

## 5. Allocation rules

| Method | Rule |
|---|---|
| Equal | landed cost divided over all accepted pairs; remainder paisa given to the first pairs |
| Weighted | proportional to each pair's estimated resale value; every accepted pair must have an estimate |
| Manual | admin enters each amount; the total must equal the landed cost exactly |

Landed cost = purchase price × exchange rate + transport + customs + other. A lot can be re-allocated until its first reservation or sale; each run supersedes the previous one (old entries are voided, not deleted). After that the lot is locked.

`Pair cost basis = allocated acquisition cost + pair-specific processing costs (cleaning, repair, other)`.
`Gross profit = net selling revenue − pair cost basis`.
`Contribution profit = gross profit − packaging − payment fees − other selling expenses` (these are tracked separately on the sale).

## 6. Storefront and order integration

| Event | What happens |
|---|---|
| Publish a `sellable` pair with a price, at least one photo and a completed allocation | product + variant (stock 1) created, status `listed` |
| Unpublish | product set to draft, variant inactive, pair back to `sellable`; refused while reserved or sold |
| Customer places an order | the existing locked stock deduction takes the single unit; the pair becomes `reserved` for that order (same transaction) |
| Order cancelled | stock restored by the existing code; the pair returns to `listed` |
| Order delivered | the pair becomes `sold`, cost locked, `pair_sales` row written with the frozen cost |
| Order returned or return completed | the sale is marked reversed; the pair goes to `awaiting_inspection` (never auto-relisted); stock is not restocked automatically |
| Manual reservation by staff | pair `reserved` with an expiry; a scheduled task releases expired ones |

The cart does not hold stock (unchanged): two customers can have the same pair in their carts, and whoever completes checkout first gets it; the other sees the existing "sold out" message.

## 7. Admin and permissions

New menu group "Procurement": Bulk purchases, Suppliers, Bales, Receiving, Sorting, Inspection, Individual pairs, Cost allocation, Inventory (pair stock and value), Lot profitability, Reports. Filters, search, bulk status change, bulk price set, publish/unpublish and CSV export where useful.

Permissions: `procurement` (money: purchases, costs, allocation, reports) for admin and manager; `sorting` (receiving, sorting, inspection, photos) for admin, manager and staff. Staff never see cost figures. Every financial action writes the audit log.

## 8. Stages and tests

| Stage | Deliverable | Gate |
|---|---|---|
| 1 | Suppliers, purchases (landed cost, currency, payment status), bales, documents | Tests: exact landed-cost maths, validation, permissions, document upload |
| 2 | Receiving, discrepancies, status workflow | Tests: bale counts, discrepancy, state machine |
| 3 | Pair records, SKUs, photos, inspection, bulk operations | Tests: unique SKUs, same-model pairs independent, photos, filters |
| 4 | Cost ledger and the three allocation methods, write-offs, locking | Tests: allocations sum to the paisa, unsellable stays visible, history preserved |
| 5 | Storefront publish and order hooks | Tests: publish gating, double-sale prevention, cancel, deliver, return |
| 6 | Analytics, lot profitability, reports, exports | Tests: figures equal hand-calculated values |
| 7 | Full lot test from purchase to profit; documentation | End-to-end test and status report |

## 9. Assumptions I made (change any of them by telling me)

1. Purchase price is entered in the supplier currency; transport, customs and other expenses in PKR.
2. Condition grades: A like new, B good, C fair, D worn (sold only with a clear note).
3. Rejected pairs (refused goods) are excluded from allocation and shown explicitly; any supplier credit is entered as a negative "other" cost on the purchase.
4. Selling price is in whole rupees, because the storefront and orders use whole rupees.
5. One pair equals one storefront product (one-of-one). No grouping of identical models.
6. Selling-expense figures (packaging, payment fees) are entered by staff on the sale; the system does not guess them.
