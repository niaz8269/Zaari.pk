<?php

namespace App\Services;

use App\Models\Setting;
use App\Mail\BackInStockMail;
use App\Mail\LowStockMail;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Models\StockNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class InventoryService
{
    /**
     * Change stock by $change (negative = remove). Locks the row; refuses to go below zero.
     * Must be callable inside or outside an outer transaction.
     */
    public function adjust(int $variantId, int $change, string $type, ?string $reference = null, ?int $userId = null, ?string $note = null): InventoryMovement
    {
        return DB::transaction(function () use ($variantId, $change, $type, $reference, $userId, $note) {
            $variant = ProductVariant::whereKey($variantId)->lockForUpdate()->firstOrFail();
            $new = $variant->stock + $change;
            if ($new < 0) {
                throw new \DomainException("Insufficient stock for {$variant->sku}.");
            }
            $wasOut = $variant->stock <= 0;
            $variant->update(['stock' => $new]);

            $movement = InventoryMovement::create([
                'product_variant_id' => $variant->id,
                'change' => $change,
                'stock_after' => $new,
                'type' => $type,
                'reference' => $reference,
                'user_id' => $userId,
                'note' => $note,
            ]);

            if ($wasOut && $new > 0) {
                $this->notifyBackInStock($variant);
            }
            if ($new > 0 && $new <= $variant->low_stock_threshold && $type === 'sale') {
                $this->notifyLowStock($variant);
            }

            return $movement;
        });
    }

    /** Set stock to an absolute number (records the delta). */
    public function setStock(int $variantId, int $stock, string $type = 'adjustment', ?int $userId = null, ?string $note = null): ?InventoryMovement
    {
        $current = (int) ProductVariant::whereKey($variantId)->value('stock');
        $delta = $stock - $current;

        return $delta === 0 ? null : $this->adjust($variantId, $delta, $type, null, $userId, $note);
    }

    protected function notifyBackInStock(ProductVariant $variant): void
    {
        $pending = StockNotification::where('product_variant_id', $variant->id)->whereNull('notified_at')->get();
        foreach ($pending as $n) {
            if ($n->email) {
                try {
                    Mail::to($n->email)->queue(new BackInStockMail($variant->load('product', 'optionValues.type')));
                } catch (\Throwable $e) {
                    report($e);
                    continue;
                }
            }
            $n->update(['notified_at' => now()]);
        }
    }

    protected function notifyLowStock(ProductVariant $variant): void
    {
        $key = 'lowstock.'.$variant->id;
        if (\Illuminate\Support\Facades\Cache::has($key)) return;
        \Illuminate\Support\Facades\Cache::put($key, 1, 3600 * 12);
        $to = Setting::get('store_email');
        if (! $to) return;
        try {
            Mail::to($to)->queue(new LowStockMail($variant->load('product', 'optionValues.type')));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function lowStockVariants(int $limit = 50)
    {
        return ProductVariant::with('product', 'optionValues.type')
            ->where('is_active', true)
            ->whereColumn('stock', '<=', 'low_stock_threshold')
            ->whereHas('product', fn ($q) => $q->where('status', 'active'))
            ->orderBy('stock')->limit($limit)->get();
    }
}
