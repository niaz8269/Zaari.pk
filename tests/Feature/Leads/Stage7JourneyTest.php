<?php

namespace Tests\Feature\Leads;

use App\Models\Category;
use App\Models\Lead;
use App\Models\LeadCampaign;
use App\Models\LeadMessage;
use App\Models\OptionType;
use App\Models\OptionValue;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\LeadMatchingService;
use App\Services\LeadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The whole brief, in order, through the screens and routes real people use:
 * visitor -> popup -> lead saved -> admin sees it -> filters -> new matching product -> matching customers
 * -> permitted campaign -> customer buys -> lead linked and conversion recorded -> reports.
 */
class Stage7JourneyTest extends TestCase
{
    use RefreshDatabase;

    protected function staff(string $role): User
    {
        $u = User::factory()->create(); $u->forceFill(['role' => $role, 'is_active' => true])->save();

        return $u;
    }

    protected function payload(array $o = []): array
    {
        return array_merge([
            'name' => 'Sana Malik', 'country' => 'PK', 'phone' => '0345 1234567', 'gender' => 'men', 'size_uk' => '8', 'categories' => ['sneakers'], 'brands' => ['nike'], 'budget_band' => '5000_8000',
            'contact_consent' => true, 'marketing_consent' => true, 'landing_page' => '/', 'website' => '', 'ft' => Crypt::encryptString((string) (time() - 30)),
        ], $o);
    }

