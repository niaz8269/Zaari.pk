<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Pair;
use App\Models\PairSale;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Admin;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What happens to a pair when it is ordered, cancelled, delivered and returned, plus manual reservations.
 * Everything here runs inside the order's own transaction, so a pair and its order can never disagree.
 * The single unit of stock (locked by InventoryService) is what actually prevents two customers buying the same pair.
 */
class PairSaleService
{
    public function __construct(protected PairService $pairs, protected InventoryService $inventory) {}

    public function isPairVariant(?int $variantId): bool
    {
        return $variantId && Pair::where('product_variant_id', $variantId)->exists();
    }

    public function containsPairs(array $variantIds): bool
    {
        $ids = array_values(array_filter($variantIds));

        return $ids !== [] && Pair::whereIn('product_variant_id', $ids)->exists();
    }

    /** @return Collection<int,Pair> pairs bought through this order's lines, row-locked */
    protected function orderPairs(Order $order): Collection
    {
        $ids = $order->items()->whereNotNull('product_variant_id')->pluck('product_variant_id');
        if ($ids->isEmpty()) return collect();

        return Pair::whereIn('product_variant_id', $ids)->orderBy('id')->lockForUpdate()->get();
    }

    /** At placement: the pair stops being available and is held for this order. */
    public function reserveForOrder(Order $order, ?int $userId): void
    {
        foreach ($this->orderPairs($order) as $pair) {
            if ($pair->status === 'reserved' && (int) $pair->reserved_order_id === $order->id) continue;
            if ($pair->status !== 'listed') throw new \DomainException('Sorry, this pair has just been sold or is no longer available.');
            $this->pairs->transition($pair, 'reserved', 'Reserved for order '.$order->number, $userId, true);
            $pair->update(['reserved_order_id' => $order->id, 'reserved_until' => null]);
        }
    }

    /** The order was cancelled: the pair goes back on sale (its stock unit is restored by the order code). */
    public function releaseForOrder(Order $order, ?int $userId): void
    {
        foreach ($this->orderPairs($order) as $pair) {
            if ($pair->status !== 'reserved' || (int) $pair->reserved_order_id !== $order->id) continue;
            $this->pairs->transition($pair, 'listed', 'Order '.$order->number.' cancelled: back on sale', $userId, true);
            $pair->update(['reserved_order_id' => null]);
        }
    }

    /** The order was delivered: the pair is sold, its cost is locked and the sale is frozen in pair_sales. */
    public function markSold(Order $order, ?int $userId): void
    {
        $order->loadMissing('items');
        $pairs = $this->orderPairs($order)->filter(fn ($p) => $p->status === 'reserved' && (int) $p->reserved_order_id === $order->id);
        if ($pairs->isEmpty()) return;
        // the order's coupon discount is shared across ALL its lines in proportion to their value, to the paisa
        $shares = Money::allocate((string) (int) $order->discount, $order->items->mapWithKeys(fn ($i) => [$i->id => (string) max(0, (int) $i->total)])->all() ?: [0 => '1']);

        foreach ($pairs as $pair) {
            $item = $order->items->firstWhere('product_variant_id', $pair->product_variant_id);
            if (! $item || PairSale::where('pair_id', $pair->id)->where('order_item_id', $item->id)->exists()) continue;
            $discount = $shares[$item->id] ?? '0.00';
            $net = Money::sub((string) (int) $item->total, $discount);
            $cost = Money::round($pair->cost_basis);
            $gross = Money::sub($net, $cost);
            PairSale::create([
                'pair_id' => $pair->id, 'order_id' => $order->id, 'order_item_id' => $item->id, 'gross_price' => (int) $item->total,
                'discount_share' => $discount, 'net_revenue' => $net, 'cost_basis' => $cost, 'gross_profit' => $gross, 'contribution_profit' => $gross, 'sold_at' => now(),
            ]);
            $this->pairs->transition($pair, 'sold', 'Sold in order '.$order->number, $userId, true);
            $pair->update(['sold_at' => now(), 'cost_locked_at' => $pair->cost_locked_at ?? now()]);
            if ($pair->product_id) Product::whereKey($pair->product_id)->update(['status' => 'archived']); // sold: no longer shown anywhere
            Admin::log('pair_sold', $pair, sprintf('%s in %s: revenue Rs. %s, cost %s, gross profit %s', $pair->sku, $order->number, number_format((float) $net, 2), Money::format($cost), Money::format($gross)));
        }
    }

    /** The order was returned (status "returned"): every sold pair in it goes back to inspection. */
    public function returnForOrder(Order $order, ?int $userId, string $reason): void
    {
        foreach ($this->orderPairs($order) as $pair) {
            if ($pair->status === 'sold' && (int) $pair->reserved_order_id === $order->id) $this->returnPair($pair, $reason, $userId);
        }
    }

    /**
     * A sold pair came back. It is NOT put back on sale: it returns to inspection, its sale is marked reversed (and kept),
     * and its stock is not restored, so it cannot be bought again until someone has inspected it and published it.
     */
    public function returnPair(Pair $pair, string $reason, ?int $userId): void
    {
        DB::transaction(function () use ($pair, $reason, $userId) {
            $pair = Pair::whereKey($pair->id)->lockForUpdate()->firstOrFail();
            if ($pair->status !== 'sold') return;
            $this->pairs->transition($pair, 'awaiting_inspection', $reason, $userId, true);
            PairSale::where('pair_id', $pair->id)->whereNull('reversed_at')->update(['reversed_at' => now(), 'reversed_reason' => mb_substr($reason, 0, 255)]);
            $pair->update(['sold_at' => null]); // cost stays locked: the lot's costs do not reopen
            if ($pair->product_id) Product::whereKey($pair->product_id)->update(['status' => 'draft']);
            if ($pair->product_variant_id) ProductVariant::whereKey($pair->product_variant_id)->update(['is_active' => false]);
            Admin::log('pair_returned', $pair, $pair->sku.': '.$reason);
        });
    }

