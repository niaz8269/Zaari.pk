<?php

namespace App\Services;

use App\Models\Bale;
use App\Models\Purchase;
use App\Models\PurchaseDocument;
use App\Support\Admin;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Bulk purchases: landed cost, payment status, bales and supporting documents. All amounts are exact decimals. */
class PurchaseService
{
    /** Landed cost in PKR = price x exchange rate + transport + customs + other. */
    public function figures(array $d): array
    {
        $rate = ($d['currency'] ?? 'PKR') === 'PKR' ? '1' : Money::dec($d['exchange_rate'] ?? 1);
        $pricePkr = Money::mul($d['purchase_price'] ?? 0, $rate);
        $landed = Money::add($pricePkr, $d['transport_cost'] ?? 0, $d['customs_cost'] ?? 0, $d['other_cost'] ?? 0);
        if (Money::cmp($landed, 0) < 0) throw ValidationException::withMessages(['other_cost' => 'The total landed cost cannot be negative.']);

        return ['exchange_rate' => $rate, 'purchase_price_pkr' => $pricePkr, 'landed_cost_pkr' => $landed];
    }

    /** Payment status follows the amounts, so it cannot contradict them. */
    public function paymentStatus(string $landed, string $paid): string
    {
        if (Money::isZero($paid)) return 'unpaid';

        return Money::cmp($paid, $landed) >= 0 ? 'paid' : 'partial';
    }

    public function create(array $data, ?int $userId): Purchase
    {
        return DB::transaction(function () use ($data, $userId) {
            $f = $this->figures($data);
            $paid = Money::dec($data['amount_paid_pkr'] ?? 0);
            $this->assertPaymentWithinTotal($paid, $f['landed_cost_pkr']);

            $purchase = Purchase::create([
                'lot_number' => $data['lot_number'], 'supplier_id' => $data['supplier_id'], 'purchase_date' => $data['purchase_date'],
                'status' => $data['status'] ?? 'ordered', 'currency' => $data['currency'], 'purchase_price' => Money::round($data['purchase_price'] ?? 0),
                'transport_cost' => Money::round($data['transport_cost'] ?? 0), 'customs_cost' => Money::round($data['customs_cost'] ?? 0), 'other_cost' => Money::round($data['other_cost'] ?? 0),
                'amount_paid_pkr' => Money::round($paid), 'payment_status' => $this->paymentStatus($f['landed_cost_pkr'], $paid),
                'bales_expected' => (int) ($data['bales_expected'] ?? 0), 'pairs_expected' => (int) ($data['pairs_expected'] ?? 0),
                'notes' => $data['notes'] ?? null, 'created_by' => $userId,
            ] + $f);

            $this->createBales($purchase, (int) $purchase->bales_expected, (int) $purchase->pairs_expected);
            Admin::log('purchase_created', $purchase, $purchase->lot_number.' landed '.Money::format($purchase->landed_cost_pkr));

            return $purchase;
        });
    }

    public function update(Purchase $purchase, array $data): Purchase
    {
        return DB::transaction(function () use ($purchase, $data) {
            $purchase = Purchase::whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            $f = $this->figures($data);
            $paid = Money::dec($data['amount_paid_pkr'] ?? $purchase->amount_paid_pkr);
            $this->assertPaymentWithinTotal($paid, $f['landed_cost_pkr']);
            $changedCost = Money::cmp($f['landed_cost_pkr'], $purchase->landed_cost_pkr) !== 0;
            $stale = (bool) $purchase->allocation_stale;
            if ($changedCost && $purchase->current_allocation_run_id) {
                if (app(AllocationService::class)->isLocked($purchase)) {
                    throw ValidationException::withMessages(['purchase_price' => 'A pair from this lot is reserved or sold, so the lot cost is frozen and cannot be changed. Use a cost correction on the individual pair.']);
                }
                $stale = true; // the saved allocation no longer adds up to the new landed cost
            }

            $purchase->update([
                'lot_number' => $data['lot_number'], 'supplier_id' => $data['supplier_id'], 'purchase_date' => $data['purchase_date'],
                'currency' => $data['currency'], 'purchase_price' => Money::round($data['purchase_price'] ?? 0),
                'transport_cost' => Money::round($data['transport_cost'] ?? 0), 'customs_cost' => Money::round($data['customs_cost'] ?? 0), 'other_cost' => Money::round($data['other_cost'] ?? 0),
                'amount_paid_pkr' => Money::round($paid), 'payment_status' => $this->paymentStatus($f['landed_cost_pkr'], $paid),
                'bales_expected' => (int) ($data['bales_expected'] ?? 0), 'pairs_expected' => (int) ($data['pairs_expected'] ?? 0),
                'notes' => $data['notes'] ?? null, 'allocation_stale' => $stale,
            ] + $f);
            Admin::log('purchase_updated', $purchase, $purchase->lot_number.($changedCost ? ' landed cost now '.Money::format($purchase->landed_cost_pkr) : ''));

            return $purchase;
        });
    }

