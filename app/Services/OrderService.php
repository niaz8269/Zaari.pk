<?php

namespace App\Services;

use App\Models\Address;
use App\Models\AdminActivityLog;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Support\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderService
{
    public function __construct(
        protected InventoryService $inventory,
        protected CartService $carts,
        protected ShippingService $shipping,
    ) {}

    /**
     * Place an order from the current cart.
     * $data: customer_name, email?, phone, ship_name?, ship_phone?, ship_province, ship_city, ship_address,
     *        ship_postal_code?, payment_method, customer_note?, save_address?, marketing_consent?
     */
    public function place(array $data, ?int $userId): Order
    {
        // The same checkout form submitted twice (double tap, retry) returns the first order instead of making another.
        if (! empty($data['idempotency_key']) && ($dup = Order::where('idempotency_key', $data['idempotency_key'])->first())) return $dup;

        $summary = $this->carts->summary($data['ship_province'], $data['ship_city'], $data['payment_method']);
        if (! $summary['lines']) throw new \DomainException('Your cart is empty.');
        if ($summary['has_problems']) throw new \DomainException('Some items in your bag are no longer available in the quantity selected. Please review your bag.');
        if ($summary['coupon_error']) throw new \DomainException($summary['coupon_error']);

        $methods = config('zaari.payment_methods');
        if (! isset($methods[$data['payment_method']]) || ! Setting::get($data['payment_method'].'_enabled', 0)) {
            throw new \DomainException('That payment method is not available.');
        }
        $pairSales = app(PairSaleService::class);
        // One-of-one pairs are taken at placement whatever the stock setting says: otherwise two customers could both order the same pair.
        $deductNow = Setting::get('stock_deduct_on', 'placement') === 'placement' || $pairSales->containsPairs(array_column($summary['lines'], 'variant_id'));

        try {
        $order = DB::transaction(function () use ($data, $summary, $userId, $deductNow, $pairSales) {
            $order = Order::create([
                'number' => Order::nextNumber(),
                'user_id' => $userId,
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'],
                'customer_name' => $data['customer_name'],
                'ship_name' => $data['ship_name'] ?? $data['customer_name'],
                'ship_phone' => $data['ship_phone'] ?? $data['phone'],
                'ship_province' => $data['ship_province'],
                'ship_city' => $data['ship_city'],
                'ship_address' => $data['ship_address'],
                'ship_postal_code' => $data['ship_postal_code'] ?? null,
                'subtotal' => $summary['subtotal'],
                'discount' => $summary['discount'],
                'shipping' => $summary['shipping'],
                'cod_fee' => $summary['cod_fee'],
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'total' => $summary['total'],
                'coupon_code' => $summary['coupon'],
                'payment_method' => $data['payment_method'],
                'payment_status' => $data['payment_method'] === 'bank_transfer' ? 'awaiting_verification' : 'pending',
                'status' => 'pending',
                'customer_note' => $data['customer_note'] ?? null,
                'stock_deducted' => false,
                'tracking_token' => Str::random(32),
                'placed_at' => now(),
                'source' => collect($summary['lines'])->contains(fn ($l) => ($l['source'] ?? null) === 'showroom') ? 'showroom' : null,   // an order with any line started in the virtual store
            ]);

            foreach ($summary['lines'] as $l) {
                $order->items()->create([
                    'product_id' => $l['product_id'],
                    'product_variant_id' => $l['variant_id'],
                    'name' => $l['name'],
                    'sku' => $l['sku'],
                    'size' => $l['size'],
                    'color' => $l['color'],
                    'options' => $l['options'],
                    'image' => $l['image'],
                    'unit_price' => $l['unit'],
                    'original_price' => $l['original'],
                    'quantity' => $l['qty'],
                    'total' => $l['total'],
                    'source' => $l['source'] ?? null,
                ]);
            }

            if ($deductNow) $this->deductStock($order, $userId);
            $pairSales->reserveForOrder($order, $userId); // inside the order transaction: pair and order stay consistent

            if ($summary['coupon']) {
                $coupon = Coupon::where('code', $summary['coupon'])->lockForUpdate()->first();
                if ($coupon) {
                    // re-check under the row lock so a limited coupon cannot be over-used by simultaneous orders
                    if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
                        throw new \DomainException('This coupon has just reached its usage limit. Please remove it and try again.');
                    }
                    $coupon->increment('used_count');
                    CouponRedemption::create(['coupon_id' => $coupon->id, 'order_id' => $order->id, 'user_id' => $userId, 'phone' => $data['phone']]);
                }
            }

            Payment::create([
                'order_id' => $order->id,
                'method' => $data['payment_method'],
                'amount' => $summary['total'],
                'status' => $data['payment_method'] === 'bank_transfer' ? 'awaiting_verification' : 'pending',
            ]);

            OrderStatusHistory::create(['order_id' => $order->id, 'status' => 'pending', 'note' => 'Order placed', 'user_id' => $userId]);

            return $order;
        });
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            if (! empty($data['idempotency_key']) && ($dup = Order::where('idempotency_key', $data['idempotency_key'])->first())) return $dup;
            throw $e;
        }

        $this->carts->clear();
        Admin::log('order_placed', $order, $order->number);
        try {
            \App\Events\OrderPlaced::dispatch($order);
            app(\App\Services\LeadConversionService::class)->forOrder($order);
            if (! empty($data['save_address']) && $userId) $this->saveAddress($data, $userId);
            if (! empty($data['marketing_consent'])) {
                if ($userId) \App\Models\User::whereKey($userId)->update(['marketing_consent' => true]);
                if ($order->email) {
                    $sub = \App\Models\NewsletterSubscriber::firstOrNew(['email' => strtolower($order->email)]);
                    $sub->fill(['source' => 'checkout', 'email_consent' => true, 'unsubscribed_at' => null]);
                    $sub->token ??= Str::random(32);
                    $sub->save();
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $order;
    }

    protected function saveAddress(array $data, int $userId): void
    {
        $exists = Address::where('user_id', $userId)->where('address', $data['ship_address'])->where('city', $data['ship_city'])->exists();
        if ($exists) return;
        Address::create([
            'user_id' => $userId,
            'label' => 'Home',
            'name' => $data['ship_name'] ?? $data['customer_name'],
            'phone' => $data['ship_phone'] ?? $data['phone'],
            'province' => $data['ship_province'],
            'city' => $data['ship_city'],
            'address' => $data['ship_address'],
            'postal_code' => $data['ship_postal_code'] ?? null,
            'is_default' => ! Address::where('user_id', $userId)->exists(),
        ]);
    }

    public function deductStock(Order $order, ?int $userId = null): void
    {
        if ($order->stock_deducted) return;
        foreach ($order->items as $item) {
            if ($item->product_variant_id) {
                $this->inventory->adjust($item->product_variant_id, -$item->quantity, 'sale', $order->number, $userId);
                $item->product?->increment('sold_count', $item->quantity);
            }
        }
        $order->stock_deducted = true;
        $order->save();
    }

    public function restoreStock(Order $order, ?int $userId = null, string $type = 'cancel_restore'): void
    {
        if (! $order->stock_deducted) return;
        $pairSales = app(PairSaleService::class);
        foreach ($order->items as $item) {
            // A returned pair goes to inspection (PairSaleService), never straight back into stock.
            if ($type === 'return_restock' && $pairSales->isPairVariant($item->product_variant_id)) continue;
            if ($item->product_variant_id && ProductVariant::whereKey($item->product_variant_id)->exists()) {
                $this->inventory->adjust($item->product_variant_id, $item->quantity, $type, $order->number, $userId, 'Order '.$order->status);
                $item->product?->decrement('sold_count', min($item->quantity, (int) $item->product->sold_count));
            }
        }
        $order->stock_deducted = false;
        $order->save();
    }

    /** Admin status transition with stock side effects. */
    public function changeStatus(Order $order, string $status, ?int $userId = null, ?string $note = null): Order
    {
        if ($order->status === $status) return $order;

        $from = $order->status;
        $changed = $this->applyStatus($order, $status, $userId, $note);
        try {
            \App\Events\OrderStatusChanged::dispatch($changed, $from, $changed->status);
            app(\App\Services\LeadConversionService::class)->forOrder($changed);
        } catch (\Throwable $e) {
            report($e); // a failing listener must never undo or block the status change
        }

        return $changed;
    }

    /**
     * Customer cancellation: a pending order is cancelled at once; a confirmed/processing order becomes a request
     * that staff approve or decline (it may already be packed). Shipped or later orders go through returns.
     */
    public function cancelOrRequest(Order $order, ?int $userId, ?string $reason = null): string
    {
        if ($order->status === 'pending') {
            $this->changeStatus($order, 'cancelled', $userId, 'Cancelled by customer'.($reason ? ': '.$reason : ''));

            return 'cancelled';
        }
        if (in_array($order->status, ['confirmed', 'processing'], true)) {
            if ($order->cancel_requested_at) throw new \DomainException('You have already asked us to cancel this order. We will reply shortly.');
            $order->update(['cancel_requested_at' => now(), 'cancel_reason' => $reason]);
            OrderStatusHistory::create(['order_id' => $order->id, 'status' => $order->status, 'note' => 'Customer requested cancellation'.($reason ? ': '.$reason : ''), 'user_id' => $userId]);
            Admin::log('cancel_requested', $order, $order->number);

            return 'requested';
        }
        throw new \DomainException('This order can no longer be cancelled. If you need to send it back, start a return from your order page.');
    }

    public function declineCancellation(Order $order, ?int $userId, ?string $note = null): void
    {
        $order->update(['cancel_requested_at' => null, 'cancel_reason' => null]);
        OrderStatusHistory::create(['order_id' => $order->id, 'status' => $order->status, 'note' => 'Cancellation request declined'.($note ? ': '.$note : ''), 'user_id' => $userId]);
        Admin::log('cancel_declined', $order, $order->number);
    }

    protected function applyStatus(Order $order, string $status, ?int $userId, ?string $note): Order
    {
        return DB::transaction(function () use ($order, $status, $userId, $note) {
            $order = Order::whereKey($order->id)->lockForUpdate()->with('items')->firstOrFail();
            $allowed = [
                'pending' => ['confirmed', 'cancelled'],
                'confirmed' => ['processing', 'shipped', 'cancelled'],
                'processing' => ['shipped', 'cancelled'],
                'shipped' => ['delivered', 'returned'],
                'delivered' => ['returned'],
                'cancelled' => [],
                'returned' => [],
            ];
            if (! in_array($status, $allowed[$order->status] ?? [], true)) {
                throw new \DomainException("Cannot move order from {$order->status} to {$status}.");
            }

            $stockOn = Setting::get('stock_deduct_on', 'placement');
            if ($status === 'confirmed' && ! $order->stock_deducted) $this->deductStock($order, $userId);
            if (in_array($status, ['cancelled', 'returned'], true)) $this->restoreStock($order, $userId, $status === 'cancelled' ? 'cancel_restore' : 'return_restock');
            $pairSales = app(PairSaleService::class);
            if ($status === 'cancelled') $pairSales->releaseForOrder($order, $userId);
            if ($status === 'returned') $pairSales->returnForOrder($order, $userId, 'Order '.$order->number.' returned');
            if ($status === 'delivered') $pairSales->markSold($order, $userId);

            $updates = ['status' => $status];
            if ($status === 'delivered') {
                $updates['delivered_at'] = now();
                if ($order->payment_method === 'cod') $updates['payment_status'] = 'paid';
            }
            if ($status === 'cancelled') { $updates['cancelled_at'] = now(); $updates['cancel_requested_at'] = null; }
            if ($status === 'returned' && $order->payment_status === 'paid') $updates['payment_status'] = 'refunded';
            $order->update($updates);
            OrderStatusHistory::create(['order_id' => $order->id, 'status' => $status, 'note' => $note, 'user_id' => $userId]);

            return $order;
        });
    }

    public function verifyPayment(Order $order, bool $approved, ?int $userId = null, ?string $reference = null): Order
    {
        return DB::transaction(function () use ($order, $approved, $userId, $reference) {
            $order = Order::whereKey($order->id)->lockForUpdate()->with('items')->firstOrFail();
            $payment = $order->payments()->latest()->first();
            if ($approved) {
                $payment?->update(['status' => 'paid', 'verified_by' => $userId, 'verified_at' => now(), 'reference' => $reference ?: $payment->reference]);
                $order->update(['payment_status' => 'paid']);
                if (! $order->stock_deducted) $this->deductStock($order, $userId);
                if ($order->status === 'pending') {
                    $order->update(['status' => 'confirmed']);
                    OrderStatusHistory::create(['order_id' => $order->id, 'status' => 'confirmed', 'note' => 'Payment verified', 'user_id' => $userId]);
                }
                Admin::log('payment_approve', $order, $order->number);
            } else {
                $payment?->update(['status' => 'failed']);
                $order->update(['payment_status' => 'failed']);
                Admin::log('payment_reject', $order, $order->number);
            }

            return $order;
        });
    }
}
