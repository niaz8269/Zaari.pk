<?php

namespace Tests\Feature\StepC;

use App\Models\Category;
use App\Models\Collection;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\User;
use App\Support\Brands;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Showroom\MakesProducts;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase, MakesProducts;

    private function admin(): User
    {
        $u = User::factory()->create();
        $u->forceFill(['role' => 'admin', 'is_active' => true])->save();

        return $u;
    }

    private function robots(string $html): ?string
    {
        return preg_match('/<meta name="robots" content="([^"]*)"/', $html, $m) ? $m[1] : null;
    }

    private function canonical(string $html): ?string
    {
        return preg_match('/<link rel="canonical" href="([^"]*)"/', $html, $m) ? $m[1] : null;
    }

    public function test_category_and_collection_pages_use_their_seo_title_and_description(): void
    {
        $this->stockedProduct();
        Category::create(['name' => 'Boots', 'slug' => 'boots', 'is_active' => true, 'position' => 1, 'meta_title' => 'Buy Boots in Pakistan', 'meta_description' => 'Hand-picked boots, nationwide delivery.']);
        Collection::create(['name' => 'Winter', 'slug' => 'winter', 'is_active' => true, 'position' => 1, 'meta_title' => 'Winter Edit', 'meta_description' => 'Warm pairs.']);

        $this->get('/category/boots')->assertOk()->assertSee('<title>Buy Boots in Pakistan | ZAARI</title>', false)->assertSee('content="Hand-picked boots, nationwide delivery."', false);
        $this->get('/collections/winter')->assertOk()->assertSee('<title>Winter Edit | ZAARI</title>', false);
    }

    public function test_noindex_and_canonical_fields_reach_the_page_head(): void
    {
        $c = Category::create(['name' => 'Boots', 'slug' => 'boots', 'is_active' => true, 'position' => 1, 'seo_noindex' => true, 'canonical_url' => 'https://zaari.pk/shop']);
        $html = $this->get('/category/boots')->assertOk()->getContent();
        $this->assertSame('noindex, nofollow', $this->robots($html));
        $this->assertSame('https://zaari.pk/shop', $this->canonical($html));

        Page::create(['title' => 'Care', 'slug' => 'care', 'content' => '<p>x</p>', 'is_published' => true, 'seo_noindex' => true]);
        $this->assertSame('noindex, nofollow', $this->robots($this->get('/page/care')->getContent()));
        $c->update(['seo_noindex' => false, 'canonical_url' => null]);
        $this->assertNull($this->robots($this->get('/category/boots')->getContent()));
    }

    public function test_sold_out_pair_keeps_its_page_but_leaves_search_and_the_sitemap(): void
    {
        $live = $this->stockedProduct(['slug' => 'live-pair']);
        $sold = $this->stockedProduct(['slug' => 'sold-pair']);
        $sold->variants()->update(['stock' => 0]);
        $hidden = $this->stockedProduct(['slug' => 'hidden-pair', 'seo_noindex' => true]);

        $this->assertNull($this->robots($this->get('/product/live-pair')->assertOk()->getContent()));
        $this->assertSame('noindex, follow', $this->robots($this->get('/product/sold-pair')->assertOk()->getContent()));
        $this->assertSame('noindex, nofollow', $this->robots($this->get('/product/hidden-pair')->assertOk()->getContent()));

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('/product/live-pair', $xml);
        $this->assertStringNotContainsString('/product/sold-pair', $xml);
        $this->assertStringNotContainsString('/product/hidden-pair', $xml);
        $this->assertStringContainsString('<lastmod>', $xml);
    }

    public function test_sitemap_lists_real_images_and_skips_hidden_content(): void
    {
        $p = $this->stockedProduct(['slug' => 'img-pair']);
        \App\Models\ProductImage::create(['product_id' => $p->id, 'path' => 'seed/a.jpg', 'position' => 0]);
        Post::create(['title' => 'Future', 'slug' => 'future', 'content' => 'x', 'published_at' => now()->addDay()]);
        Post::create(['title' => 'Now', 'slug' => 'now', 'content' => 'x', 'published_at' => now()->subDay()]);
        Page::create(['title' => 'Hid', 'slug' => 'hid', 'content' => 'x', 'is_published' => true, 'seo_noindex' => true]);

        $xml = $this->get('/sitemap.xml')->getContent();
        $this->assertStringContainsString('<image:loc>', $xml);
        $this->assertStringContainsString('/journal/now', $xml);
        $this->assertStringNotContainsString('/journal/future', $xml);
        $this->assertStringNotContainsString('/page/hid', $xml);
        simplexml_load_string($xml) ?: $this->fail('sitemap is not valid XML');
    }

    public function test_paginated_listings_have_their_own_canonical(): void
    {
        $this->stockedProduct();
        $this->assertStringEndsWith('/shop', $this->canonical($this->get('/shop')->getContent()));
        $this->assertStringEndsWith('/shop?page=2', $this->canonical($this->get('/shop?page=2')->getContent()));
        $this->assertStringEndsWith('/shop', $this->canonical($this->get('/shop?sort=newest')->getContent()), 'sorting never creates a new canonical');
    }

    public function test_brand_pages_come_only_from_stock_and_thin_ones_stay_noindex(): void
    {
        $this->get('/brand/nike')->assertNotFound();

        $this->stockedProduct(['brand' => 'Nike', 'slug' => 'n1']);
        Brands::forget();
        $html = $this->get('/brand/nike')->assertOk()->assertSee('Footwear by Nike')->getContent();
        $this->assertSame('noindex, nofollow', $this->robots($html), 'one pair is too thin to offer to search engines');
        $this->assertStringNotContainsString('/brand/nike', $this->get('/sitemap.xml')->getContent());

        $this->stockedProduct(['brand' => 'NIKE', 'slug' => 'n2']);
        $this->stockedProduct(['brand' => 'Nike', 'slug' => 'n3']);
        Brands::forget();
        Cache::forget('sitemap.xml');
        $this->assertNull($this->robots($this->get('/brand/nike')->getContent()));
        $this->assertStringContainsString('/brand/nike', $this->get('/sitemap.xml')->getContent());
        $this->get('/brand/Nike')->assertRedirect('/brand/nike');
        $this->get('/product/n1')->assertSee('href="'.url('/brand/nike').'"', false);
    }

    public function test_home_has_website_schema_with_site_search(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('"@type":"WebSite"', $html);
        $this->assertStringContainsString('/search?q={search_term_string}', $html);
    }

    public function test_product_condition_is_new_without_a_sourced_pair(): void
    {
        $this->stockedProduct(['slug' => 'plain']);
        $this->get('/product/plain')->assertSee('NewCondition', false);
    }

    public function test_product_condition_is_used_for_sourced_thrift_pairs(): void
    {
        $p = $this->stockedProduct(['slug' => 'thrift']);
        DB::statement('PRAGMA defer_foreign_keys = ON'); // the test transaction is rolled back, never committed
        DB::table('pairs')->insert(['sku' => 'ZP-1', 'purchase_id' => 1, 'bale_id' => 1, 'status' => 'listed', 'product_id' => $p->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/product/thrift')->assertSee('UsedCondition', false);
    }

    public function test_robots_txt_is_generated_and_points_to_the_sitemap(): void
    {
        $this->assertFileDoesNotExist(public_path('robots.txt'), 'a static file would hide the generated one');
        $r = $this->get('/robots.txt')->assertOk()->getContent();
        $this->assertStringContainsString('Disallow: /admin', $r);
        $this->assertStringContainsString('Disallow: /checkout', $r);
        $this->assertStringContainsString('Sitemap: '.url('/sitemap.xml'), $r);
    }

    public function test_admin_saves_noindex_and_rejects_a_bad_canonical(): void
    {
        $c = Category::create(['name' => 'Boots', 'slug' => 'boots', 'is_active' => true, 'position' => 1]);
        $base = ['name' => 'Boots', 'slug' => 'boots', 'is_active' => 1, 'position' => 1];
        $url = route('admin.resource.update', ['categories', $c->id]);

        $this->actingAs($this->admin())->put($url, $base + ['canonical_url' => 'not a url'])->assertSessionHasErrors('canonical_url');
        $this->put($url, $base + ['seo_noindex' => 1, 'canonical_url' => 'https://zaari.pk/shop', 'meta_title' => 'T'])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertTrue((bool) $c->seo_noindex);
        $this->assertSame('https://zaari.pk/shop', $c->canonical_url);
    }

    public function test_admin_forms_show_the_search_preview(): void
    {
        $this->actingAs($this->admin());
        $c = Category::create(['name' => 'Boots', 'slug' => 'boots', 'is_active' => true, 'position' => 1]);
        $this->get(route('admin.resource.edit', ['categories', $c->id]))->assertOk()->assertSee('data-serp', false)->assertSee('Hide from search engines');
        $this->get(route('admin.products.create'))->assertOk()->assertSee('data-serp', false)->assertSee('name="canonical_url"', false);
    }
}
