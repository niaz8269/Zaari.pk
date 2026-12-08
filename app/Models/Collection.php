<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Collection extends Model
{
    protected $guarded = [];

    protected $casts = ['is_featured' => 'boolean', 'is_active' => 'boolean'];

    public function products() { return $this->belongsToMany(Product::class)->withPivot('position'); }
    public function getRouteKeyName(): string { return 'slug'; }
    public function getImageUrlAttribute(): string { return \App\Support\Media::url($this->image); }
}
