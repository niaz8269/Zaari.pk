<?php

namespace Database\Seeders;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Collection;
use App\Models\OptionValue;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Setting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Attaches stand-in photography (Unsplash, free licence; see images/manifest.txt) to the demo
 * catalogue so the site can be reviewed with real pictures. Replace everything in admin before launch.
 * Idempotent: only touches demo SKUs and records that have no image or a seed image.
 */
class DemoImageSeeder extends Seeder
{
    protected function put(string $name): ?string
    {
        $src = __DIR__."/images/{$name}.jpg";
        if (! is_file($src)) return null;
        $path = "seed/{$name}.jpg";
        if (! Storage::disk('public')->exists($path)) Storage::disk('public')->put($path, file_get_contents($src));

        return $path;
    }

    public function run(): void
    {
        $products = [
            'ZR-SNK-001' => ['black' => ['bls0', 'bls1', 'bls2'], 'white' => ['wls11', 'suede0', 'suede1']],
            'ZR-SNK-002' => ['tan' => ['suede2', 'beige5', 'craft2'], 'navy' => ['navy0', 'navy1', 'navy2']],
            'ZR-FRM-001' => ['black' => ['box5', 'box7'], 'brown' => ['brox0', 'brox2', 'brox6']],
            'ZR-LFR-001' => ['brown' => ['bll1', 'bll3', 'bll0'], 'black' => ['bl4', 'bl7', 'bl8']],
            'ZR-SND-001' => ['tan' => ['ls8', 'ls2', 'ls4'], 'brown' => ['ls1', 'ls6', 'ls3']],
            'ZR-FLT-001' => ['black' => ['bl10', 'bl9', 'bf6'], 'beige' => ['bf2', 'bf4', 'bf3']],
            'ZR-HLS-001' => ['black' => ['bhh0', 'bhh4', 'bhh6'], 'gold' => ['gh9', 'gh0', 'gh6']],
            'ZR-SNK-003' => ['white' => ['suede1', 'suede0', 'wls11'], 'beige' => ['beige8', 'beige6', 'beige5']],
        ];
        $colors = OptionValue::whereHas('type', fn ($t) => $t->where('slug', 'color'))->get()->keyBy('slug');

        foreach ($products as $sku => $byColor) {
            $product = Product::where('sku', $sku)->first();
            if (! $product) continue;
            // Only replace placeholders / earlier seed images; never touch images uploaded in admin.
            if ($product->images()->where('path', 'not like', 'placeholder:%')->where('path', 'not like', 'seed/%')->exists()) continue;
            $product->images()->delete();
            $pos = 0;
            foreach ($byColor as $color => $names) {
                foreach ($names as $name) {
                    if (! ($path = $this->put($name))) continue;
                    ProductImage::create([
                        'product_id' => $product->id,
                        'color_value_id' => $colors[$color]->id ?? null,
                        'path' => $path,
                        'alt' => $product->name.' in '.($colors[$color]->value ?? $color),
                        'position' => $pos++,
                    ]);
                }
            }
        }

        $set = function ($model, string $name, string $column = 'image') {
            if ($model && (! $model->{$column} || str_starts_with($model->{$column}, 'seed/')) && ($path = $this->put($name))) {
                $model->update([$column => $path]);
            }
        };

        foreach ([
            'men' => 'men0', 'women' => 'women1', 'men-sneakers' => 'bls2', 'men-formal-shoes' => 'men5',
            'men-loafers' => 'bll11', 'men-sandals-chappals' => 'ls8', 'women-flats' => 'bf4',
            'women-heels' => 'bhh4', 'women-sneakers' => 'beige8',
        ] as $slug => $name) {
            $set(Category::where('slug', $slug)->first(), $name);
        }
        foreach (['new-arrivals' => 'men6', 'everyday-essentials' => 'suede0', 'occasion-wear' => 'gh6'] as $slug => $name) {
            $set(Collection::where('slug', $slug)->first(), $name);
        }

        $hero = Banner::where('placement', 'hero')->orderBy('position')->first();
        $set($hero, 'men3');
        $set($hero, 'box5', 'image_mobile');
        $promos = Banner::where('placement', 'promo')->orderBy('position')->get();
        $set($promos[0] ?? null, 'hero-men');
        $set($promos[1] ?? null, 'hero-women');

        $story = Setting::get('brand_story_image');
        if ((! $story || str_starts_with($story, 'seed/')) && ($path = $this->put('craft0'))) {
            Setting::put('brand_story_image', $path);
        }
    }
}
