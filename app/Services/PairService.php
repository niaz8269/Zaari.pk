<?php

namespace App\Services;

use App\Models\Bale;
use App\Models\Pair;
use App\Models\PairStatusHistory;
use App\Models\Purchase;
use App\Support\Admin;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Pair records and the status workflow. Every status change goes through transition(); nothing else writes `pairs.status`. */
class PairService
{
    /** Statuses staff can set by hand. listed, reserved and sold are only set by publishing and by orders. */
    public const WORKFLOW = ['received', 'awaiting_sorting', 'awaiting_inspection', 'sellable', 'requires_cleaning', 'requires_repair', 'unsellable', 'rejected'];

    public const MOVES = [
        'received' => ['awaiting_sorting', 'awaiting_inspection', 'unsellable', 'rejected'],
        'awaiting_sorting' => ['awaiting_inspection', 'unsellable', 'rejected'],
        'awaiting_inspection' => ['sellable', 'requires_cleaning', 'requires_repair', 'unsellable', 'rejected'],
        'requires_cleaning' => ['awaiting_inspection', 'sellable', 'unsellable'],
        'requires_repair' => ['awaiting_inspection', 'sellable', 'unsellable'],
        'sellable' => ['awaiting_inspection', 'requires_cleaning', 'requires_repair', 'unsellable', 'listed', 'reserved'],
        'listed' => ['sellable', 'reserved', 'sold', 'unsellable'],
        'reserved' => ['listed', 'sellable', 'sold'],
        'sold' => ['awaiting_inspection'],   // a returned pair goes back to inspection, never straight back on sale
        'unsellable' => ['awaiting_inspection', 'rejected'],
        'rejected' => ['awaiting_inspection'],
    ];

    /** SKU: ZP-{LOT}-{0001}. Unique for every pair, even several of the same model. Called inside a transaction. */
    protected function nextSku(Purchase $purchase): string
    {
        $n = Pair::where('purchase_id', $purchase->id)->count();
        do {
            $sku = sprintf('ZP-%s-%04d', strtoupper($purchase->lot_number), ++$n);
        } while (Pair::where('sku', $sku)->exists());

        return $sku;
    }

    /**
     * Create blank pair records for a bale as it is unpacked. They start as "received" and are identified, photographed
     * and inspected afterwards. A bale cannot have more pair records than were counted into it.
     *
     * @return Collection<int,Pair>
     */
    public function register(Bale $bale, int $count, ?int $userId): Collection
    {
        if ($count < 1 || $count > 500) throw ValidationException::withMessages(['count' => 'Register between 1 and 500 pairs at a time.']);

        return DB::transaction(function () use ($bale, $count, $userId) {
            $purchase = Purchase::whereKey($bale->purchase_id)->lockForUpdate()->firstOrFail();
            $bale = Bale::whereKey($bale->id)->lockForUpdate()->firstOrFail();
            if (in_array($purchase->status, ['cancelled', 'closed'], true)) throw ValidationException::withMessages(['count' => "This lot is {$purchase->status}."]);
            if ($bale->pairs_received === null) throw ValidationException::withMessages(['count' => 'Count the pairs in this bale first (Receiving).']);

            $registered = Pair::where('bale_id', $bale->id)->count();
            if ($registered + $count > $bale->pairs_received) {
                throw ValidationException::withMessages(['count' => "{$bale->code} was counted at {$bale->pairs_received} pairs and {$registered} are already registered. If there are more pairs, correct the count first."]);
            }

            $pairs = collect();
            for ($i = 0; $i < $count; $i++) {
                $pair = Pair::create(['sku' => $this->nextSku($purchase), 'purchase_id' => $purchase->id, 'bale_id' => $bale->id, 'status' => 'received']);
                PairStatusHistory::create(['pair_id' => $pair->id, 'from_status' => null, 'to_status' => 'received', 'note' => 'Registered at unpacking', 'user_id' => $userId, 'created_at' => now()]);
                $pairs->push($pair);
            }
            $this->refreshBale($bale);
            Admin::log('pairs_registered', $bale, "{$count} pair(s) from {$bale->code}: {$pairs->first()->sku} to {$pairs->last()->sku}");

            return $pairs;
        });
    }

