<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OptionValue extends Model
{
    protected $guarded = [];
    public function type() { return $this->belongsTo(OptionType::class, 'option_type_id'); }
}

