<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Cart extends Model
{
    protected $guarded = [];

    protected $casts = ['last_activity_at' => 'datetime', 'recovery_sent_at' => 'datetime'];

    public function items() { return $this->hasMany(CartItem::class)->with('variant.product.images', 'variant.optionValues.type'); }
    public function user() { return $this->belongsTo(User::class); }
}
