<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\ReturnRequest;
use App\Models\ReturnRequestItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Returns and exchanges: customer request, staff processing, stock, and the refund record. */
class ReturnService
{
    public function __construct(protected InventoryService $inventory) {}

    /**
     * Create a request. Rules: items must belong to the order, an item can have only one active request,
     * and an exchange size must be the same product, active and in stock.
     *
     * @param  array{type:string,reason:string,details?:?string,items:array}  $data
     * @param  array<int,\Illuminate\Http\UploadedFile>  $photos
     */
    public function create(Order $order, int $userId, array $data, array $photos = []): ReturnRequest
    {
        return DB::transaction(function () use ($order, $userId, $data, $photos) {
            $rr = ReturnRequest::create([
                'number' => 'RR'.now()->format('ymd').strtoupper(Str::random(4)),
                'order_id' => $order->id, 'user_id' => $userId,
                'type' => $data['type'], 'reason' => $data['reason'], 'details' => $data['details'] ?? null,
                'photos' => collect($photos)->map(fn ($f) => $f->store('return-photos', 'local'))->all(),
            ]);

            foreach ($data['items'] as $row) {
                $oi = OrderItem::where('order_id', $order->id)->whereKey($row['order_item_id'])->firstOrFail();
                $busy = ReturnRequestItem::where('order_item_id', $oi->id)
                    ->whereHas('returnRequest', fn ($r) => $r->whereIn('status', ['requested', 'approved', 'received', 'completed']))->exists();
                if ($busy) throw ValidationException::withMessages(['return' => $oi->name.' already has a return or exchange request.']);

                if ($data['type'] === 'exchange' && ! empty($row['exchange_variant_id'])) {
                    $ok = ProductVariant::whereKey($row['exchange_variant_id'])->where('product_id', $oi->product_id)->where('is_active', true)->where('stock', '>', 0)->exists();
                    if (! $ok) throw ValidationException::withMessages(['return' => 'The replacement size you chose is not available. Please pick another.']);
                }
                $rr->items()->create([
                    'order_item_id' => $oi->id,
                    'quantity' => min((int) $row['quantity'], $oi->quantity),
                    'exchange_variant_id' => $data['type'] === 'exchange' ? ($row['exchange_variant_id'] ?? null) : null,
                ]);
            }

            return $rr;
        });
    }

    /**
     * Staff processing. Completing a request (once only) puts resellable items back on the shelf, sends out the exchange size,
     * and for a return with a refund amount records the refund as its own payment row.
     *
     * @param  array{status:string,admin_note?:?string,refund_amount?:?int}  $data
     * @param  array<int|string,mixed>  $exchange  return item id => replacement variant id
     */
    public function update(ReturnRequest $return, array $data, array $exchange, bool $restock, ?int $userId): void
    {
        DB::transaction(function () use ($return, $data, $exchange, $restock, $userId) {
            $return = ReturnRequest::whereKey($return->id)->lockForUpdate()->with('order')->firstOrFail();

            foreach ($exchange as $itemId => $variantId) {
                $return->items()->where('id', $itemId)->update(['exchange_variant_id' => $variantId ?: null]);
            }

            if ($data['status'] === 'completed' && $return->status !== 'completed') {
                foreach ($return->items()->with('orderItem')->get() as $it) {
                    $pairSales = app(PairSaleService::class);
                    if ($pair = ($it->orderItem->product_variant_id ? \App\Models\Pair::where('product_variant_id', $it->orderItem->product_variant_id)->first() : null)) {
                        $pairSales->returnPair($pair, 'Return '.$return->number.' completed', $userId); // inspected before it can be sold again
                        continue;
                    }
                    if ($restock && $it->orderItem->product_variant_id) {
                        $this->inventory->adjust($it->orderItem->product_variant_id, $it->quantity, 'return_restock', $return->number, $userId, 'Return/exchange restock');
                    }
                    if ($return->type === 'exchange' && $it->exchange_variant_id) {
                        $this->inventory->adjust($it->exchange_variant_id, -$it->quantity, 'sale', $return->number, $userId, 'Exchange replacement');
                    }
                }
                $refund = (int) ($data['refund_amount'] ?? $return->refund_amount ?? 0);
                if ($return->type === 'return' && $refund > 0) $this->recordRefund($return->order, $refund, $return->number, $userId);
            }

            $return->update([
                'status' => $data['status'],
                'admin_note' => $data['admin_note'] ?? null,
                'refund_amount' => $data['refund_amount'] ?? $return->refund_amount,
            ]);
        });
    }

    /** A refund is a payment row of kind "refund". The money itself is returned outside the system (no gateway). */
    public function recordRefund(Order $order, int $amount, string $reference, ?int $userId): void
    {
        $already = (int) $order->payments()->where('kind', 'refund')->sum('amount');
        $amount = max(0, min($amount, (int) $order->total - $already)); // never refund more than was charged
        if ($amount === 0) return;

        $order->payments()->create([
            'kind' => 'refund', 'method' => $order->payment_method, 'amount' => $amount, 'status' => 'refunded',
            'reference' => $reference, 'verified_by' => $userId, 'verified_at' => now(),
        ]);
        $order->update(['payment_status' => ($already + $amount) >= (int) $order->total ? 'refunded' : 'partially_refunded']);
    }
}
