<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductImage extends Model
{
    protected $guarded = [];
    public function getUrlAttribute() { return \App\Support\Media::url($this->path); }
}

