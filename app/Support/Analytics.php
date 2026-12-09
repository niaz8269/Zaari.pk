<?php

namespace App\Support;

use App\Models\Product;

/** Builds the page-event data the analytics script reads. Only product facts, prices and order numbers; never personal data. */
class Analytics
{
    public static function item(Product $p, array $extra = []): array
    {
        $cat = $p->relationLoaded('category') ? $p->category : null;

        return array_filter(['item_id' => (string) ($p->sku ?: $p->id), 'item_name' => $p->name, 'item_brand' => $p->brand, 'item_category' => $cat?->name, 'price' => (int) $p->current_price] + $extra, fn ($v) => $v !== null && $v !== '');
    }
}
