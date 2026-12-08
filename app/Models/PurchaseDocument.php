<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseDocument extends Model
{
    protected $guarded = [];

    public function purchase() { return $this->belongsTo(Purchase::class); }
    public function uploader() { return $this->belongsTo(User::class, 'uploaded_by'); }
}
