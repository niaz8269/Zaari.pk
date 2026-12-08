<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReturnRequestItem extends Model
{
    protected $guarded = [];
    public function returnRequest() { return $this->belongsTo(ReturnRequest::class, 'return_request_id'); }
    public function orderItem() { return $this->belongsTo(OrderItem::class); } public function exchangeVariant() { return $this->belongsTo(ProductVariant::class, 'exchange_variant_id'); }
}