    public function test_the_complete_customer_journey(): void
    {
        Http::fake();                                                       // proves nothing is sent to WhatsApp automatically
        $admin = $this->staff('admin'); $manager = $this->staff('manager'); $floor = $this->staff('staff');

        // ===== 1-2. A visitor opens the homepage and the popup is there =====
        $this->get('/')->assertOk()->assertSee('Your Next Favourite Pair Starts Here.', false)->assertSee('Join ZAARI &amp; Get First Access', false);

        // ===== 3-4. The visitor submits their preferences; the lead is saved =====
        $this->postJson('/leads', $this->payload())->assertOk()->assertCookie('zaari_lead');
        $sana = Lead::firstOrFail();
        $this->assertSame(['+923451234567', '8', '5000_8000', 'new', 'website_popup', true], [$sana->phone_e164, $sana->size_uk, $sana->budget_band, $sana->status, $sana->source, $sana->canReceiveMarketing()]);
        $this->withUnencryptedCookie('zaari_lead', '1')->get('/')->assertDontSee('Your Next Favourite Pair Starts Here.', false);   // not shown again to someone who joined

        // other people already on the list (hand-counted below)
        $people = [
            ['Omar', '+923451110001', ['size_uk' => '8', 'brands' => ['nike'], 'budget_band' => '5000_8000', 'categories' => ['sneakers']]],        // matches the new product, agreed
            ['Pari', '+923451110002', ['size_uk' => '7', 'brands' => [], 'budget_band' => null, 'categories' => []]],                                   // matches (UK 7 in stock), agreed
            ['Qasim', '+923451110003', ['size_uk' => '8', 'brands' => ['adidas']]],                                                                       // wrong brand
            ['Rida', '+923451110004', ['size_uk' => '8', 'brands' => ['nike'], 'marketing_consent' => false]],                                           // matches but never agreed to marketing
            ['Saad', '+923451110005', ['size_uk' => '10', 'brands' => ['nike']]],                                                                         // size not in stock
            ['Tariq', '+923451110006', ['size_uk' => '8', 'brands' => ['nike'], 'budget_band' => 'under_3000']],                                         // too cheap
        ];
        foreach ($people as [$n, $ph, $o]) app(LeadService::class)->capture(array_merge(['name' => $n, 'phone_e164' => $ph, 'country' => 'PK', 'categories' => [], 'brands' => [], 'marketing_consent' => true], $o));
        $this->assertSame(7, Lead::count());

        // ===== 5. The admin sees the new lead =====
        $this->actingAs($admin)->get('/admin/leads')->assertOk()->assertSee('Sana Malik')->assertSee($sana->lead_code)->assertSee('UK 8')->assertSee('Nike');
        $this->actingAs($admin)->get("/admin/leads/{$sana->id}")->assertOk()->assertSee('Agreed')->assertSee('Form submissions (1)');

        // ===== 6. The admin filters by brand, size and budget =====
        $filtered = $this->actingAs($admin)->get('/admin/leads?'.http_build_query(['brand' => 'nike', 'size' => '8', 'budget' => '5000_8000']))->assertOk()->viewData('leads')->pluck('name')->sort()->values()->all();
        $this->assertSame(['Omar', 'Sana Malik'], $filtered);
        $this->actingAs($admin)->get('/admin/lead-segments?'.http_build_query(['brand' => ['nike'], 'size' => ['8'], 'budget' => ['5000_8000']]))->assertOk()->assertSee('2 matching lead(s)');

        // ===== 7. The admin adds a new product that matches =====
        $cat = Category::create(['name' => 'Men Sneakers', 'slug' => 'men-sneakers', 'is_active' => true]);
        $size = OptionType::create(['name' => 'Size', 'slug' => 'size', 'display' => 'button']);
        $eu42 = OptionValue::create(['option_type_id' => $size->id, 'value' => '42', 'slug' => '42']);
        $eu40 = OptionValue::create(['option_type_id' => $size->id, 'value' => '40', 'slug' => '40']);
        $this->actingAs($manager)->post('/admin/products', ['name' => 'Nike Court Classic', 'sku' => 'NK-COURT-1', 'brand' => 'Nike', 'gender' => 'men', 'category_id' => $cat->id, 'price' => 6500, 'status' => 'active',
            'gen_sizes' => [$eu42->id, $eu40->id], 'gen_stock' => 2])->assertSessionHasNoErrors();
        $product = Product::where('sku', 'NK-COURT-1')->firstOrFail();
        $this->assertSame(2, $product->variants()->count());

        // ===== 8. The system identifies the matching customers =====
        $svc = app(LeadMatchingService::class);
        // Matches: Sana (UK 8, Nike, in budget), Omar (same), Pari (UK 7, no other preferences), Rida (matches too, but never agreed to marketing).
        // Not matched: Qasim (wants Adidas), Saad (UK 10 not in stock), Tariq (budget under Rs. 3,000).
        $this->assertSame(['Omar', 'Pari', 'Rida', 'Sana Malik'], $svc->query($product)->pluck('name')->sort()->values()->all());
        $this->actingAs($manager)->get("/admin/products/{$product->id}/edit")->assertOk()->assertSee('4')->assertSee('customer(s) match this product')->assertSee('3 agreed to WhatsApp updates');
        $this->actingAs($manager)->get("/admin/products/{$product->id}/matching-customers")->assertOk()->assertSee('Sana Malik')->assertSee('Rida')->assertDontSee('Qasim')->assertDontSee('Saad')->assertDontSee('Tariq')
            ->assertSee('Start a campaign for the 3 who agreed');

        // ===== 9. The admin starts a permitted campaign (no WhatsApp API configured: manual mode) =====
        $this->actingAs($floor)->get('/admin/campaigns')->assertForbidden();
        $this->actingAs($manager)->post('/admin/campaigns', ['name' => 'Nike Court Classic is here', 'product_id' => $product->id])->assertRedirect();
        $camp = LeadCampaign::firstOrFail();
        $this->assertSame([4, 3, 'draft'], [$camp->audience_total, $camp->audience_reached, $camp->status]);
        $this->actingAs($manager)->post("/admin/campaigns/{$camp->id}/launch", [])->assertSessionHasErrors('confirm');
        $this->actingAs($manager)->post("/admin/campaigns/{$camp->id}/launch", ['confirm' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['Omar', 'Pari', 'Sana Malik'], LeadMessage::with('lead')->get()->pluck('lead.name')->sort()->values()->all());            // Rida never agreed
        $this->assertSame(['manual_pending'], LeadMessage::pluck('status')->unique()->values()->all());
        $m = LeadMessage::where('lead_id', $sana->id)->firstOrFail();
        $this->actingAs($manager)->get("/admin/campaigns/{$camp->id}")->assertOk()->assertSee('Manual mode')->assertSee('wa.me/923451234567')->assertSee(rawurlencode('Nike Court Classic'), false);
        $this->actingAs($manager)->post("/admin/campaigns/{$camp->id}/messages/{$m->id}/sent")->assertSessionHasNoErrors();
        $this->assertSame('manual_sent', $m->fresh()->status);
        $this->assertNull($m->fresh()->delivered_at);                                                       // sent by hand is never "delivered"
        Http::assertNothingSent();

        // ===== 10. The customer visits the website and buys =====
        auth()->logout();
        $this->get('/product/'.$product->slug)->assertOk()->assertSee('Nike Court Classic');
        $variant = $product->variants()->whereHas('optionValues', fn ($q) => $q->where('value', '42'))->firstOrFail();
        $buyer = User::factory()->create(['phone' => null]);
        $this->actingAs($buyer)->postJson('/cart/add', ['variant_id' => $variant->id, 'quantity' => 1])->assertOk();
        $this->actingAs($buyer)->post('/checkout', ['customer_name' => 'Sana Malik', 'email' => 'sana@example.com', 'phone' => '0345 1234567', 'ship_province' => 'Punjab', 'ship_city' => 'Lahore',
            'ship_address' => 'House 5, Street 9, DHA', 'payment_method' => 'cod', 'terms' => '1'])->assertSessionHasNoErrors();
        $order = Order::latest('id')->firstOrFail();
        $this->assertSame(1, $variant->fresh()->stock === 1 ? 1 : 0);

        // ===== 11. The lead is linked to the purchase and the conversion is recorded =====
        $sana->refresh();
        $this->assertSame(['converted', $order->id, 'phone'], [$sana->status, $sana->first_order_id, $sana->conversion_basis]);
        $this->assertContains('converted', $sana->activities()->pluck('type')->all());
        $this->assertNull(Lead::where('name', 'Omar')->first()->first_order_id);                            // nobody else was credited
        $this->actingAs($admin)->get("/admin/leads/{$sana->id}")->assertOk()->assertSee('matched by phone number')->assertSee($order->number)->assertSee('Rs. '.number_format($order->total));
        $conv = app(\App\Services\LeadInsightsService::class);
        [$a, $b] = $conv->range(now()->subDays(29)->toDateString(), now()->toDateString());
        $r = $conv->conversion($a, $b)['overall'];
        $this->assertSame([7, 1, (int) $order->total], [$r['leads'], $r['converted'], $r['revenue']]);
        $this->actingAs($admin)->get('/admin/lead-conversion')->assertOk()->assertSee(number_format($order->total));
        $this->actingAs($admin)->get('/admin/lead-demand')->assertOk()->assertSee('This is interest, not sales');
    }

    public function test_the_negative_paths_of_the_journey(): void
    {
        $post = fn (array $o) => $this->postJson('/leads', $this->payload($o));

        // duplicates update the one record and keep history
        $post([])->assertOk();
        $post(['name' => 'Sana M.', 'phone' => '+92 345 1234567', 'size_uk' => '9', 'brands' => ['puma']])->assertOk();
        $this->assertSame(1, Lead::count());
        $lead = Lead::first();
        $this->assertSame(['Sana M.', '9', ['puma'], 2], [$lead->name, $lead->size_uk, $lead->brand_keys, $lead->submissions()->count()]);

        // invalid numbers, missing consent, bad choices
        foreach ([['phone' => '123'], ['phone' => 'not a number'], ['phone' => '0211 9999999'], ['contact_consent' => false], ['size_uk' => ''], ['name' => 'X']] as $bad) $post($bad)->assertStatus(422);
        $this->assertSame(1, Lead::count());

        // spam: honeypot, instant submit, forged timestamp
        $post(['phone' => '0346 0000001', 'website' => 'http://spam'])->assertOk();
        $post(['phone' => '0346 0000002', 'ft' => Crypt::encryptString((string) time())])->assertOk();
        $post(['phone' => '0346 0000003', 'ft' => 'forged'])->assertOk();
        $this->assertSame(1, Lead::count());

        // marketing is separate from contact consent, and opt-out is final until the person ticks again
        $post(['phone' => '0346 0000009', 'marketing_consent' => false])->assertOk();
        $this->assertFalse(Lead::where('phone_e164', '+923460000009')->first()->canReceiveMarketing());
        $link = Lead::first()->opt_out_token;
        $this->get("/whatsapp-optout/$link")->assertOk();
        $this->assertFalse(Lead::first()->canReceiveMarketing());

        // admin areas are closed to everyone without permission
        $urls = ['/admin/leads', '/admin/lead-segments', '/admin/campaigns', '/admin/lead-demand', '/admin/lead-conversion', '/admin/leads/export'];
        foreach ($urls as $u) $this->get($u)->assertRedirect();                                              // guests first
        foreach ($urls as $u) {
            $this->actingAs(User::factory()->create())->get($u)->assertForbidden();
            $this->actingAs($this->staff('staff'))->get($u)->assertForbidden();
        }
    }
}
