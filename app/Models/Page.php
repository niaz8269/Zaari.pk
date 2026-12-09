<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Publishing: status draft | published | archived, plus an optional publish_at (a future time = scheduled).
 * The old is_published flag is kept in step with it so older code and data keep working.
 */
class Page extends Model
{
    protected $guarded = [];
    protected $casts = ['publish_at' => 'datetime', 'is_published' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(function (Page $p) {
            if ($p->status === null) {
                $p->status = ($p->is_published ?? true) ? 'published' : 'draft';   // legacy callers that only set the flag (or nothing)
            } elseif ($p->isDirty('is_published') && ! $p->isDirty('status')) {
                $p->status = $p->is_published ? 'published' : 'draft';   // legacy callers that only set the flag
            }
            $p->is_published = $p->status === 'published';
        });
    }

    public function scopeLive(Builder $q): Builder
    {
        return $q->where('status', 'published')->where(fn ($w) => $w->whereNull('publish_at')->orWhere('publish_at', '<=', now()));
    }

    public function getStateAttribute(): string
    {
        if ($this->status === 'archived') return 'Archived';
        if ($this->status !== 'published') return 'Draft';

        return $this->publish_at && $this->publish_at->isFuture() ? 'Scheduled' : 'Published';
    }
}
