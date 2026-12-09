<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Brand landing pages are built only from real products. A brand page exists while at least one pair of that
 * brand is in stock, and is offered to search engines only when it has MIN_INDEXED or more (thin pages stay noindex).
 */
class Brands
{
    public const MIN_INDEXED = 3;

    /** @return array<string, array{name: string, names: array<int,string>, count: int}> keyed by slug, in-stock products only */
    public static function all(): array
    {
        return Cache::remember('brands.index', 600, function () {
            $out = [];
            Product::active()->whereNotNull('brand')->where('brand', '!=', '')->with('variants')->get()
                ->filter(fn ($p) => $p->in_stock)
                ->each(function ($p) use (&$out) {
                    $slug = Str::slug($p->brand);
                    if ($slug === '') return;
                    $out[$slug] ??= ['name' => trim($p->brand), 'names' => [], 'count' => 0];
                    $out[$slug]['names'][trim($p->brand)] = trim($p->brand);
                    $out[$slug]['count']++;
                });

            return array_map(fn ($b) => ['name' => $b['name'], 'names' => array_values($b['names']), 'count' => $b['count']], $out);
        });
    }

    public static function find(?string $slug): ?array
    {
        return $slug ? (self::all()[Str::slug($slug)] ?? null) : null;
    }

    public static function indexable(): array
    {
        return array_filter(self::all(), fn ($b) => $b['count'] >= self::MIN_INDEXED);
    }

    public static function forget(): void
    {
        Cache::forget('brands.index');
    }
}
