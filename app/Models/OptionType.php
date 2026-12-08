<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OptionType extends Model
{
    protected $guarded = [];
    public function values() { return $this->hasMany(OptionValue::class)->orderBy('position'); }
}

