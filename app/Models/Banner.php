<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Banner extends Model
{
    protected $guarded = [];
    protected $casts = ['starts_at'=>'datetime','ends_at'=>'datetime','is_active'=>'boolean']; public function scopeLive($q) { return $q->where('is_active', true)->where(fn($w)=>$w->whereNull('starts_at')->orWhere('starts_at','<=',now()))->where(fn($w)=>$w->whereNull('ends_at')->orWhere('ends_at','>=',now()))->orderBy('position'); } public function getImageUrlAttribute() { return \App\Support\Media::url($this->image); }
}

