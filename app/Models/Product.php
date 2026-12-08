<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'badges' => 'array',
        'specs' => 'array',
        'is_featured' => 'boolean',
        'is_best_seller' => 'boolean',
        'is_trending' => 'boolean',
        'sale_starts_at' => 'datetime',
        'sale_ends_at' => 'datetime',
        'published_at' => 'datetime',
        'rating_avg' => 'float',
    ];

    public function category() { return $this->belongsTo(Category::class); }
    public function categories() { return $this->belongsToMany(Category::class); }
    public function collections() { return $this->belongsToMany(Collection::class)->withPivot('position'); }
    public function sizeGuide() { return $this->belongsTo(SizeGuide::class); }
    public function variants() { return $this->hasMany(ProductVariant::class); }
    public function showroomModel() { return $this->hasOne(\App\Models\ShowroomModel::class); }
    public function images() { return $this->hasMany(ProductImage::class)->orderBy('position'); }
    public function reviews() { return $this->hasMany(Review::class); }
    public function approvedReviews() { return $this->reviews()->where('status', 'approved')->latest(); }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('status', 'active');
    }

    public function getRouteKeyName(): string { return 'slug'; }

    public function onSale(): bool
    {
        if (! $this->sale_price || $this->sale_price >= $this->price) {
            return false;
        }
        if ($this->sale_starts_at && $this->sale_starts_at->isFuture()) {
            return false;
        }
        if ($this->sale_ends_at && $this->sale_ends_at->isPast()) {
            return false;
        }

        return true;
    }

    public function getCurrentPriceAttribute(): int
    {
        return $this->onSale() ? (int) $this->sale_price : (int) $this->price;
    }

    public function getDiscountPercentAttribute(): int
    {
        return $this->onSale() ? (int) round((1 - $this->sale_price / $this->price) * 100) : 0;
    }

    public function getTotalStockAttribute(): int
    {
        return (int) $this->variants->where('is_active', true)->sum('stock');
    }

    public function getInStockAttribute(): bool
    {
        return $this->total_stock > 0;
    }

    public function getPrimaryImageUrlAttribute(): string
    {
        return \App\Support\Media::url($this->images->first()?->path);
    }

    public function getHoverImageUrlAttribute(): ?string
    {
        $second = $this->images->get(1);

        return $second ? \App\Support\Media::url($second->path) : null;
    }

    /** Distinct colour option values across variants (for swatches). */
    public function colorValues()
    {
        return $this->variants->flatMap->optionValues
            ->filter(fn ($v) => $v->type?->slug === 'color')
            ->unique('id')->values();
    }
}
