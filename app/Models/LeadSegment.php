<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeadSegment extends Model
{
    protected $guarded = [];
    protected $casts = ['filters' => 'array'];
}
