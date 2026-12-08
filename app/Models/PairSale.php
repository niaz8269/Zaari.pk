<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The frozen financial record of one pair being sold. */
class PairSale extends Model
{
    protected $guarded = [];

    protected $casts = [
        'discount_share' => 'decimal:2', 'net_revenue' => 'decimal:2', 'cost_basis' => 'decimal:2',
        'packaging_cost' => 'decimal:2', 'payment_fee' => 'decimal:2', 'other_expense' => 'decimal:2',
        'gross_profit' => 'decimal:2', 'contribution_profit' => 'decimal:2',
        'sold_at' => 'datetime', 'reversed_at' => 'datetime',
    ];

    public function pair() { return $this->belongsTo(Pair::class); }
    public function order() { return $this->belongsTo(Order::class); }
    public function orderItem() { return $this->belongsTo(OrderItem::class); }

    public function scopeActive($q)
    {
        return $q->whereNull('reversed_at');
    }
}
