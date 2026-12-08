<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Bale extends Model
{
    protected $guarded = [];

    protected $casts = ['received_at' => 'date', 'weight_kg' => 'decimal:2'];

    public function purchase() { return $this->belongsTo(Purchase::class); }
    public function pairs() { return $this->hasMany(Pair::class); }

    /** received minus expected; null until the bale has been counted. */
    public function getDiscrepancyAttribute(): ?int
    {
        return $this->pairs_received === null ? null : (int) $this->pairs_received - (int) $this->pairs_expected;
    }
}
