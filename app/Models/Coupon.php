<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $guarded = [];

    protected $casts = ['starts_at' => 'datetime', 'expires_at' => 'datetime', 'is_active' => 'boolean'];

    public function redemptions() { return $this->hasMany(CouponRedemption::class); }

    /** Returns [discount, freeShipping, errorMessage]. */
    public function evaluate(int $subtotal, ?int $userId = null, ?string $phone = null): array
    {
        if (! $this->is_active) return [0, false, 'This coupon is not active.'];
        if ($this->starts_at && $this->starts_at->isFuture()) return [0, false, 'This coupon is not valid yet.'];
        if ($this->expires_at && $this->expires_at->isPast()) return [0, false, 'This coupon has expired.'];
        if ($this->usage_limit !== null && $this->used_count >= $this->usage_limit) return [0, false, 'This coupon has reached its usage limit.'];
        if ($subtotal < $this->min_subtotal) return [0, false, 'Spend Rs. '.number_format($this->min_subtotal).' or more to use this coupon.'];
        if ($this->per_user_limit !== null && ($userId || $phone)) {
            $used = $this->redemptions()->where(fn ($q) => $userId ? $q->where('user_id', $userId) : $q->where('phone', $phone))->count();
            if ($used >= $this->per_user_limit) return [0, false, 'You have already used this coupon.'];
        }

        return match ($this->type) {
            'percent' => [min((int) floor($subtotal * $this->value / 100), $this->max_discount ?? PHP_INT_MAX), false, null],
            'fixed' => [min($this->value, $subtotal), false, null],
            'free_shipping' => [0, true, null],
            default => [0, false, 'Invalid coupon.'],
        };
    }
}
