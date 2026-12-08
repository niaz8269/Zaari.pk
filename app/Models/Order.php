<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $guarded = [];

    protected $casts = [
        'placed_at' => 'datetime',
        'delivered_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'cancel_requested_at' => 'datetime',
        'stock_deducted' => 'boolean',
    ];

    public function items() { return $this->hasMany(OrderItem::class); }
    public function user() { return $this->belongsTo(User::class); }
    public function payments() { return $this->hasMany(Payment::class); }
    public function histories() { return $this->hasMany(OrderStatusHistory::class)->latest(); }
    public function returnRequests() { return $this->hasMany(ReturnRequest::class); }

    public function getFullAddressAttribute(): string
    {
        return "{$this->ship_address}, {$this->ship_city}, {$this->ship_province}".($this->ship_postal_code ? " {$this->ship_postal_code}" : '');
    }

    public function canCancel(): bool
    {
        return in_array($this->status, ['pending', 'confirmed', 'processing'], true);
    }

    public function returnWindowOpen(): bool
    {
        if ($this->status !== 'delivered' || ! $this->delivered_at) return false;
        $days = (int) Setting::get('return_window_days', 7);

        return $this->delivered_at->copy()->addDays($days)->isFuture();
    }

    public static function nextNumber(): string
    {
        do {
            $n = 'ZR'.now()->format('ymd').strtoupper(\Illuminate\Support\Str::random(4));
        } while (static::where('number', $n)->exists());

        return $n;
    }
}
