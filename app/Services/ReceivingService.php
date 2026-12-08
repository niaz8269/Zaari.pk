<?php

namespace App\Services;

use App\Models\Pair;
use App\Models\Purchase;
use App\Support\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Recording what actually arrived, bale by bale, and what differs from what was expected. */
class ReceivingService
{
    /**
     * @param  array<int,array{received?:mixed,note?:?string,weight_kg?:mixed}>  $rows  keyed by bale id; a blank "received" means "not counted yet"
     * @return array{expected:int,received:int,difference:int,counted:int,total:int,complete:bool}
     */
    public function record(Purchase $purchase, array $rows, string $receivedAt, ?int $userId): array
    {
        return DB::transaction(function () use ($purchase, $rows, $receivedAt, $userId) {
            $purchase = Purchase::whereKey($purchase->id)->lockForUpdate()->with('bales')->firstOrFail();
            if (! in_array($purchase->status, ['ordered', 'in_transit', 'received'], true)) throw ValidationException::withMessages(['rows' => "This lot is {$purchase->status}; receiving is closed."]);
            if ($purchase->bales->isEmpty()) throw ValidationException::withMessages(['rows' => 'Add the bales to this lot before receiving it.']);

            $errors = [];
            foreach ($purchase->bales as $bale) {
                $row = $rows[$bale->id] ?? null;
                if ($row === null || ! isset($row['received']) || $row['received'] === '') continue; // not counted yet
                $n = $row['received'];
                if (! is_numeric($n) || (int) $n != $n || $n < 0 || $n > 20000) { $errors["rows.{$bale->id}.received"] = "{$bale->code}: enter a whole number of pairs."; continue; }
                $n = (int) $n;
                $registered = Pair::where('bale_id', $bale->id)->count();
                if ($n < $registered) { $errors["rows.{$bale->id}.received"] = "{$bale->code}: {$registered} pairs are already registered, so the count cannot be lower than that."; continue; }
                $note = trim((string) ($row['note'] ?? ''));
                if ($n !== (int) $bale->pairs_expected && mb_strlen($note) < 3) { $errors["rows.{$bale->id}.note"] = "{$bale->code}: expected {$bale->pairs_expected} but counted {$n}. Explain the difference."; continue; }

                $bale->update([
                    'pairs_received' => $n, 'received_at' => $bale->received_at ?? $receivedAt,
                    'discrepancy_note' => $n === (int) $bale->pairs_expected ? null : mb_substr($note, 0, 1000),
                    'weight_kg' => isset($row['weight_kg']) && $row['weight_kg'] !== '' ? $row['weight_kg'] : $bale->weight_kg,
                    'status' => $bale->status === 'expected' ? 'received' : $bale->status,
                ]);
            }
            if ($errors) throw ValidationException::withMessages($errors);

            $purchase->load('bales');
            $counted = $purchase->bales->whereNotNull('pairs_received');
            $complete = $counted->count() === $purchase->bales->count();
            if ($counted->isNotEmpty() && $complete && $purchase->status !== 'received') $purchase->update(['status' => 'received', 'received_at' => $receivedAt]);

            $summary = $this->summary($purchase);
            Admin::log('purchase_received', $purchase, sprintf('%s: counted %d of %d bales, %d pairs vs %d expected (%+d)', $purchase->lot_number, $summary['counted'], $summary['total'], $summary['received'], $summary['expected'], $summary['difference']));

            return $summary;
        });
    }

    /** Expected vs received, compared only over bales that have been counted. */
    public function summary(Purchase $purchase): array
    {
        $bales = $purchase->relationLoaded('bales') ? $purchase->bales : $purchase->bales()->get();
        $counted = $bales->whereNotNull('pairs_received');

        return [
            'expected' => (int) $counted->sum('pairs_expected'),
            'received' => (int) $counted->sum('pairs_received'),
            'difference' => (int) $counted->sum('pairs_received') - (int) $counted->sum('pairs_expected'),
            'counted' => $counted->count(),
            'total' => $bales->count(),
            'complete' => $bales->isNotEmpty() && $counted->count() === $bales->count(),
        ];
    }
}