    public function recordPayment(Purchase $purchase, string $amountPaid, ?string $note = null): Purchase
    {
        return DB::transaction(function () use ($purchase, $amountPaid, $note) {
            $purchase = Purchase::whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            $paid = Money::round($amountPaid);
            $this->assertPaymentWithinTotal($paid, $purchase->landed_cost_pkr);
            $before = $purchase->amount_paid_pkr;
            $purchase->update(['amount_paid_pkr' => $paid, 'payment_status' => $this->paymentStatus($purchase->landed_cost_pkr, $paid)]);
            Admin::log('purchase_payment', $purchase, $purchase->lot_number.' paid '.Money::format($before).' to '.Money::format($paid).($note ? ' ('.$note.')' : ''));

            return $purchase;
        });
    }

    protected function assertPaymentWithinTotal(string $paid, string $landed): void
    {
        if (Money::cmp($paid, 0) < 0) throw ValidationException::withMessages(['amount_paid_pkr' => 'The amount paid cannot be negative.']);
        if (Money::cmp($paid, $landed) > 0) throw ValidationException::withMessages(['amount_paid_pkr' => 'The amount paid ('.Money::format($paid).') is more than the total cost of this lot ('.Money::format($landed).').']);
    }

    /** Status moves: ordered -> in_transit -> received (by the receiving step) -> closed; any open lot can be cancelled. */
    public function changeStatus(Purchase $purchase, string $to, ?int $userId = null): Purchase
    {
        $allowed = ['ordered' => ['in_transit', 'cancelled'], 'in_transit' => ['cancelled'], 'received' => ['closed'], 'closed' => [], 'cancelled' => []];
        if (! in_array($to, $allowed[$purchase->status] ?? [], true)) {
            throw ValidationException::withMessages(['status' => "A lot that is {$purchase->status} cannot be changed to {$to} here."]);
        }
        $purchase->update(['status' => $to]);
        Admin::log('purchase_status', $purchase, $purchase->lot_number.' '.$to);

        return $purchase;
    }

    /** Creates the expected bales with codes LOT-B01, LOT-B02... and spreads the expected pairs evenly. */
    public function createBales(Purchase $purchase, int $count, int $pairsExpected): void
    {
        if ($count < 1) return;
        $base = intdiv($pairsExpected, $count);
        $extra = $pairsExpected % $count;
        $existing = $purchase->bales()->count();
        for ($i = 1; $i <= $count; $i++) {
            Bale::create(['purchase_id' => $purchase->id, 'code' => $this->baleCode($purchase, $existing + $i), 'pairs_expected' => $base + ($i <= $extra ? 1 : 0)]);
        }
    }

    public function baleCode(Purchase $purchase, int $n): string
    {
        return $purchase->lot_number.'-B'.str_pad((string) $n, 2, '0', STR_PAD_LEFT);
    }

    public function addBale(Purchase $purchase, array $data): Bale
    {
        $n = $purchase->bales()->count() + 1;
        do { $code = $this->baleCode($purchase, $n++); } while (Bale::where('code', $code)->exists());
        $bale = Bale::create(['purchase_id' => $purchase->id, 'code' => $data['code'] ?? $code, 'pairs_expected' => (int) ($data['pairs_expected'] ?? 0), 'weight_kg' => $data['weight_kg'] ?? null]);
        $purchase->update(['bales_expected' => $purchase->bales()->count()]);
        Admin::log('bale_added', $bale, $bale->code);

        return $bale;
    }

    public function attachDocument(Purchase $purchase, UploadedFile $file, string $type, ?int $userId): PurchaseDocument
    {
        $path = $file->store('purchase-documents/'.$purchase->id, 'local');
        $doc = $purchase->documents()->create(['type' => $type, 'path' => $path, 'original_name' => mb_substr($file->getClientOriginalName(), 0, 200), 'size' => (int) $file->getSize(), 'uploaded_by' => $userId]);
        Admin::log('purchase_document', $purchase, $purchase->lot_number.' '.$type.': '.$doc->original_name);

        return $doc;
    }

    public function deleteDocument(PurchaseDocument $doc): void
    {
        Storage::disk('local')->delete($doc->path);
        Admin::log('purchase_document_deleted', $doc->purchase, $doc->original_name);
        $doc->delete();
    }
}