    // ---------------- manual reservations ----------------

    /** Hold a pair for a customer (for example one who messaged on WhatsApp). A listed pair has its stock unit taken. */
    public function manualReserve(Pair $pair, ?string $note, ?Carbon $until, ?int $userId): Pair
    {
        return DB::transaction(function () use ($pair, $note, $until, $userId) {
            $pair = Pair::whereKey($pair->id)->lockForUpdate()->firstOrFail();
            if (! in_array($pair->status, ['sellable', 'listed'], true)) throw ValidationException::withMessages(['reserve' => $pair->sku.': only a sellable or listed pair can be reserved (it is '.str_replace('_', ' ', $pair->status).').']);
            if ($until && ($until->isPast() || $until->gt(now()->addDays(90)))) throw ValidationException::withMessages(['reserve' => 'The hold must end in the future and within 90 days.']);

            if ($pair->status === 'listed') {
                $variant = ProductVariant::whereKey($pair->product_variant_id)->lockForUpdate()->firstOrFail();
                if ($variant->stock < 1) throw ValidationException::withMessages(['reserve' => $pair->sku.': a customer is ordering this pair right now.']);
                $this->inventory->adjust($variant->id, -1, 'reservation', $pair->sku, $userId, $note);
            }
            $pair = $this->pairs->transition($pair, 'reserved', 'Reserved'.($note ? ': '.$note : ''), $userId, true);
            $pair->update(['reserved_until' => $until, 'reserved_order_id' => null]);
            Admin::log('pair_reserved', $pair, $pair->sku.($until ? ' until '.$until->format('d M H:i') : '').($note ? ' ('.$note.')' : ''));

            return $pair;
        });
    }

    public function releaseManual(Pair $pair, ?int $userId, ?string $note = null): Pair
    {
        return DB::transaction(function () use ($pair, $userId, $note) {
            $pair = Pair::whereKey($pair->id)->lockForUpdate()->firstOrFail();
            if ($pair->status !== 'reserved' || $pair->reserved_order_id) throw ValidationException::withMessages(['reserve' => $pair->sku.': only a manual reservation can be released here (a pair reserved by an order is released by cancelling the order).']);
            $variant = $pair->product_variant_id ? ProductVariant::whereKey($pair->product_variant_id)->lockForUpdate()->first() : null;
            $wasListed = $variant && $variant->is_active && Product::whereKey($pair->product_id)->where('status', 'active')->exists();
            if ($wasListed) $this->inventory->adjust($variant->id, 1, 'reservation_release', $pair->sku, $userId, $note);
            $pair = $this->pairs->transition($pair, $wasListed ? 'listed' : 'sellable', $note ?: 'Reservation released', $userId, true);
            $pair->update(['reserved_until' => null]);
            Admin::log('pair_reservation_released', $pair, $pair->sku.($note ? ' ('.$note.')' : ''));

            return $pair;
        });
    }

    /** Scheduled: release manual reservations whose time is up. @return int how many */
    public function expireReservations(): int
    {
        $n = 0;
        foreach (Pair::where('status', 'reserved')->whereNull('reserved_order_id')->whereNotNull('reserved_until')->where('reserved_until', '<', now())->pluck('id') as $id) {
            try { $this->releaseManual(Pair::find($id), null, 'Reservation expired'); $n++; } catch (ValidationException) {}
        }

        return $n;
    }

    // ---------------- selling expenses ----------------

    /** Packaging, payment fees and other selling costs are tracked on the sale, separate from the pair's cost basis. */
    public function recordExpenses(PairSale $sale, array $expenses, ?int $userId): PairSale
    {
        return DB::transaction(function () use ($sale, $expenses, $userId) {
            $sale = PairSale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if ($sale->reversed_at) throw ValidationException::withMessages(['expenses' => 'That sale was reversed by a return.']);
            $new = [];
            foreach (['packaging_cost', 'payment_fee', 'other_expense'] as $k) {
                $raw = str_replace([',', ' '], '', (string) ($expenses[$k] ?? '0'));
                if ($raw === '') $raw = '0';
                if (! preg_match('/^\d{1,10}(\.\d{1,2})?$/', $raw)) throw ValidationException::withMessages([$k => 'Enter a valid amount (zero or more, two decimals at most).']);
                $new[$k] = Money::round($raw);
            }
            $contribution = Money::sub($sale->gross_profit, Money::add($new['packaging_cost'], $new['payment_fee'], $new['other_expense']));
            $old = $sale->only(['packaging_cost', 'payment_fee', 'other_expense']);
            $sale->update($new + ['contribution_profit' => $contribution]);
            Admin::log('pair_sale_expenses', $sale->pair, sprintf('%s: packaging %s→%s, fee %s→%s, other %s→%s', $sale->pair->sku, $old['packaging_cost'], $new['packaging_cost'], $old['payment_fee'], $new['payment_fee'], $old['other_expense'], $new['other_expense']));

            return $sale;
        });
    }
}
