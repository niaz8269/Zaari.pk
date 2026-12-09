<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReviewReport extends Model
{
    public const REASONS = ['inappropriate' => 'Offensive or inappropriate', 'fake' => 'Looks fake or paid', 'off_topic' => 'Not about this product', 'personal_info' => 'Shows personal information', 'other' => 'Something else'];

    protected $guarded = [];
    protected $casts = ['handled_at' => 'datetime'];

    public function review() { return $this->belongsTo(Review::class); }
}
