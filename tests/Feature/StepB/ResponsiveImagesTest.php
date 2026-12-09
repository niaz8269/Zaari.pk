<?php

namespace Tests\Feature\StepB;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\ImageService;
use App\Support\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResponsiveImagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        ini_set('memory_limit', '512M'); // GD works on full-size bitmaps
        Storage::fake('public');
        Cache::flush();
    }

    public function test_upload_writes_smaller_copies_and_srcset_lists_them(): void
    {
        $path = ImageService::store(UploadedFile::fake()->image('a.jpg', 2400, 1800), 'products/1');

        foreach ([480, 800, 1200] as $w) {
            Storage::disk('public')->assertExists(ImageService::variantPath($path, $w));
        }
        $set = Media::srcset($path);
        $this->assertStringContainsString(' 480w', $set);
        $this->assertStringContainsString(' 1200w', $set);
        $this->assertStringContainsString(' 1600w', $set, 'original (downscaled to 1600) is the largest candidate');
        $this->assertStringContainsString('srcset="', Media::set($path, '50vw'));
    }

    public function test_small_images_get_no_larger_copies(): void
    {
        $path = ImageService::store(UploadedFile::fake()->image('s.jpg', 700, 500), 'products/1');

        Storage::disk('public')->assertExists(ImageService::variantPath($path, 480));
        Storage::disk('public')->assertMissing(ImageService::variantPath($path, 800));
        $this->assertSame(Media::url($path), Media::small($path, 800), 'falls back to the original when no copy is big enough');
    }

    public function test_no_srcset_for_placeholders_external_and_svg(): void
    {
        foreach (['placeholder:ccc', 'https://x.test/a.jpg', '/img/a.jpg', 'brand/logo.svg', null] as $p) {
            $this->assertSame('', Media::set($p, '50vw'));
        }
    }

    public function test_variants_are_never_made_from_variants_and_are_idempotent(): void
    {
        $path = ImageService::store(UploadedFile::fake()->image('a.jpg', 2400, 1800), 'products/1');

        $this->assertSame(0, ImageService::makeVariants(ImageService::variantPath($path, 480)));
        $this->assertSame(0, ImageService::makeVariants($path), 'existing copies are kept');
    }

    public function test_backfill_command_covers_existing_images(): void
    {
        $cat = Category::create(['name' => 'Boots', 'slug' => 'boots', 'is_active' => true, 'position' => 1]);
        $up = UploadedFile::fake()->image('o.jpg', 1500, 1000);
        Storage::disk('public')->put('seed/old.jpg', file_get_contents($up->getRealPath()));
        $cat->forceFill(['image' => 'seed/old.jpg'])->save();

        $this->artisan('zaari:image-variants')->assertSuccessful();

        Storage::disk('public')->assertExists('seed/old.w480.webp');
        Storage::disk('public')->assertExists('seed/old.w800.webp');
        Storage::disk('public')->assertExists('seed/old.w1200.webp');
    }

    public function test_product_card_and_gallery_use_srcset(): void
    {
        $p = Product::create(['name' => 'Test Shoe', 'slug' => 'test-shoe', 'sku' => 'T-1', 'price' => 9000, 'status' => 'active']);
        $path = ImageService::store(UploadedFile::fake()->image('a.jpg', 2000, 2500), 'products/'.$p->id);
        ProductImage::create(['product_id' => $p->id, 'path' => $path, 'position' => 0]);
        Cache::flush();

        $html = $this->get('/shop')->assertOk()->getContent();
        $this->assertStringContainsString('sizes="(min-width:1024px) 23vw, 48vw"', $html);
        $this->assertStringContainsString(ImageService::variantPath($path, 480), str_replace('\/', '/', urldecode($html)));

        $this->get(route('product.show', $p->slug))->assertOk()->assertSee('data-gallery-main', false)->assertSee('52vw', false);
    }
}
