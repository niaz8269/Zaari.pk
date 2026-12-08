<?php

namespace Tests\Feature\Leads;

use App\Models\Category;
use App\Models\Lead;
use App\Models\OptionType;
use App\Models\OptionValue;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\LeadMatchingService;
use App\Services\LeadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Stage4MatchingTest extends TestCase
{
    use RefreshDatabase;

    protected function user(string $role): User
    {
        $u = User::factory()->create(); $u->forceFill(['role' => $role, 'is_active' => true])->save();

        return $u;
    }

    protected function lead(string $name, array $o = []): Lead
    {
        static $n = 0; $n++;
        [$l] = app(LeadService::class)->capture(array_merge([
            'name' => $name, 'phone_e164' => '+92302555'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'country' => 'PK', 'gender' => null, 'size_uk' => '8',
            'categories' => [], 'brands' => [], 'budget_band' => null, 'marketing_consent' => true,
        ], $o));

        return $l;
    }

    /** @param array<int,int> $stockByEu EU size => stock */
    protected function product(array $attrs, array $stockByEu, string $category = 'Men Sneakers'): Product
    {
        static $n = 0; $n++;
        $p = Product::create(array_merge(['name' => "Test shoe $n", 'slug' => "test-shoe-$n", 'sku' => "TS-$n", 'brand' => 'Nike', 'gender' => 'men', 'price' => 6500, 'status' => 'active'], $attrs));
        $cat = Category::firstOrCreate(['slug' => \Illuminate\Support\Str::slug($category)], ['name' => $category, 'is_active' => true]);
        $p->categories()->sync([$cat->id]);
        $type = OptionType::firstOrCreate(['slug' => 'size'], ['name' => 'Size', 'display' => 'button']);
        foreach ($stockByEu as $eu => $stock) {
            $v = ProductVariant::create(['product_id' => $p->id, 'sku' => "TS-$n-$eu", 'stock' => $stock, 'is_active' => true]);
            $v->optionValues()->sync([OptionValue::firstOrCreate(['option_type_id' => $type->id, 'slug' => (string) $eu], ['value' => (string) $eu])->id]);
        }

        return $p->fresh();
    }

    /** Hand-counted: see the comments on each lead. */
    protected function makeLeads(): array
    {
        $L = [];
        $L['match_full'] = $this->lead('L1', ['size_uk' => '8', 'brands' => ['nike'], 'categories' => ['sneakers'], 'budget_band' => '5000_8000', 'gender' => 'men']);
        $L['match_nopref'] = $this->lead('L2', ['size_uk' => '7']);
        $L['wrong_size'] = $this->lead('L3', ['size_uk' => '9']);                                           // EU 43 has no stock
        $L['wrong_brand'] = $this->lead('L4', ['brands' => ['adidas']]);
        $L['brand_other'] = $this->lead('L5', ['brands' => ['other']]);                                      // "no preference"
        $L['wrong_gender'] = $this->lead('L6', ['gender' => 'women']);
        $L['both_flex'] = $this->lead('L7', ['gender' => 'both', 'budget_band' => 'flexible']);
        $L['too_cheap'] = $this->lead('L8', ['budget_band' => 'under_3000']);
        $L['wrong_cat'] = $this->lead('L9', ['categories' => ['formal']]);
        $L['any_cat'] = $this->lead('L10', ['categories' => ['any']]);
        $L['not_interested'] = $this->lead('L11'); $L['not_interested']->update(['status' => 'not_interested']);
        $L['no_marketing'] = $this->lead('L12', ['size_uk' => '7', 'brands' => ['nike', 'puma'], 'budget_band' => '5000_8000', 'marketing_consent' => false]);
        $L['size_other'] = $this->lead('L13', ['size_uk' => 'other']);
        $L['opted_out'] = $this->lead('L14'); $L['opted_out']->update(['marketing_consent' => false, 'opted_out_at' => now()]);

        return $L;
    }

    protected function names($q): array
    {
        return $q->pluck('name')->sort()->values()->all();
    }

    public function test_matching_follows_the_rules_exactly(): void
    {
        $this->makeLeads();
        $p = $this->product([], [42 => 2, 43 => 0, 40 => 1]);                                                // UK 8 and UK 7 in stock
        $svc = app(LeadMatchingService::class);
        $profile = $svc->profile($p);
        $this->assertEqualsCanonicalizing(['8', '7'], $profile['sizes_uk']);
        $this->assertSame(['nike', ['sneakers'], 'men', 6500], [$profile['brand'], $profile['categories'], $profile['gender'], $profile['price']]);
        $this->assertSame(['L1', 'L10', 'L12', 'L14', 'L2', 'L5', 'L7'], $this->names($svc->query($p)));
        $c = $svc->counts($p);
        $this->assertSame([7, 5], [$c['total'], $c['marketing']]);                                          // L12 never agreed, L14 opted out
        $this->assertSame(['L1', 'L10', 'L2', 'L5', 'L7'], $this->names($svc->reach($svc->query($p))));
    }

    public function test_stock_changes_move_the_match_count(): void
    {
        $this->makeLeads();
        $p = $this->product([], [42 => 0, 43 => 3]);                                                         // only UK 9 in stock now
        $svc = app(LeadMatchingService::class);
        $this->assertSame(['L3'], $this->names($svc->query($p)));
        $p2 = $this->product([], [42 => 0]);
        $this->assertSame(0, $svc->counts($p2)['total']);
        $this->assertTrue($svc->counts($p2)['no_sizes']);
    }

    public function test_budget_edges_brand_and_category_variants(): void
    {
        $this->makeLeads();
        $svc = app(LeadMatchingService::class);
        $edge = $this->product(['price' => 5000, 'sale_price' => null, 'brand' => 'Puma', 'gender' => null], [42 => 1, 40 => 1], 'Formal Shoes');
        // Rs. 5,000 sits in both the 3,000-5,000 and 5,000-8,000 bands. A Puma formal shoe in UK 8 and 7: gender is unset so L6 (women) is not excluded;
        // L1 (Nike only) and L4 (Adidas only) are out on brand, L8 (under Rs. 3,000) on budget; L9 asked for formal; L10 for anything; L12 likes Puma.
        $this->assertSame(['L10', 'L12', 'L14', 'L2', 'L5', 'L6', 'L7', 'L9'], $this->names($svc->query($edge)));
        $sale = $this->product(['price' => 9000, 'sale_price' => 2500, 'brand' => 'Unknown Make', 'gender' => 'women'], [42 => 1]);
        $this->assertSame(2500, $svc->profile($sale)['price']);                                                // the sale price is what customers pay
        // Women's, unknown brand, sneakers category, UK 8 only, Rs. 2,500: L8 (under Rs. 3,000) now fits; L1 (Nike), L4 (Adidas), L9 (formal) and L12 (size 7) do not.
        $this->assertSame(['L10', 'L14', 'L5', 'L6', 'L7', 'L8'], $this->names($svc->query($sale)));
    }

    public function test_unrecognised_brand_and_category_only_match_leads_without_those_preferences(): void
    {
        $this->makeLeads();
        $svc = app(LeadMatchingService::class);
        $p = $this->product(['brand' => 'Local Maker', 'gender' => null, 'price' => 6500], [42 => 1], 'Mystery Shoes');
        $this->assertNull($svc->profile($p)['brand']);
        $this->assertSame([], $svc->profile($p)['categories']);
        foreach ($this->names($svc->query($p)) as $name) $this->assertNotContains($name, ['L4', 'L9', 'L12', 'L1']);   // L1 wants Nike + sneakers, so it is skipped
    }

    public function test_product_page_shows_the_count_and_the_matches_page_lists_people(): void
    {
        $this->makeLeads();
        $p = $this->product([], [42 => 2, 40 => 1]);
        $mgr = $this->user('manager');
        $this->actingAs($mgr)->get("/admin/products/{$p->id}/edit")->assertOk()->assertSee('7')->assertSee('customer(s) match this product')->assertSee('5 agreed to WhatsApp updates')->assertSee('View matching customers');
        $page = $this->actingAs($mgr)->get("/admin/products/{$p->id}/matching-customers")->assertOk();
        $page->assertSee('7 customer(s) match this product')->assertSee('L1')->assertSee('L12')->assertDontSee('>L3<', false)->assertDontSee('>L4<', false)->assertSee('wa.me/92302555')->assertSee('Opted out');
        $this->assertCount(5, $this->actingAs($mgr)->get("/admin/products/{$p->id}/matching-customers?reach=marketing")->assertOk()->viewData('leads')->items());
        $this->assertCount(7, $page->viewData('leads')->items());
    }

    public function test_matching_screens_need_lead_permission(): void
    {
        $p = $this->product([], [42 => 1]);
        $this->get("/admin/products/{$p->id}/matching-customers")->assertRedirect();
        $this->actingAs(User::factory()->create())->get("/admin/products/{$p->id}/matching-customers")->assertForbidden();
        $this->actingAs($this->user('staff'))->get("/admin/products/{$p->id}/matching-customers")->assertForbidden();
        $this->actingAs($this->user('admin'))->get("/admin/products/{$p->id}/matching-customers")->assertOk();
    }
}
