<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ShowroomModel extends Model
{
    protected $guarded = [];
    protected $casts = ['hotspots' => 'array', 'is_active' => 'boolean'];

    public function product(): BelongsTo { return $this->belongsTo(Product::class)->withTrashed(); }

    public function getUrlAttribute(): string { return Storage::disk('public')->url($this->path); }
}
