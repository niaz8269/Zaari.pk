<?php

namespace Tests\Feature\Leads;

use App\Models\Lead;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OptionType;
use App\Models\OptionValue;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\LeadConversionService;
use App\Services\LeadInsightsService;
use App\Services\LeadService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class Stage6ConversionTest extends TestCase
{
    use RefreshDatabase;

    protected int $seq = 0;

    protected function user(string $role = 'manager'): User
    {
        $u = User::factory()->create(); $u->forceFill(['role' => $role, 'is_active' => true])->save();

        return $u;
    }

    protected function lead(string $name, string $phone, array $o = [], ?string $createdAgo = null): Lead
    {
        [$l] = app(LeadService::class)->capture(array_merge(['name' => $name, 'phone_e164' => $phone, 'country' => 'PK', 'size_uk' => '8', 'marketing_consent' => true], $o));
        if ($createdAgo) $l->forceFill(['created_at' => now()->modify($createdAgo)])->save();

        return $l->fresh();
    }

    protected function order(string $phone, int $total, string $status = 'delivered', ?int $userId = null, ?string $at = null): Order
    {
        $o = Order::create(['number' => 'ZA-T'.(++$this->seq).Str::random(4), 'user_id' => $userId, 'phone' => $phone, 'customer_name' => 'Buyer', 'ship_name' => 'Buyer', 'ship_phone' => $phone, 'ship_province' => 'Punjab', 'ship_city' => 'Lahore', 'ship_address' => 'House 1, Street 2',
            'subtotal' => $total, 'total' => $total, 'payment_method' => 'cod', 'status' => $status, 'tracking_token' => Str::random(30)]);
        if ($at) $o->forceFill(['created_at' => now()->modify($at)])->save();

        return $o->fresh();
    }

    protected function item(Order $o, Product $p, int $qty): void
    {
        OrderItem::create(['order_id' => $o->id, 'product_id' => $p->id, 'name' => $p->name, 'sku' => $p->sku.'-'.$o->id, 'unit_price' => $p->price, 'original_price' => $p->price, 'quantity' => $qty, 'total' => $p->price * $qty]);
    }

    protected function product(string $brand, int $price, array $stockByEu): Product
    {
        $p = Product::create(['name' => "$brand shoe ".(++$this->seq), 'slug' => 'shoe-'.$this->seq, 'sku' => 'SH-'.$this->seq, 'brand' => $brand, 'price' => $price, 'status' => 'active']);
        $type = OptionType::firstOrCreate(['slug' => 'size'], ['name' => 'Size', 'display' => 'button']);
        foreach ($stockByEu as $eu => $stock) {
            $v = ProductVariant::create(['product_id' => $p->id, 'sku' => "SH-{$this->seq}-$eu", 'stock' => $stock, 'is_active' => true]);
            $v->optionValues()->sync([OptionValue::firstOrCreate(['option_type_id' => $type->id, 'slug' => (string) $eu], ['value' => (string) $eu])->id]);
        }

        return $p;
    }

    // ---------------- attribution ----------------

    public function test_a_guest_order_with_the_same_whatsapp_number_converts_the_lead(): void
    {
        $lead = $this->lead('Ayesha', '+923001112222');
        $order = $this->order('03001112222', 4500, 'pending');
        app(LeadConversionService::class)->forOrder($order);
        $lead->refresh();
        $this->assertSame(['converted', $order->id, 'phone'], [$lead->status, $lead->first_order_id, $lead->conversion_basis]);
        $this->assertNotNull($lead->converted_at);
        $this->assertContains('converted', $lead->activities()->pluck('type')->all());
        $st = app(LeadConversionService::class)->stats($lead);
        $this->assertSame([1, 4500], [$st['orders'], $st['spend']]);
        $order2 = $this->order('03001112222', 1500, 'delivered');
        app(LeadConversionService::class)->forOrder($order2);
        $this->assertSame([2, 6000, $order->id], [app(LeadConversionService::class)->stats($lead->fresh())['orders'], app(LeadConversionService::class)->stats($lead->fresh())['spend'], $lead->fresh()->first_order_id]);
        $this->assertSame(1, $lead->activities()->where('type', 'converted')->count());                    // recorded once
    }

    public function test_weak_matches_are_never_attributed(): void
    {
        $lead = $this->lead('Bilal', '+923011112222', [], '-5 days');
        $this->order('03021112222', 9000);                                                                   // different number
        $before = $this->order('03011112222', 3000, 'delivered', null, '-20 days');                          // placed before he signed up
        $this->order('03011112222', 2000, 'cancelled');                                                      // cancelled
        $this->order('03011112222', 2500, 'returned');                                                       // returned
        $svc = app(LeadConversionService::class);
        $svc->refresh($lead);
        $this->assertSame(['new', null, null], [$lead->fresh()->status, $lead->fresh()->first_order_id, $lead->fresh()->conversion_basis]);
        $this->assertSame([0, 0], [$svc->stats($lead->fresh())['orders'], $svc->stats($lead->fresh())['spend']]);
        $this->assertSame(4, Order::count());
    }

    public function test_registering_with_the_same_phone_links_the_account_and_later_orders_match_by_account(): void
    {
        $lead = $this->lead('Chand', '+923021112222');
        $this->post('/register', ['name' => 'Chand Khan', 'email' => 'chand@example.com', 'phone' => '0302 1112222', 'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123'])->assertRedirect();
        $user = User::where('email', 'chand@example.com')->firstOrFail();
        $this->assertSame($user->id, $lead->fresh()->user_id);
        $this->assertContains('linked', $lead->activities()->pluck('type')->all());
        $this->assertSame('new', $lead->fresh()->status);                                                    // an account is not a purchase
        $o = $this->order('03029999999', 8000, 'confirmed', $user->id);                                      // placed with a different phone but on his account
        app(LeadConversionService::class)->forOrder($o);
        $this->assertSame(['converted', 'account'], [$lead->fresh()->status, $lead->fresh()->conversion_basis]);
    }

    public function test_cancelling_the_only_order_removes_the_conversion_and_a_new_order_restores_it(): void
    {
        $lead = $this->lead('Dana', '+923031112222');
        $o1 = $this->order('03031112222', 3000, 'pending');
        $svc = app(LeadConversionService::class); $orders = app(OrderService::class);
        $svc->forOrder($o1);
        $this->assertSame('converted', $lead->fresh()->status);
        $orders->changeStatus($o1->fresh(), 'cancelled');
        $lead->refresh();
        $this->assertSame(['interested', null, null], [$lead->status, $lead->first_order_id, $lead->converted_at]);
        $o2 = $this->order('03031112222', 5000, 'pending');
        $svc->forOrder($o2);
        $this->assertSame(['converted', $o2->id], [$lead->fresh()->status, $lead->fresh()->first_order_id]);
        $this->assertSame(3, $lead->activities()->where('type', 'converted')->count());                      // first purchase, removal after the cancel, new purchase
    }

    public function test_a_manual_converted_status_is_not_undone_by_refresh(): void
    {
        $lead = $this->lead('Eman', '+923041112222');
        $lead->update(['status' => 'converted', 'converted_at' => now()]);                                   // staff marked it by hand (e.g. sold in person)
        app(LeadConversionService::class)->refresh($lead);
        $this->assertSame('converted', $lead->fresh()->status);
        $this->assertNull($lead->fresh()->first_order_id);
    }

    public function test_real_checkout_converts_the_lead(): void
    {
        $p = $this->product('Nike', 6500, [42 => 3]);
        $lead = $this->lead('Faisal', '+923051112222');
        $u = User::factory()->create();
        $this->actingAs($u)->postJson('/cart/add', ['variant_id' => $p->variants()->first()->id, 'quantity' => 1])->assertOk();
        $this->actingAs($u)->post('/checkout', ['customer_name' => 'Faisal', 'email' => 'f@example.com', 'phone' => '0305 1112222', 'ship_province' => 'Punjab', 'ship_city' => 'Lahore', 'ship_address' => 'House 1, Street 2, Gulberg', 'payment_method' => 'cod', 'terms' => '1'])->assertSessionHasNoErrors();
        $lead->refresh();
        $this->assertSame('converted', $lead->status);
        $this->assertNotNull($lead->first_order_id);
        $this->assertSame(Order::latest('id')->first()->id, $lead->first_order_id);
        $order = Order::latest('id')->first();
        app(OrderService::class)->changeStatus($order, 'cancelled');
        $this->assertSame('interested', $lead->fresh()->status);                                             // the real cancel path un-converts
    }

    // ---------------- reports ----------------

    public function test_conversion_report_matches_hand_calculation(): void
    {
        $A = $this->lead('A', '+923061110001', ['brands' => ['nike'], 'budget_band' => '5000_8000', 'utm_campaign' => 'summer', 'source' => 'website_popup'], '-10 days');
        $B = $this->lead('B', '+923061110002', ['brands' => ['adidas'], 'budget_band' => '3000_5000', 'utm_campaign' => 'summer', 'source' => 'instagram'], '-10 days');
        $C = $this->lead('C', '+923061110003', ['brands' => ['nike', 'adidas'], 'budget_band' => '5000_8000', 'source' => 'website_popup'], '-10 days');
        $D = $this->lead('D', '+923061110004', ['brands' => [], 'budget_band' => null, 'source' => 'instagram'], '-10 days');
        $E = $this->lead('E', '+923061110005', ['brands' => ['puma'], 'budget_band' => '5000_8000', 'utm_campaign' => 'summer', 'source' => 'website_popup'], '-10 days');
        $svc = app(LeadConversionService::class);
        foreach ([$this->order('03061110001', 7000), $this->order('03061110001', 3000), $this->order('03061110003', 5000, 'pending'), $this->order('03061110004', 4000, 'cancelled'), $this->order('03069999999', 6000)] as $o) $svc->forOrder($o);

        [$a, $b] = app(LeadInsightsService::class)->range(now()->subDays(29)->toDateString(), now()->toDateString());
        $r = app(LeadInsightsService::class)->conversion($a, $b);
        $o = $r['overall'];
        $this->assertSame([5, 2, 40.0, 15000, 0, 2, 10.0], [$o['leads'], $o['converted'], $o['rate'], $o['revenue'], $o['by_account'], $o['by_phone'], (float) $o['avg_days']]);
        $row = fn (string $group, string $key) => collect($r[$group])->firstWhere('key', $key);
        $this->assertSame([3, 2, 66.7, 15000], array_values(\Illuminate\Support\Arr::only($row('source', 'website_popup'), ['leads', 'converted', 'rate', 'revenue'])));
        $this->assertSame([2, 0, 0.0, 0], array_values(\Illuminate\Support\Arr::only($row('source', 'instagram'), ['leads', 'converted', 'rate', 'revenue'])));
        $this->assertSame([3, 1, 33.3, 10000], array_values(\Illuminate\Support\Arr::only($row('campaign', 'summer'), ['leads', 'converted', 'rate', 'revenue'])));
        $this->assertSame([2, 1, 50.0, 5000], array_values(\Illuminate\Support\Arr::only($row('campaign', '(none)'), ['leads', 'converted', 'rate', 'revenue'])));
        $this->assertSame([2, 2, 100.0, 15000], array_values(\Illuminate\Support\Arr::only($row('brand', 'nike'), ['leads', 'converted', 'rate', 'revenue'])));
        $this->assertSame([2, 1, 50.0, 5000], array_values(\Illuminate\Support\Arr::only($row('brand', 'adidas'), ['leads', 'converted', 'rate', 'revenue'])));
        $this->assertSame([1, 0], [$row('brand', 'puma')['leads'], $row('brand', 'puma')['converted']]);
        $this->assertSame([3, 2, 66.7, 15000], array_values(\Illuminate\Support\Arr::only($row('budget', '5000_8000'), ['leads', 'converted', 'rate', 'revenue'])));

        $page = $this->actingAs($this->user())->get('/admin/lead-conversion')->assertOk();
        $page->assertSee('Conversion by source')->assertSee('Conversion by preferred brand')->assertSee('40%')->assertSee('15,000')->assertSee('Nothing else is attributed');
    }

    public function test_demand_insights_match_hand_calculation(): void
    {
        $mk = function (string $n, string $ph, array $o, string $ago) { static $i = 0; return $this->lead($n, '+92307111'.str_pad((string) (++$i), 4, '0', STR_PAD_LEFT), $o, $ago); };
        $now = fn (...$a) => $mk($a[0], '', $a[1], '-5 days');
        // current period: 8 leads
        $mk('c1', '', ['size_uk' => '8', 'brands' => ['nike'], 'categories' => ['running'], 'budget_band' => '5000_8000', 'gender' => 'men'], '-5 days');
        $mk('c2', '', ['size_uk' => '8', 'brands' => ['nike', 'adidas'], 'categories' => ['running', 'sneakers'], 'budget_band' => '5000_8000', 'gender' => 'men'], '-6 days');
        $mk('c3', '', ['size_uk' => '8', 'brands' => ['nike'], 'categories' => ['sneakers'], 'budget_band' => '3000_5000', 'gender' => 'women'], '-7 days');
        $mk('c4', '', ['size_uk' => '9', 'brands' => ['puma'], 'categories' => ['running'], 'budget_band' => '5000_8000', 'gender' => 'men'], '-8 days');
        $mk('c5', '', ['size_uk' => '7', 'brands' => ['nike'], 'categories' => ['running'], 'budget_band' => '8000_12000', 'gender' => 'women'], '-9 days');
        $mk('c6', '', ['size_uk' => '8', 'brands' => [], 'categories' => [], 'budget_band' => null, 'gender' => null], '-10 days');
        $mk('c7', '', ['size_uk' => '10', 'brands' => ['adidas'], 'categories' => ['sports'], 'budget_band' => '5000_8000', 'gender' => 'both'], '-11 days');
        $mk('c8', '', ['size_uk' => 'other', 'brands' => ['other'], 'categories' => ['any'], 'budget_band' => 'flexible', 'gender' => 'men'], '-12 days');
        // previous period (the 30 days before): 4 leads
        $mk('p1', '', ['size_uk' => '8', 'brands' => ['nike'], 'categories' => ['running'], 'budget_band' => '5000_8000', 'gender' => 'men'], '-35 days');
        $mk('p2', '', ['size_uk' => '8', 'brands' => ['nike'], 'categories' => ['running'], 'budget_band' => '5000_8000', 'gender' => 'men'], '-40 days');
        $mk('p3', '', ['size_uk' => '9', 'brands' => ['puma'], 'categories' => ['running'], 'budget_band' => '3000_5000', 'gender' => 'men'], '-45 days');
        $mk('p4', '', ['size_uk' => '7', 'brands' => ['adidas'], 'categories' => ['casual'], 'budget_band' => '3000_5000', 'gender' => 'women'], '-50 days');

        // shelf: Nike, UK 8 x2 and UK 9 x1. Orders: 2 Nike units delivered, 5 cancelled (must not count as sold).
        $nike = $this->product('Nike', 7000, [42 => 2, 43 => 1]);
        $this->item($this->order('03990000001', 14000, 'delivered'), $nike, 2);
        $this->item($this->order('03990000002', 35000, 'cancelled'), $nike, 5);

        $svc = app(LeadInsightsService::class);
        [$a, $b, $pa, $pb] = $svc->range(now()->subDays(29)->toDateString(), now()->toDateString());
        $d = $svc->demand($a, $b, $pa, $pb);
        $this->assertSame([8, 4], [$d['total'], $d['prev_total']]);
        $by = fn (string $g) => collect($d[$g])->keyBy('key');
        $this->assertSame([4, 50.0, 2, 100.0], [$by('sizes')['8']['n'], $by('sizes')['8']['pct'], $by('sizes')['8']['prev'], $by('sizes')['8']['change']]);
        $this->assertSame('8', $d['sizes'][0]['key']);                                                        // ranked by leads; ties fall back to the label
        $this->assertSame([4, 2, 1], [$by('brands')['nike']['n'], $by('brands')['adidas']['n'], $by('brands')['puma']['n']]);
        $this->assertSame([4, 2, 1, 1], [$by('categories')['running']['n'], $by('categories')['sneakers']['n'], $by('categories')['sports']['n'], $by('categories')['any']['n']]);
        $this->assertSame(3, $by('categories')['running']['prev']);
        $this->assertSame(33.0, (float) $by('categories')['running']['change']);
        $this->assertSame([4, 1, 1, 1], [$by('budgets')['5000_8000']['n'], $by('budgets')['3000_5000']['n'], $by('budgets')['8000_12000']['n'], $by('budgets')['flexible']['n']]);
        $this->assertSame([4, 2, 1], [$by('genders')['men']['n'], $by('genders')['women']['n'], $by('genders')['both']['n']]);
        $this->assertSame(2, $d['sales_by_brand']['nike']);                                                  // delivered units only; the cancelled order is excluded
        $this->assertSame(8, array_sum($d['weekly']));                                                       // the weekly series adds up to every lead in the period

        // unfulfilled demand: waiting leads = all 12 (none converted); shelf has 2 units of UK 8 and 1 of UK 9, all Nike
        $g = collect($d['gaps']['sizes'])->keyBy('key');
        $this->assertSame([[6, 2, 4], [2, 1, 1], [2, 0, 2], [1, 0, 1]], [[$g['8']['waiting'], $g['8']['in_stock'], $g['8']['gap']], [$g['9']['waiting'], $g['9']['in_stock'], $g['9']['gap']], [$g['7']['waiting'], $g['7']['in_stock'], $g['7']['gap']], [$g['10']['waiting'], $g['10']['in_stock'], $g['10']['gap']]]);
        $this->assertSame('8', $d['gaps']['sizes'][0]['key']);
        $gb = collect($d['gaps']['brands'])->keyBy('key');
        $this->assertSame([[6, 3, 3], [3, 0, 3], [2, 0, 2]], [[$gb['nike']['waiting'], $gb['nike']['in_stock'], $gb['nike']['gap']], [$gb['adidas']['waiting'], $gb['adidas']['in_stock'], $gb['adidas']['gap']], [$gb['puma']['waiting'], $gb['puma']['in_stock'], $gb['puma']['gap']]]);

        $text = implode(' | ', $d['sentences']);
        foreach (['UK 8 is the most requested size (4 of 8 leads, 50%)', 'Nike is the most requested brand (4 leads)', 'Rs. 5,000–8,000 (4 leads, 50%)', 'Running Shoes is the most requested category (4 leads)',
            'Interest in Running Shoes (category) is up 33% on the previous period (3 → 4 leads)', 'UK 8 has the biggest shortfall: 6 leads are waiting and 2 unit(s) are in stock'] as $s) $this->assertStringContainsString($s, $text);

        $page = $this->actingAs($this->user())->get('/admin/lead-demand?from='.now()->subDays(29)->toDateString().'&to='.now()->toDateString())->assertOk();
        $page->assertSee('This is interest, not sales')->assertSee('Unfulfilled demand right now')->assertSee('Most requested sizes')->assertSee('UK 8 is the most requested size');
    }

    public function test_empty_period_and_date_range_handling(): void
    {
        $svc = app(LeadInsightsService::class);
        [$a, $b, $pa, $pb] = $svc->range('2020-01-01', '2020-01-31');
        $d = $svc->demand($a, $b, $pa, $pb);
        $this->assertSame(0, $d['total']);
        $this->assertStringContainsString('No leads signed up', $d['sentences'][0]);
        [$a2, $b2] = $svc->range('2026-02-10', '2026-02-01');                                                // reversed dates are put the right way round
        $this->assertTrue($a2->lt($b2));
        $this->actingAs($this->user())->get('/admin/lead-demand?from=nonsense')->assertSessionHasErrors('from');
        $this->actingAs($this->user())->get('/admin/lead-demand')->assertOk()->assertSee('No leads signed up');
    }

    public function test_lead_profile_shows_conversion_and_access_is_limited(): void
    {
        $lead = $this->lead('Gul', '+923081112222');
        $o = $this->order('03081112222', 4200, 'delivered');
        app(LeadConversionService::class)->forOrder($o);
        $this->actingAs($this->user())->get("/admin/leads/{$lead->id}")->assertOk()->assertSee('Conversion')->assertSee($o->number)->assertSee('matched by phone number')->assertSee('Rs. 4,200');
        foreach (['/admin/lead-demand', '/admin/lead-conversion'] as $u) {
            $this->actingAs($this->user('staff'))->get($u)->assertForbidden();
            $this->actingAs(User::factory()->create())->get($u)->assertForbidden();
            $this->actingAs($this->user('admin'))->get($u)->assertOk();
        }
    }
}
