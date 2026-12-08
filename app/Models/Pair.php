<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One physical pair of shoes: its own SKU, record, photos, costs and status, traceable to the lot it came from. */
class Pair extends Model
{
    protected $guarded = [];

    protected $casts = [
        'estimated_value' => 'decimal:2',
        'allocated_cost' => 'decimal:2',
        'processing_cost' => 'decimal:2',
        'cost_basis' => 'decimal:2',
        'cost_locked_at' => 'datetime',
        'reserved_until' => 'datetime',
        'listed_at' => 'datetime',
        'sold_at' => 'datetime',
        'inspected_at' => 'datetime',
    ];

    public function purchase() { return $this->belongsTo(Purchase::class); }
    public function bale() { return $this->belongsTo(Bale::class); }
    public function histories() { return $this->hasMany(PairStatusHistory::class)->latest('id'); }
    public function product() { return $this->belongsTo(Product::class); }
    public function variant() { return $this->belongsTo(ProductVariant::class, 'product_variant_id'); }
    public function inspector() { return $this->belongsTo(User::class, 'inspected_by'); }
    public function sales() { return $this->hasMany(PairSale::class)->latest('id'); }
    public function currentSale() { return $this->hasOne(PairSale::class)->whereNull('reversed_at')->latest('id'); }
    public function costEntries() { return $this->hasMany(PairCostEntry::class)->latest('id'); }
    public function photos() { return $this->hasMany(PairPhoto::class)->orderByDesc('is_primary')->orderBy('position')->orderBy('id'); }

    /** The photo shown first (the one marked primary, else the first uploaded). */
    public function getPrimaryPhotoAttribute(): ?PairPhoto
    {
        return $this->photos->first();
    }

    /** "Nike Air Max 90", or "Unbranded sneaker" when brand and model are unknown. */
    public function getDisplayNameAttribute(): string
    {
        $name = trim(($this->brand ?: '').' '.($this->model ?: ''));
        if ($name !== '') return $name;

        return 'Unbranded '.($this->shoe_type ?: 'shoe');
    }
}
