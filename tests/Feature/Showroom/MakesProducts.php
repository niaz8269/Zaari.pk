<?php

namespace Tests\Feature\Showroom;

use App\Models\OptionType;
use App\Models\OptionValue;
use App\Models\Product;
use App\Models\ProductVariant;

/** A minimal in-stock product so the virtual store has something to show. */
trait MakesProducts
{
    protected function stockedProduct(array $o = []): Product
    {
        static $n = 0; $n++;
        $p = Product::create(array_merge(['name' => "Showroom shoe $n", 'slug' => "showroom-shoe-$n", 'sku' => "SR-$n", 'brand' => 'Nike', 'price' => 6000, 'status' => 'active', 'published_at' => now()->subDay(), 'is_featured' => true, 'badges' => []], $o));
        $type = OptionType::firstOrCreate(['slug' => 'size'], ['name' => 'Size', 'display' => 'button']);
        $v = ProductVariant::create(['product_id' => $p->id, 'sku' => "SR-$n-42", 'stock' => 2, 'is_active' => true]);
        $v->optionValues()->sync([OptionValue::firstOrCreate(['option_type_id' => $type->id, 'slug' => '42'], ['value' => '42'])->id]);

        return $p;
    }
}
