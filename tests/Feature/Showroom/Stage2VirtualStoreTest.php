<?php

namespace Tests\Feature\Showroom;

use App\Models\Banner;
use App\Models\HomepageSection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Stage2VirtualStoreTest extends TestCase
{
    use RefreshDatabase, MakesProducts;

    public function test_the_landing_page_offers_the_three_choices_and_lists_departments_in_plain_html(): void
    {
        $this->stockedProduct();                                                  // featured, new, Nike: lands in three departments
        $r = $this->get('/virtual-store')->assertOk();
        $r->assertSee('Step inside ZAARI.')->assertSee('Enter Showroom')->assertSee('Explore Collections')->assertSee('Continue Shopping')
            ->assertSee('Optional. The normal shop is always available.');
        foreach (['New Arrivals', 'Premium Finds', 'Nike'] as $t) $r->assertSee($t);                                  // crawlable without JavaScript
        $r->assertDontSee('Adidas');                                                                                // departments with no stock are not listed
        $r->assertSee(route('collections.index'), false)->assertSee(route('shop'), false);
        $r->assertSee('Virtual Store | ZAARI', false)->assertSee('rel="canonical"', false);
        $r->assertSee('sr-stage', false)->assertSee('aria-label="Exit showroom"', false)->assertSee('Skip intro')->assertSee('Normal shop');   // exit is always present
    }

    public function test_only_the_tiny_loader_is_on_the_page_never_the_3d_code(): void
    {
        $html = $this->get('/virtual-store')->getContent();
        $this->assertStringContainsString('showroom-loader', $html);
        foreach (glob(public_path('build/assets/showroom-*.js')) as $f) {
            if (! str_contains($f, 'showroom-loader')) $this->assertStringNotContainsString(basename($f), $html, 'the heavy 3D chunk must not be referenced by the page');
        }
        foreach (['/', '/shop', '/cart', '/collections'] as $u) $this->get($u)->assertDontSee('showroom-loader');   // other pages are untouched
    }

    public function test_the_showroom_can_be_switched_off(): void
    {
        config(['showroom.enabled' => false]);
        $this->get('/virtual-store')->assertNotFound();
        HomepageSection::create(['type' => 'hero', 'position' => 1, 'is_active' => true]);
        Banner::create(['placement' => 'hero', 'title' => 'Fresh arrivals', 'is_active' => true]);
        $this->get('/')->assertOk()->assertDontSee('Step inside ZAARI');
    }

    public function test_the_homepage_teaser_links_to_the_virtual_store_without_loading_any_3d_code(): void
    {
        HomepageSection::create(['type' => 'hero', 'position' => 1, 'is_active' => true]);
        Banner::create(['placement' => 'hero', 'title' => 'Fresh arrivals', 'is_active' => true]);
        $r = $this->get('/')->assertOk()->assertSee('Step inside ZAARI.')->assertSee('Enter the showroom')->assertSee(route('virtual-store'), false)->assertSee('the normal shop is always here');
        $r->assertDontSee('showroom-loader');
    }

    public function test_brand_assets_used_by_the_scene_exist(): void
    {
        foreach (['brand/zaari-wordmark-gold.png', 'brand/zaari-wordmark-gold.svg', 'brand/zaari-wordmark-white.svg', 'brand/zaari-symbol-gold.svg'] as $f) $this->assertFileExists(public_path($f));
    }

    /** Performance budget from the architecture document: lazy 3D chunk under 280 KB gzip, loader under 60 KB, main bundle untouched. */
    public function test_bundle_budgets(): void
    {
        $dir = public_path('build/assets');
        $size = fn (string $glob) => collect(glob("$dir/$glob"))->map(fn ($f) => strlen(gzencode(file_get_contents($f), 6)))->first();
        if (! glob("$dir/showroom-*.js")) $this->markTestSkipped('Assets are not built.');
        $heavy = collect(glob("$dir/showroom-*.js"))->reject(fn ($f) => str_contains($f, 'showroom-loader'))->map(fn ($f) => strlen(gzencode(file_get_contents($f), 6)))->first();
        $this->assertLessThan(280 * 1024, $heavy, 'lazy 3D chunk (three + gsap + scene) gzip size');
        $this->assertLessThan(60 * 1024, $size('showroom-loader-*.js'), 'loader gzip size');
        $this->assertLessThan(40 * 1024, $size('app-*.js'), 'main storefront bundle must stay small');
    }
}
