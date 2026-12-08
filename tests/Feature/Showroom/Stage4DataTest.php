<?php

namespace Tests\Feature\Showroom;

use App\Models\Category;
use App\Models\OptionType;
use App\Models\OptionValue;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Services\ShowroomService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class Stage4DataTest extends TestCase
{
    use RefreshDatabase;

    protected int $n = 0;

    protected function product(array $o = [], array $stock = ['42' => 2], int $images = 2, array $extra = []): Product
    {
        $this->n++;
        $p = Product::create(array_merge(['name' => "Shoe {$this->n}", 'slug' => "shoe-{$this->n}", 'sku' => "SH-{$this->n}", 'brand' => 'Nike', 'price' => 6000, 'status' => 'active', 'published_at' => now()->subDays(100), 'badges' => []], $o));
        $type = OptionType::firstOrCreate(['slug' => 'size'], ['name' => 'Size', 'display' => 'button']);
        foreach ($stock as $size => $qty) {
            $v = ProductVariant::create(['product_id' => $p->id, 'sku' => "SH-{$this->n}-$size", 'stock' => $qty, 'is_active' => true]);
            $v->optionValues()->sync([OptionValue::firstOrCreate(['option_type_id' => $type->id, 'slug' => (string) $size], ['value' => (string) $size, 'position' => (int) $size])->id]);
        }
        for ($i = 0; $i < $images; $i++) ProductImage::create(['product_id' => $p->id, 'path' => "placeholder:d8d0c{$i}", 'alt' => "photo $i", 'position' => $i]);

        return $p->fresh();
    }

    protected function titles(): array
    {
        return collect(app(ShowroomService::class)->payload()['departments'])->pluck('title')->all();
    }

    protected function names(string $key): array
    {
        $d = collect(app(ShowroomService::class)->payload()['departments'])->firstWhere('key', $key);

        return $d ? collect($d['products'])->pluck('name')->all() : [];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_with_no_stock_there_are_no_departments_and_visitors_are_told_so(): void
    {
        $this->assertSame([], $this->titles());
        $r = $this->get('/virtual-store')->assertOk()->assertSee('being restocked')->assertDontSee('Enter Showroom')->assertSee('Continue Shopping');
        $this->getJson('/virtual-store/data')->assertOk()->assertJson(['departments' => []]);
    }

    public function test_brand_departments_use_the_real_brand_column(): void
    {
        $a = $this->product(['name' => 'Nike Air', 'brand' => 'Nike']); $b = $this->product(['name' => 'nike lower', 'brand' => 'NIKE']);
        $c = $this->product(['name' => 'Adidas Samba', 'brand' => 'Adidas']); $d = $this->product(['name' => 'NB 574', 'brand' => 'New Balance']); $this->product(['name' => 'No brand', 'brand' => null]);
        $this->assertEqualsCanonicalizing(['Nike Air', 'nike lower'], $this->names('nike'));
        $this->assertSame(['Adidas Samba'], $this->names('adidas'));
        $this->assertSame(['NB 574'], $this->names('new-balance'));
        $this->assertSame([], $this->names('puma'));
        $this->assertNotContains('Puma', $this->titles());                           // empty departments are not shown
    }

    public function test_new_arrivals_only_has_recent_products_newest_first(): void
    {
        $this->product(['name' => 'Old', 'published_at' => now()->subDays(60)]);
        $this->product(['name' => 'Mid', 'published_at' => now()->subDays(10)]);
        $this->product(['name' => 'Fresh', 'published_at' => now()->subDay()]);
        $this->assertSame(['Fresh', 'Mid'], $this->names('new-arrivals'));
    }

    public function test_premium_finds_are_featured_or_grade_a(): void
    {
        $this->product(['name' => 'Featured', 'is_featured' => true]); $this->product(['name' => 'Grade A pair', 'badges' => ['Pre-owned', 'Grade A'], 'price' => 9000]);
        $this->product(['name' => 'Grade B pair', 'badges' => ['Pre-owned', 'Grade B']]); $this->product(['name' => 'Plain']);
        $this->assertSame(['Grade A pair', 'Featured'], $this->names('premium-finds'));                     // highest price first
    }

    public function test_keyword_departments_read_category_name_and_type(): void
    {
        $cat = Category::create(['name' => 'Running Shoes', 'slug' => 'running-shoes', 'is_active' => true]);
        $this->product(['name' => 'Road Racer', 'category_id' => $cat->id]);
        $this->product(['name' => 'Court King', 'specs' => ['Type' => 'Sports / running']]);
        $this->product(['name' => 'Daily Sneaker']);
        $this->product(['name' => 'Formal Oxford', 'brand' => 'Bata']);
        $this->assertEqualsCanonicalizing(['Road Racer', 'Court King'], $this->names('running'));
        $this->assertSame(['Court King'], $this->names('sports'));
        $this->assertSame(['Daily Sneaker'], $this->names('casual-sneakers'));
    }

    public function test_best_deals_are_only_real_current_sales(): void
    {
        $this->product(['name' => 'On sale', 'price' => 8000, 'sale_price' => 6000]);
        $this->product(['name' => 'Bigger saving', 'price' => 10000, 'sale_price' => 6000]);
        $this->product(['name' => 'Expired', 'price' => 8000, 'sale_price' => 5000, 'sale_ends_at' => now()->subDay()]);
        $this->product(['name' => 'Starts later', 'price' => 8000, 'sale_price' => 5000, 'sale_starts_at' => now()->addDay()]);
        $this->product(['name' => 'Not cheaper', 'price' => 8000, 'sale_price' => 8000]);
        $this->assertSame(['Bigger saving', 'On sale'], $this->names('best-deals'));
        $d = collect(app(ShowroomService::class)->payload()['departments'])->firstWhere('key', 'best-deals')['products'][0];
        $this->assertSame([6000, 10000, true], [$d['price'], $d['original'], $d['on_sale']]);
    }

    public function test_unavailable_products_never_appear(): void
    {
        $this->product(['name' => 'Draft', 'status' => 'draft']); $this->product(['name' => 'Archived', 'status' => 'archived']);
        $deleted = $this->product(['name' => 'Deleted']); $deleted->delete();
        $this->product(['name' => 'Sold out'], ['42' => 0]);
        $inactive = $this->product(['name' => 'Only inactive variant']); $inactive->variants()->update(['is_active' => false]);
        $this->product(['name' => 'Fine']);
        $this->assertSame(['Fine'], $this->names('nike'));
    }

    public function test_payload_describes_real_data_and_leaks_nothing_internal(): void
    {
        $p = $this->product(['name' => 'Air Max', 'brand' => 'Nike', 'price' => 7500, 'badges' => ['Pre-owned', 'Grade B'], 'specs' => ['Condition' => 'B']], ['40' => 1, '42' => 3], 8);
        $d = app(ShowroomService::class)->describe($p->load('images', 'variants.optionValues.type'));
        $this->assertSame(['Air Max', 'Nike', 7500, null, 'B', true, 4, true], [$d['name'], $d['brand'], $d['price'], $d['original'], $d['grade'], $d['preowned'], $d['units'], $d['in_stock']]);
        $this->assertSame('B: good', $d['grade_label']);
        $this->assertSame([['40', 1], ['42', 3]], collect($d['sizes'])->map(fn ($s) => [$s['size'], $s['stock']])->all());
        $this->assertCount(6, $d['images']);                                         // at most six photos
        $this->assertSame(route('product.show', 'shoe-1'), $d['url']);
        $json = json_encode($d);
        foreach (['cost', 'allocated', 'landed', 'purchase', 'supplier', 'admin_note', 'meta_description'] as $bad) $this->assertStringNotContainsString($bad, strtolower($json));
    }

    public function test_a_department_holds_at_most_its_slot_count(): void
    {
        for ($i = 0; $i < 16; $i++) $this->product(['name' => "Nike $i"]);
        $this->assertCount(13, $this->names('nike'));
    }

    public function test_availability_is_live_while_the_data_is_briefly_cached(): void
    {
        $p = $this->product(['name' => 'Last pair'], ['42' => 1]);
        $this->getJson('/virtual-store/data')->assertOk();
        $this->getJson('/virtual-store/availability?ids='.$p->id)->assertOk()->assertJsonPath('items.0.available', true)->assertJsonPath('items.0.units', 1)->assertJsonPath('items.0.sizes.0.size', '42');
        $p->variants()->update(['stock' => 0]);                                      // sold
        $this->assertSame(['Last pair'], $this->names('nike'));                      // cached listing may still show it for up to a minute...
        $this->getJson('/virtual-store/availability?ids='.$p->id)->assertJsonPath('items.0.available', false)->assertJsonPath('items.0.units', 0);   // ...but the live check says sold
        $p->update(['status' => 'draft']);
        $this->getJson('/virtual-store/availability?ids='.$p->id)->assertJsonPath('items.0.available', false);
        $this->getJson('/virtual-store/availability?ids=999999,abc,0')->assertOk()->assertJsonPath('items.0.available', false)->assertJsonCount(1, 'items');
        $this->assertStringContainsString('no-store', $this->getJson('/virtual-store/availability?ids=1')->headers->get('Cache-Control'));
    }

    public function test_availability_caps_the_number_of_ids_and_data_is_cached(): void
    {
        $ids = implode(',', range(1, 200));
        $this->getJson("/virtual-store/availability?ids=$ids")->assertOk()->assertJsonCount(60, 'items');
        $this->product(['name' => 'First']);
        $this->getJson('/virtual-store/data');
        $this->product(['name' => 'Second']);
        $this->assertSame(['First'], $this->names('nike'));                          // served from the short cache
        Cache::forget(ShowroomService::CACHE_KEY);
        $this->assertEqualsCanonicalizing(['First', 'Second'], $this->names('nike'));
    }

    public function test_the_landing_page_lists_real_products_as_plain_links(): void
    {
        $p = $this->product(['name' => 'Crawlable Nike', 'price' => 6500]);
        $r = $this->get('/virtual-store')->assertOk()->assertSee('Enter Showroom')->assertSee('Crawlable Nike')->assertSee(route('product.show', $p->slug), false)->assertSee('Rs. 6,500');
        $r->assertSee('The Nike wall')->assertDontSee('Puma');                        // Puma has no stock, so it is not listed
    }

    public function test_the_showroom_can_be_switched_off_for_the_endpoints_too(): void
    {
        config(['showroom.enabled' => false]);
        $this->getJson('/virtual-store/data')->assertNotFound();
        $this->getJson('/virtual-store/availability?ids=1')->assertNotFound();
    }
}
