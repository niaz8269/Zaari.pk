<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PairStatusHistory extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['created_at' => 'datetime'];

    public function pair() { return $this->belongsTo(Pair::class); }
    public function user() { return $this->belongsTo(User::class); }
}
