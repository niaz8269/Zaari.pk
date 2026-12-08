<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    protected $guarded = [];

    protected $casts = ['option_type_ids' => 'array', 'is_active' => 'boolean'];

    public function parent() { return $this->belongsTo(Category::class, 'parent_id'); }
    public function children() { return $this->hasMany(Category::class, 'parent_id')->where('is_active', true)->orderBy('position'); }
    public function products() { return $this->hasMany(Product::class); }
    public function sizeGuide() { return $this->belongsTo(SizeGuide::class); }
    public function getRouteKeyName(): string { return 'slug'; }

    /** IDs of this category plus all descendants. */
    public function descendantIds(): array
    {
        $ids = [$this->id];
        $queue = [$this->id];
        while ($queue) {
            $kids = static::whereIn('parent_id', $queue)->pluck('id')->all();
            $ids = array_merge($ids, $kids);
            $queue = $kids;
        }

        return $ids;
    }

    public function getImageUrlAttribute(): string { return \App\Support\Media::url($this->image); }
}
