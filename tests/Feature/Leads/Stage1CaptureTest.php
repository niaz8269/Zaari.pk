<?php

namespace Tests\Feature\Leads;

use App\Models\Lead;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class Stage1CaptureTest extends TestCase
{
    use RefreshDatabase;

    protected function payload(array $o = []): array
    {
        return array_merge([
            'name' => 'Ayesha Khan', 'country' => 'PK', 'phone' => '0300 1234567', 'gender' => 'women', 'size_uk' => '6',
            'categories' => ['sneakers', 'running'], 'brands' => ['nike', 'adidas'], 'budget_band' => '5000_8000',
            'contact_consent' => true, 'marketing_consent' => true, 'landing_page' => '/?utm_campaign=x', 'website' => '',
            'ft' => Crypt::encryptString((string) (time() - 30)),
        ], $o);
    }

    protected function join(array $o = [])
    {
        return $this->postJson('/leads', $this->payload($o));
    }

    public function test_phone_normaliser(): void
    {
        foreach (['0300 1234567', '03001234567', '+92 300 1234567', '0092-300-1234567', '923001234567', '300-1234567'] as $in) $this->assertSame('+923001234567', Phone::e164($in, 'PK'), $in);
        $this->assertSame('+971501234567', Phone::e164('050 123 4567', 'AE'));
        $this->assertSame('+447911123456', Phone::e164('+44 7911 123456', 'PK'));
        foreach (['abc', '', '0300123', '+92 211 1234567', '12345', '+1234567890123456'] as $bad) $this->assertNull(Phone::e164($bad, 'PK'), $bad);
        $this->assertSame('03001234567', Phone::local('+923001234567'));
        $this->assertNull(Phone::local('+447911123456'));
        $this->assertSame('••••••4567', Phone::mask('+923001234567'));
    }

    public function test_valid_submission_creates_lead_with_everything_recorded(): void
    {
        $this->join()->assertOk()->assertCookie('zaari_lead');
        $l = Lead::with(['categories', 'brands', 'submissions', 'activities'])->firstOrFail();
        $this->assertSame('+923001234567', $l->phone_e164);
        $this->assertSame('LD-'.str_pad((string) $l->id, 6, '0', STR_PAD_LEFT), $l->lead_code);
        $this->assertSame(['women', '6', '5000_8000', 'new', 'website_popup'], [$l->gender, $l->size_uk, $l->budget_band, $l->status, $l->source]);
        $this->assertEqualsCanonicalizing(['sneakers', 'running'], $l->category_keys);
        $this->assertEqualsCanonicalizing(['nike', 'adidas'], $l->brand_keys);
        $this->assertTrue($l->canReceiveMarketing());
        $this->assertNotNull($l->contact_consent_at);
        $this->assertSame(config('leads.consent_version'), $l->consent_version);
        $this->assertCount(1, $l->submissions);
        $this->assertSame('/', $l->landing_page);
        $this->assertStringNotContainsString('1234567', json_encode($l->submissions->first()->payload)); // number is masked in history payload
        $this->assertSame(['consent', 'submitted'], $l->activities->pluck('type')->sort()->values()->all());
    }

    public function test_duplicate_phone_updates_preferences_and_keeps_history(): void
    {
        $this->join()->assertOk();
        $first = Lead::firstOrFail();
        $this->join(['phone' => '+92 300 1234567', 'name' => 'Ayesha K.', 'size_uk' => '7', 'brands' => ['puma'], 'categories' => ['formal'], 'budget_band' => '12000_plus', 'marketing_consent' => false, 'landing_page' => '/shop'])->assertOk();
        $this->assertSame(1, Lead::count());
        $l = Lead::with('submissions')->first();
        $this->assertSame($first->id, $l->id);
        $this->assertSame(['Ayesha K.', '7', '12000_plus'], [$l->name, $l->size_uk, $l->budget_band]);
        $this->assertSame(['puma'], $l->brand_keys);
        $this->assertSame(['formal'], $l->category_keys);
        $this->assertCount(2, $l->submissions);
        $this->assertSame('website_popup', $l->source);
        $this->assertSame('/', $l->landing_page);                     // first touch preserved
        $this->assertTrue($l->canReceiveMarketing());                  // not ticking again does not withdraw consent
        $this->assertContains('resubmitted', $l->activities->pluck('type')->all());
    }

    public function test_opted_out_lead_is_not_silently_regranted(): void
    {
        $this->join()->assertOk();
        $l = Lead::first();
        $this->get('/whatsapp-optout/'.$l->opt_out_token)->assertOk()->assertSee("opted out");
        $this->assertFalse($l->fresh()->canReceiveMarketing());
        $this->join(['marketing_consent' => false])->assertOk();
        $this->assertFalse($l->fresh()->canReceiveMarketing());       // resubmitting without a tick keeps the opt-out
        $this->join(['marketing_consent' => true])->assertOk();
        $this->assertTrue($l->fresh()->canReceiveMarketing());         // an explicit tick is a fresh consent
        $this->assertNull($l->fresh()->opted_out_at);
        $this->get('/whatsapp-optout/bogus')->assertNotFound();
    }

    public function test_marketing_consent_is_separate_from_contact_consent(): void
    {
        $this->join(['marketing_consent' => false])->assertOk();
        $l = Lead::first();
        $this->assertNotNull($l->contact_consent_at);
        $this->assertFalse($l->canReceiveMarketing());
        $this->assertNull($l->marketing_consent_at);
        $this->join(['contact_consent' => false, 'phone' => '0311 7654321'])->assertStatus(422)->assertJsonValidationErrors('contact_consent');
        $this->assertSame(1, Lead::count());
    }

    public function test_validation_rejects_bad_input(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        foreach ([
            ['phone' => 'abc'], ['phone' => '0211 1234567'], ['phone' => '03001'], ['name' => ''], ['name' => 'X'], ['name' => 'A<script>'], ['size_uk' => ''], ['size_uk' => '99'],
            ['gender' => 'robot'], ['categories' => ['bogus']], ['brands' => ['bogus']], ['budget_band' => '1'], ['country' => 'ZZ'],
        ] as $bad) {
            $this->join($bad)->assertStatus(422);
        }
        $this->assertSame(0, Lead::count());
        $this->join(['size_uk' => 'other', 'gender' => null, 'categories' => [], 'brands' => [], 'budget_band' => null])->assertOk();   // optional parts really are optional
        $this->assertSame(1, Lead::count());
    }

    public function test_spam_is_silently_dropped(): void
    {
        $this->join(['website' => 'http://spam.example'])->assertOk();
        $this->join(['ft' => Crypt::encryptString((string) time())])->assertOk();            // filled in under 4 seconds
        $this->join(['ft' => 'tampered'])->assertOk();
        $this->join(['ft' => Crypt::encryptString((string) (time() - 86400 * 9))])->assertOk(); // stale token
        $this->assertSame(0, Lead::count());
    }

    public function test_per_number_and_per_ip_rate_limits(): void
    {
        for ($i = 0; $i < 5; $i++) $this->join()->assertOk();
        $this->join()->assertStatus(429);
        $this->assertSame(5, Lead::firstOrFail()->submissions()->count());
        \Illuminate\Support\Facades\RateLimiter::clear('lead-phone:'.sha1('+923001234567'));
        for ($i = 0; $i < 12; $i++) $this->join(['phone' => '03'.str_pad((string) (100000000 + $i), 9, '0', STR_PAD_LEFT)]);
        $this->join(['phone' => '03219999999'])->assertStatus(429);
    }

    public function test_lead_links_to_an_account_only_by_exact_phone(): void
    {
        $u = User::factory()->create(['phone' => '03001234567']);
        $this->join()->assertOk();
        $this->assertSame($u->id, Lead::first()->user_id);
        $this->join(['phone' => '0322 1111111'])->assertOk();
        $this->assertNull(Lead::where('phone_e164', '+923221111111')->first()->user_id);
        User::factory()->create(['phone' => '03331111111']); User::factory()->create(['phone' => '03331111111']);   // ambiguous: never guess
        $this->join(['phone' => '0333 1111111'])->assertOk();
        $this->assertNull(Lead::where('phone_e164', '+923331111111')->first()->user_id);
    }

    public function test_international_number_is_accepted_and_kept_separate(): void
    {
        $this->join(['country' => 'GB', 'phone' => '07911 123456'])->assertOk();
        $this->assertSame('+447911123456', Lead::firstOrFail()->phone_e164);
        $this->assertSame('GB', Lead::first()->country_code);
    }

    public function test_deleted_lead_is_restored_on_return_not_duplicated(): void
    {
        $this->join()->assertOk();
        Lead::first()->delete();
        $this->join()->assertOk();
        $this->assertSame(1, Lead::withTrashed()->count());
        $this->assertNotNull(Lead::first());
    }

    public function test_joined_visitors_never_see_the_popup_or_the_link(): void
    {
        \App\Models\HomepageSection::create(['type' => 'hero', 'position' => 1, 'is_active' => true]);
        \App\Models\Banner::create(['placement' => 'hero', 'title' => 'Fresh arrivals', 'link' => '/shop', 'is_active' => true]);
        $this->withUnencryptedCookie('zaari_lead', '1')->get('/')->assertOk()->assertDontSee('Your Next Favourite Pair Starts Here.', false)->assertDontSee('Get first access to new arrivals');
    }

    public function test_popup_appears_only_on_home_for_new_visitors(): void
    {
        $this->get('/')->assertOk()->assertSee('Your Next Favourite Pair Starts Here.', false)->assertSee('Join ZAARI &amp; Get First Access', false)->assertSee('name="website"', false);
        \App\Models\HomepageSection::create(['type' => 'hero', 'position' => 1, 'is_active' => true]);
        \App\Models\Banner::create(['placement' => 'hero', 'title' => 'Fresh arrivals', 'link' => '/shop', 'cta_label' => 'Shop now', 'is_active' => true]);
        $this->get('/')->assertOk()->assertSee('Nationwide delivery')->assertSee('Cash on delivery')->assertSee('Easy size exchange')->assertDontSee('</span> / 01', false);
        \App\Models\Banner::create(['placement' => 'hero', 'title' => 'Second slide', 'is_active' => true, 'position' => 2]);
        $this->get('/')->assertSee('</span> / 02', false);
        // Dismissed visitors keep the manual "first access" link (auto-open is suppressed in the browser), joined visitors get neither.
        $this->withUnencryptedCookie('zaari_lead_x', '1')->get('/')->assertOk()->assertSee('Get first access to new arrivals');
        foreach (['/shop', '/cart', '/checkout', '/login', '/register', '/page/privacy-policy'] as $u) $this->get($u)->assertDontSee('Your Next Favourite Pair Starts Here.', false);
        $this->get('/admin')->assertRedirect();
    }

    public function test_popup_form_lists_every_requested_option(): void
    {
        $html = $this->get('/')->getContent();
        foreach (['Full name', 'WhatsApp number', 'Men', 'Women', 'Both', 'Other / Not sure', 'Sneakers', 'Running Shoes', 'Sports Shoes', 'Casual Shoes', 'Formal Shoes', 'Boots', 'Slides / Sandals', 'Any Interesting Finds',
            'Nike', 'Adidas', 'Puma', 'New Balance', 'Reebok', 'Asics', 'Converse', 'Vans', 'Skechers', 'Under Armour', 'Other / No Preference', 'Under Rs. 3,000', 'Rs. 3,000–5,000', 'Rs. 5,000–8,000', 'Rs. 8,000–12,000', 'Rs. 12,000+', 'Flexible / Depends on the product',
            'Privacy policy'] as $s) $this->assertStringContainsString($s, $html, $s);
        foreach (range(3, 13) as $uk) $this->assertStringContainsString("UK $uk (EU", $html);
    }
}
