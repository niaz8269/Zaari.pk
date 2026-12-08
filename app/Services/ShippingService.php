<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\ShippingRate;

class ShippingService
{
    /** Returns ['rate' => int, 'name' => string, 'eta_min' => int, 'eta_max' => int, 'free' => bool, 'free_over' => int] */
    public function quote(?string $province, ?string $city, int $subtotal): array
    {
        $rate = ShippingRate::where('is_active', true)
            ->where(fn ($q) => $q->whereNull('province')->orWhere('province', $province))
            ->where(fn ($q) => $q->whereNull('city')->orWhere('city', $city))
            ->orderByDesc('priority')->orderByRaw('city is null')->orderByRaw('province is null')
            ->first();

        $amount = $rate?->rate ?? (int) Setting::get('default_shipping_rate', 300);
        $freeOver = $rate?->free_over ?? (int) Setting::get('free_shipping_over', 5000);
        $free = $freeOver > 0 && $subtotal >= $freeOver;

        return [
            'rate' => $free ? 0 : (int) $amount,
            'name' => $rate?->name ?? 'Standard delivery',
            'eta_min' => $rate?->eta_min ?? 3,
            'eta_max' => $rate?->eta_max ?? 6,
            'free' => $free,
            'free_over' => $freeOver,
        ];
    }

    public function etaText(array $quote): string
    {
        return "Delivery in {$quote['eta_min']}–{$quote['eta_max']} working days";
    }
}
