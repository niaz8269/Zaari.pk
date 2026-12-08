<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PairPhoto extends Model
{
    protected $guarded = [];

    protected $casts = ['is_primary' => 'boolean'];

    public function pair() { return $this->belongsTo(Pair::class); }

    public function getUrlAttribute(): string
    {
        return \App\Support\Media::url($this->path);
    }
}
