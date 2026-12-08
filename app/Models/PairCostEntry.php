<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A line in a pair's cost ledger. Append-only: only the void fields are ever changed. */
class PairCostEntry extends Model
{
    protected $guarded = [];

    protected $casts = ['amount' => 'decimal:2', 'post_sale' => 'boolean', 'voided_at' => 'datetime'];

    public function pair() { return $this->belongsTo(Pair::class); }
    public function run() { return $this->belongsTo(AllocationRun::class, 'allocation_run_id'); }
    public function user() { return $this->belongsTo(User::class); }
    public function voider() { return $this->belongsTo(User::class, 'voided_by'); }

    public function scopeActive($q)
    {
        return $q->whereNull('voided_at');
    }
}
