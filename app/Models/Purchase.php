<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A bulk lot bought from a supplier. Money columns are DECIMAL strings; use App\Support\Money for arithmetic. */
class Purchase extends Model
{
    protected $guarded = [];

    protected $casts = [
        'purchase_date' => 'date',
        'received_at' => 'date',
        'exchange_rate' => 'decimal:6',
        'purchase_price' => 'decimal:2',
        'purchase_price_pkr' => 'decimal:2',
        'transport_cost' => 'decimal:2',
        'customs_cost' => 'decimal:2',
        'other_cost' => 'decimal:2',
        'landed_cost_pkr' => 'decimal:2',
        'amount_paid_pkr' => 'decimal:2',
        'allocation_stale' => 'boolean',
    ];

    public function supplier() { return $this->belongsTo(Supplier::class); }
    public function bales() { return $this->hasMany(Bale::class)->orderBy('code'); }
    public function pairs() { return $this->hasMany(Pair::class); }
    public function allocationRuns() { return $this->hasMany(AllocationRun::class)->latest('id'); }
    public function currentAllocation() { return $this->belongsTo(AllocationRun::class, 'current_allocation_run_id'); }
    public function documents() { return $this->hasMany(PurchaseDocument::class)->latest(); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    public function getBalanceDuePkrAttribute(): string
    {
        return \App\Support\Money::sub($this->landed_cost_pkr, $this->amount_paid_pkr);
    }
}
