<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One allocation of a lot's landed cost across its pairs. Superseded runs are kept for the audit trail. */
class AllocationRun extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'landed_cost' => 'decimal:2',
        'total_allocated' => 'decimal:2',
        'moved_writeoff' => 'decimal:2',
        'excluded_unsellable' => 'boolean',
        'created_at' => 'datetime',
        'superseded_at' => 'datetime',
    ];

    public function purchase() { return $this->belongsTo(Purchase::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function entries() { return $this->hasMany(PairCostEntry::class); }

    public function getIsCurrentAttribute(): bool
    {
        return $this->superseded_at === null;
    }
}
