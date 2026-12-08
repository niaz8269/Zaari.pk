<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReturnRequest extends Model
{
    protected $guarded = [];
    protected $casts = ['photos'=>'array']; public function order() { return $this->belongsTo(Order::class); } public function user() { return $this->belongsTo(User::class); } public function items() { return $this->hasMany(ReturnRequestItem::class); }
}