    /**
     * Move a pair to another status. Refuses illegal moves and records who, when and why.
     * $system is true only for publishing and order handling.
     */
    public function transition(Pair|int $pair, string $to, ?string $note, ?int $userId, bool $system = false): Pair
    {
        $id = $pair instanceof Pair ? $pair->id : $pair;

        return DB::transaction(function () use ($id, $to, $note, $userId, $system) {
            $pair = Pair::whereKey($id)->lockForUpdate()->firstOrFail();
            $from = $pair->status;
            if ($from === $to) return $pair;
            if (! array_key_exists($to, self::MOVES)) throw ValidationException::withMessages(['status' => "Unknown status {$to}."]);
            if (! in_array($to, self::MOVES[$from] ?? [], true)) throw ValidationException::withMessages(['status' => "{$pair->sku}: a pair that is {$from} cannot become {$to}."]);
            if (! $system && (in_array($from, ['listed', 'reserved', 'sold'], true) || in_array($to, ['listed', 'reserved', 'sold'], true))) {
                throw ValidationException::withMessages(['status' => "{$pair->sku}: listing, reserving and selling are done by publishing and by orders, not by changing the status by hand."]);
            }
            if ($to === 'sellable' && (blank($pair->grade) || blank($pair->size))) {
                throw ValidationException::withMessages(['status' => "{$pair->sku}: set the condition grade and the size before marking it sellable."]);
            }
            if (in_array($to, ['unsellable', 'rejected'], true) && mb_strlen(trim((string) $note)) < 3) {
                throw ValidationException::withMessages(['note' => "{$pair->sku}: say why it is {$to}. The reason is kept with its cost."]);
            }

            $updates = ['status' => $to];
            if ($from === 'awaiting_inspection') { $updates['inspected_by'] = $userId; $updates['inspected_at'] = now(); }
            $pair->update($updates);
            PairStatusHistory::create(['pair_id' => $pair->id, 'from_status' => $from, 'to_status' => $to, 'note' => $note ? mb_substr($note, 0, 255) : null, 'user_id' => $userId, 'created_at' => now()]);
            if ($pair->bale_id) $this->refreshBale($pair->bale);

            return $pair;
        });
    }

    /** Fields staff on the floor may edit; money fields need the procurement permission. */
    public const IDENTITY_FIELDS = ['brand', 'model', 'shoe_type', 'size', 'size_system', 'colour', 'grade', 'defects', 'inspection_notes'];

    public const MONEY_FIELDS = ['estimated_value', 'selling_price'];

    /** A pair that is reserved or sold is part of an order: its description and price are frozen (notes can still be added). */
    public function isFrozen(Pair $pair): bool
    {
        return in_array($pair->status, ['reserved', 'sold'], true);
    }

    /**
     * Edit a pair's description, inspection result and (with the permission) prices.
     *
     * @param  array<string,mixed>  $data  already validated
     */
    public function update(Pair $pair, array $data, bool $canPrice, ?int $userId): Pair
    {
        return DB::transaction(function () use ($pair, $data, $canPrice, $userId) {
            $pair = Pair::whereKey($pair->id)->lockForUpdate()->firstOrFail();
            $allowed = self::IDENTITY_FIELDS;
            if ($canPrice) $allowed = array_merge($allowed, self::MONEY_FIELDS);
            if ($this->isFrozen($pair)) $allowed = ['inspection_notes']; // an order depends on the rest
            $changes = array_intersect_key($data, array_flip($allowed));
            foreach (['brand', 'model', 'shoe_type', 'colour', 'defects', 'inspection_notes', 'grade', 'size'] as $f) {
                if (array_key_exists($f, $changes)) $changes[$f] = filled($changes[$f]) ? trim((string) $changes[$f]) : null;
            }
            if (array_key_exists('estimated_value', $changes)) $changes['estimated_value'] = filled($changes['estimated_value']) ? \App\Support\Money::round($changes['estimated_value']) : null;
            if (array_key_exists('selling_price', $changes)) $changes['selling_price'] = filled($changes['selling_price']) ? (int) $changes['selling_price'] : null;

            $before = $pair->only(array_keys($changes));
            $pair->update($changes);
            if (isset($changes['selling_price']) && ($before['selling_price'] ?? null) !== $changes['selling_price']) {
                Admin::log('pair_price', $pair, $pair->sku.': Rs. '.($before['selling_price'] ?? 'none').' to Rs. '.$changes['selling_price']);
            }
            if ($pair->status === 'listed') app(PairListingService::class)->sync($pair->fresh('photos')); // the shop shows what the pair record says

            return $pair;
        });
    }

