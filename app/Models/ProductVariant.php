<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductVariant extends Model
{
    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];

    public function product() { return $this->belongsTo(Product::class); }
    public function optionValues() { return $this->belongsToMany(OptionValue::class, 'option_value_product_variant', 'product_variant_id', 'option_value_id'); }
    public function movements() { return $this->hasMany(InventoryMovement::class); }

    public function option(string $typeSlug): ?OptionValue
    {
        return $this->optionValues->first(fn ($v) => $v->type?->slug === $typeSlug);
    }

    public function getSizeAttribute(): ?string { return $this->option('size')?->value; }
    public function getColorAttribute(): ?string { return $this->option('color')?->value; }

    public function getOnSaleAttribute(): bool
    {
        if ($this->sale_price !== null) {
            return $this->sale_price < ($this->price ?? $this->product->price);
        }

        return $this->product->onSale();
    }

    public function getBasePriceAttribute(): int
    {
        return (int) ($this->price ?? $this->product->price);
    }

    public function getCurrentPriceAttribute(): int
    {
        if ($this->sale_price !== null && $this->sale_price < $this->base_price) {
            return (int) $this->sale_price;
        }
        if ($this->price !== null && $this->price !== $this->product->price) {
            return $this->base_price; // variant has its own fixed price
        }

        return $this->product->current_price;
    }

    public function getLabelAttribute(): string
    {
        return $this->optionValues->sortBy('option_type_id')->pluck('value')->implode(' / ');
    }

    public function isLow(): bool
    {
        return $this->stock > 0 && $this->stock <= $this->low_stock_threshold;
    }
}
