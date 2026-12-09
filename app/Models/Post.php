<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Publishing: status draft | published | archived; published_at is the go-live time (a future time = scheduled). */
class Post extends Model
{
    protected $guarded = [];
    protected $casts = ['published_at' => 'datetime'];

    protected static function booted(): void
    {
        static::saving(function (Post $p) {
            if ($p->status === 'published' && ! $p->published_at) {
                $p->published_at = now();   // Published with no date means "now"
            }
        });
    }

    public function scopeLive(Builder $q): Builder
    {
        return $q->where('status', 'published')->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function getStateAttribute(): string
    {
        if ($this->status === 'archived') return 'Archived';
        if ($this->status !== 'published' || ! $this->published_at) return 'Draft';

        return $this->published_at->isFuture() ? 'Scheduled' : 'Published';
    }
}