    /**
     * Finish an inspection in one step: record the grade, defects and notes, then move the pair to the outcome.
     * The outcome must be one of sellable, requires_cleaning, requires_repair, unsellable.
     */
    public function inspect(Pair $pair, array $data, string $outcome, ?int $userId): Pair
    {
        if (! in_array($outcome, ['sellable', 'requires_cleaning', 'requires_repair', 'unsellable'], true)) {
            throw ValidationException::withMessages(['outcome' => 'Choose sellable, requires cleaning, requires repair or unsellable.']);
        }

        return DB::transaction(function () use ($pair, $data, $outcome, $userId) {
            $pair = $this->update($pair, $data, false, $userId);
            if ($pair->status === 'received' || $pair->status === 'awaiting_sorting') $pair = $this->transition($pair, 'awaiting_inspection', 'Inspection started', $userId);
            $note = trim((string) ($data['inspection_notes'] ?? '')) ?: ($outcome === 'sellable' ? 'Passed inspection' : null);

            return $this->transition($pair, $outcome, $note, $userId);
        });
    }

    /** Set the same values on many pairs. Pairs that are reserved or sold are skipped. Returns [updated, skipped]. */
    public function bulkEdit(array $ids, array $values, bool $canPrice, ?int $userId): array
    {
        $allowed = array_merge(['grade', 'shoe_type', 'size_system', 'colour'], $canPrice ? self::MONEY_FIELDS : []);
        $values = array_filter(array_intersect_key($values, array_flip($allowed)), fn ($v) => filled($v));
        $updated = 0; $skipped = 0;
        foreach (Pair::whereIn('id', $ids)->orderBy('id')->get() as $pair) {
            if ($this->isFrozen($pair) || ! $values) { $skipped++; continue; }
            $this->update($pair, $values, $canPrice, $userId);
            $updated++;
        }
        if ($updated) Admin::log('pairs_bulk_edit', null, $updated.' pair(s): '.collect($values)->map(fn ($v, $k) => "$k=$v")->implode(', '));

        return [$updated, $skipped];
    }

    /** Add photographs (public disk, resized and re-encoded when GD is present). The first photo becomes the primary one. */
    public function addPhotos(Pair $pair, array $files, ?int $userId): int
    {
        $existing = $pair->photos()->count();
        if ($existing + count($files) > 12) throw ValidationException::withMessages(['photos' => 'A pair can have at most 12 photographs ('.$existing.' already uploaded).']);
        if ($this->isFrozen($pair)) throw ValidationException::withMessages(['photos' => 'This pair is part of an order; its photographs are frozen.']);

        return DB::transaction(function () use ($pair, $files, $userId, $existing) {
            $n = 0;
            foreach ($files as $i => $file) {
                $path = \App\Support\ImageService::store($file, 'pairs/'.$pair->id);
                $pair->photos()->create(['path' => $path, 'position' => $existing + $i, 'is_primary' => $existing === 0 && $i === 0, 'uploaded_by' => $userId]);
                $n++;
            }

            if ($pair->status === 'listed') app(PairListingService::class)->sync($pair->fresh('photos'));

            return $n;
        });
    }

    public function setPrimaryPhoto(Pair $pair, \App\Models\PairPhoto $photo): void
    {
        DB::transaction(function () use ($pair, $photo) {
            $pair->photos()->update(['is_primary' => false]);
            $photo->update(['is_primary' => true, 'position' => 0]);
            if ($pair->status === 'listed') app(PairListingService::class)->sync($pair->fresh('photos'));
        });
    }

    public function deletePhoto(Pair $pair, \App\Models\PairPhoto $photo): void
    {
        if ($this->isFrozen($pair)) throw ValidationException::withMessages(['photos' => 'This pair is part of an order; its photographs are frozen.']);
        DB::transaction(function () use ($pair, $photo) {
            $wasPrimary = $photo->is_primary;
            \Illuminate\Support\Facades\Storage::disk('public')->delete($photo->path);
            $photo->delete();
            if ($wasPrimary) $pair->photos()->first()?->update(['is_primary' => true]);
            if ($pair->status === 'listed') app(PairListingService::class)->sync($pair->fresh('photos'));
        });
    }

    /** Bale status follows its pairs: expected, received (counted), sorting (some pairs registered or unsorted), sorted (all registered and past sorting). */
    public function refreshBale(Bale $bale): void
    {
        $bale->refresh();
        if ($bale->pairs_received === null) return;
        $registered = Pair::where('bale_id', $bale->id)->count();
        $unsorted = Pair::where('bale_id', $bale->id)->whereIn('status', ['received', 'awaiting_sorting'])->count();
        $status = $registered === 0 ? 'received' : (($registered < $bale->pairs_received || $unsorted > 0) ? 'sorting' : 'sorted');
        if ($bale->status !== $status) $bale->update(['status' => $status]);
    }

    /** Count of a lot's pairs by status, for progress displays. @return array<string,int> */
    public function statusCounts(Purchase $purchase): array
    {
        return Pair::where('purchase_id', $purchase->id)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();
    }
}
