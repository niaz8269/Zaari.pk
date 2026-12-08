<?php

namespace Tests\Feature\Leads;

use App\Jobs\SendCampaignMessage;
use App\Models\Category;
use App\Models\Lead;
use App\Models\LeadCampaign;
use App\Models\LeadMessage;
use App\Models\OptionType;
use App\Models\OptionValue;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CampaignService;
use App\Services\LeadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class Stage5CampaignTest extends TestCase
{
    use RefreshDatabase;

    protected function user(string $role = 'manager'): User
    {
        $u = User::factory()->create(); $u->forceFill(['role' => $role, 'is_active' => true])->save();

        return $u;
    }

    protected function lead(string $name, array $o = []): Lead
    {
        static $n = 0; $n++;
        [$l] = app(LeadService::class)->capture(array_merge(['name' => $name, 'phone_e164' => '+92304333'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'country' => 'PK', 'size_uk' => '8', 'marketing_consent' => true], $o));

        return $l;
    }

    protected function product(int $stock = 2): Product
    {
        static $n = 0; $n++;
        $p = Product::create(['name' => "Campaign shoe $n", 'slug' => "campaign-shoe-$n", 'sku' => "CS-$n", 'brand' => 'Nike', 'price' => 6500, 'status' => 'active']);
        $type = OptionType::firstOrCreate(['slug' => 'size'], ['name' => 'Size', 'display' => 'button']);
        $v = ProductVariant::create(['product_id' => $p->id, 'sku' => "CS-$n-42", 'stock' => $stock, 'is_active' => true]);
        $v->optionValues()->sync([OptionValue::firstOrCreate(['option_type_id' => $type->id, 'slug' => '42'], ['value' => '42'])->id]);

        return $p->fresh();
    }

    /** 3 matching leads who agreed, 1 who did not, 1 opted out, 1 wrong size. Returns [product, agreed leads...]. */
    protected function audience(): array
    {
        $a = $this->lead('Amna'); $b = $this->lead('Bilal'); $c = $this->lead('Chand');
        $this->lead('Dana', ['marketing_consent' => false]);
        $e = $this->lead('Eman'); $e->update(['marketing_consent' => false, 'opted_out_at' => now()]);
        $this->lead('Faisal', ['size_uk' => '10']);

        return [$this->product(), $a, $b, $c];
    }

    protected function api(): void
    {
        config(['whatsapp.provider' => 'meta', 'whatsapp.token' => 'tok', 'whatsapp.phone_number_id' => '555', 'whatsapp.app_secret' => 'sekret', 'whatsapp.template.name' => 'new_arrival', 'queue.default' => 'database']);
    }

    protected function launch(Product $p, ?User $by = null): LeadCampaign
    {
        $by ??= $this->user();
        $c = app(CampaignService::class)->create('Drop', $p, $by->id);
        $this->actingAs($by)->post("/admin/campaigns/{$c->id}/launch", ['confirm' => 1])->assertSessionHasNoErrors();

        return $c->fresh();
    }

    protected function signed(array $payload, string $secret = 'sekret')
    {
        $body = json_encode($payload);

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret)], $body);
    }

    // ---------------- manual mode (no API configured) ----------------

    public function test_manual_mode_sends_nothing_and_never_claims_delivery(): void
    {
        Queue::fake(); Http::fake();
        [$p, $a, $b, $c] = $this->audience();
        $camp = app(CampaignService::class)->create('Drop', $p, null);
        $this->assertSame([5, 3], [$camp->audience_total, $camp->audience_reached]);   // 5 match (Faisal is the wrong size): Amna, Bilal, Chand, Dana, Eman; only the first three agreed to marketing
        $this->assertSame(0, LeadMessage::count());                                                     // a draft creates no messages
        $this->actingAs($this->user())->post("/admin/campaigns/{$camp->id}/launch", [])->assertSessionHasErrors('confirm');   // confirmation is required
        $this->assertSame('draft', $camp->fresh()->status);
        $this->actingAs($this->user())->post("/admin/campaigns/{$camp->id}/launch", ['confirm' => 1])->assertSessionHasNoErrors();
        $camp = $camp->fresh();
        $this->assertSame(['manual', 'ready', 3], [$camp->mode, $camp->status, $camp->audience_reached]);
        $this->assertSame(['Amna', 'Bilal', 'Chand'], LeadMessage::with('lead')->get()->pluck('lead.name')->sort()->values()->all());   // only people who agreed
        $this->assertSame(['manual_pending'], LeadMessage::pluck('status')->unique()->values()->all());
        Queue::assertNothingPushed(); Http::assertNothingSent();

        $page = $this->actingAs($this->user())->get("/admin/campaigns/{$camp->id}")->assertOk();
        $page->assertSee('Manual mode')->assertSee('Open WhatsApp')->assertSee('wa.me/92304333')->assertSee('Mark sent')->assertDontSee('Delivered</td>', false);

        $m = LeadMessage::whereHas('lead', fn ($q) => $q->where('name', 'Amna'))->first();
        $this->actingAs($this->user())->post("/admin/campaigns/{$camp->id}/messages/{$m->id}/sent")->assertSessionHasNoErrors();
        $this->assertSame(['manual_sent', null], [$m->fresh()->status, $m->fresh()->delivered_at]);
        $this->assertNotNull($a->fresh()->last_contacted_at);
        $this->assertSame(1, app(CampaignService::class)->stats($camp)['manual_sent']);
        $this->assertSame(0, app(CampaignService::class)->stats($camp)['delivered']);
        $this->assertSame('ready', $camp->fresh()->status);                                             // still two waiting
    }

    public function test_opt_out_during_a_manual_campaign_stops_that_message(): void
    {
        [$p, $a, $b] = $this->audience();
        $camp = $this->launch($p);
        $b->update(['marketing_consent' => false, 'opted_out_at' => now()]);                           // Bilal opts out after the campaign was prepared
        $m = LeadMessage::where('lead_id', $b->id)->first();
        $this->actingAs($this->user())->post("/admin/campaigns/{$camp->id}/messages/{$m->id}/sent")->assertSessionHasErrors('launch');
        $this->assertSame(['skipped', 'Customer withdrew consent or opted out before sending'], [$m->fresh()->status, $m->fresh()->skip_reason]);
        $mm = LeadMessage::where('lead_id', $a->id)->first();
        $this->actingAs($this->user())->post("/admin/campaigns/{$camp->id}/messages/{$mm->id}/skip")->assertSessionHasNoErrors();
        $c = LeadMessage::where('status', 'manual_pending')->first();
        $this->actingAs($this->user())->post("/admin/campaigns/{$camp->id}/messages/{$c->id}/sent")->assertSessionHasNoErrors();
        $this->assertSame('completed', $camp->fresh()->status);                                        // nothing left to do
        $this->actingAs($this->user())->post("/admin/campaigns/{$camp->id}/messages/{$m->id}/sent")->assertSessionHasErrors('launch');   // cannot be marked after the fact
    }

    public function test_unconfigured_api_falls_back_to_manual_and_says_why(): void
    {
        config(['whatsapp.provider' => 'meta', 'whatsapp.token' => null]);
        [$p] = $this->audience();
        $camp = $this->launch($p);
        $this->assertSame('manual', $camp->mode);
        $this->actingAs($this->user())->get("/admin/campaigns/{$camp->id}")->assertSee('WHATSAPP_TOKEN is not set');
    }

    // ---------------- automatic mode (Meta Cloud API) ----------------

    public function test_api_mode_queues_one_job_per_consented_customer_and_records_sent_only(): void
    {
        $this->api(); Queue::fake();
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.AAA']]], 200)]);
        [$p, $a] = $this->audience();
        $camp = $this->launch($p);
        $this->assertSame(['api', 'sending', 3], [$camp->mode, $camp->status, LeadMessage::where('status', 'queued')->count()]);
        Queue::assertPushed(SendCampaignMessage::class, 3);
        $this->assertSame('new_arrival', $camp->template);

        $m = LeadMessage::where('lead_id', $a->id)->first();
        $this->assertSame('done', app(CampaignService::class)->sendOne($m->id));
        $m->refresh();
        $this->assertSame(['sent', 'wamid.AAA', null, null], [$m->status, $m->provider_message_id, $m->delivered_at, $m->read_at]);   // accepted is not delivered
        Http::assertSent(function ($r) use ($a, $p) {
            $params = collect($r['template']['components'][0]['parameters'])->pluck('text')->all();
            return str_contains($r->url(), '/555/messages') && $r->hasHeader('Authorization', 'Bearer tok') && $r['to'] === preg_replace('/\D/', '', $a->phone_e164) && $r['type'] === 'template'
                && $r['template']['name'] === 'new_arrival' && $params[0] === 'Amna' && $params[1] === $p->name && $params[2] === '6,500' && str_contains($params[3], $p->slug);
        });
        $this->assertSame('done', app(CampaignService::class)->sendOne($m->id));                       // a second run does nothing
        Http::assertSentCount(1);
    }

    public function test_delivery_and_read_come_only_from_a_signed_webhook_and_never_go_backwards(): void
    {
        $this->api(); Queue::fake();
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.AAA']]], 200)]);
        [$p, $a] = $this->audience();
        $camp = $this->launch($p);
        $m = LeadMessage::where('lead_id', $a->id)->first();
        app(CampaignService::class)->sendOne($m->id);
        $hook = fn (string $status) => ['entry' => [['changes' => [['value' => ['statuses' => [['id' => 'wamid.AAA', 'status' => $status, 'timestamp' => (string) now()->timestamp]]]]]]]];

        $body = json_encode($hook('delivered'));
        $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertForbidden();                              // unsigned
        $this->signed($hook('delivered'), 'wrong-secret')->assertForbidden();                                                                                 // wrong signature
        $this->assertSame('sent', $m->fresh()->status);

        $this->signed($hook('delivered'))->assertOk();
        $this->assertSame('delivered', $m->fresh()->status);
        $this->assertNotNull($m->fresh()->delivered_at);
        $this->signed($hook('read'))->assertOk();
        $this->assertSame(['read', true], [$m->fresh()->status, $m->fresh()->read_at !== null]);
        $this->signed($hook('delivered'))->assertOk();                                                                                                        // an old receipt arriving late
        $this->signed($hook('sent'))->assertOk();
        $this->assertSame('read', $m->fresh()->status);
        $this->signed($hook('failed'))->assertOk();
        $this->assertSame('read', $m->fresh()->status);                                                                                                       // a failure cannot undo a read
        $s = app(CampaignService::class)->stats($camp);
        $this->assertSame([1, 1, 1], [$s['sent'], $s['delivered'], $s['read']]);
    }

    public function test_provider_failures_are_recorded_honestly(): void
    {
        $this->api(); Queue::fake();
        [$p, $a, $b, $c] = $this->audience();
        $camp = $this->launch($p);
        $svc = app(CampaignService::class);
        Http::fake(['graph.facebook.com/*' => Http::sequence()
            ->push(['error' => ['message' => 'Template not approved']], 400)
            ->push(['error' => ['message' => 'Server busy']], 503)->push(['error' => ['message' => 'Server busy']], 503)->push(['error' => ['message' => 'Server busy']], 503)]);
        $m1 = LeadMessage::where('lead_id', $a->id)->first();
        $this->assertSame('done', $svc->sendOne($m1->id));
        $this->assertSame(['failed', 'Template not approved'], [$m1->fresh()->status, $m1->fresh()->error]);

        $m2 = LeadMessage::where('lead_id', $b->id)->first();
        $this->assertSame('retry', $svc->sendOne($m2->id));
        $this->assertSame('queued', $m2->fresh()->status);
        $this->assertSame('retry', $svc->sendOne($m2->id));
        $this->assertSame('done', $svc->sendOne($m2->id));                                              // third attempt gives up
        $this->assertSame(['failed', 3], [$m2->fresh()->status, $m2->fresh()->attempts]);
        $this->assertSame('sending', $camp->fresh()->status);                                           // one message still queued
    }

    public function test_consent_is_checked_again_right_before_sending(): void
    {
        $this->api(); Queue::fake(); Http::fake();
        [$p, $a, $b, $c] = $this->audience();
        $camp = $this->launch($p);
        $a->update(['marketing_consent' => false, 'opted_out_at' => now()]);                           // opted out after launch, before the job ran
        $m = LeadMessage::where('lead_id', $a->id)->first();
        app(CampaignService::class)->sendOne($m->id);
        $this->assertSame(['skipped', 'Customer withdrew consent or opted out before sending'], [$m->fresh()->status, $m->fresh()->skip_reason]);
        Http::assertNothingSent();

        $p->variants()->update(['stock' => 0]);                                                         // sold out in the meantime
        $m2 = LeadMessage::where('lead_id', $b->id)->first();
        app(CampaignService::class)->sendOne($m2->id);
        $this->assertSame('Product is no longer in stock', $m2->fresh()->skip_reason);
        Http::assertNothingSent();
    }

    public function test_api_launch_is_refused_without_a_queue_or_over_the_daily_cap(): void
    {
        $this->api(); Queue::fake();
        [$p] = $this->audience();
        config(['queue.default' => 'sync']);
        $camp = app(CampaignService::class)->create('Drop', $p, null);
        $this->actingAs($this->user())->post("/admin/campaigns/{$camp->id}/launch", ['confirm' => 1])->assertSessionHasErrors('launch');
        $this->assertSame([0, 'draft'], [LeadMessage::count(), $camp->fresh()->status]);

        config(['queue.default' => 'database', 'whatsapp.daily_cap' => 2]);
        $this->actingAs($this->user())->post("/admin/campaigns/{$camp->id}/launch", ['confirm' => 1])->assertSessionHasErrors('launch');
        $this->assertSame(0, LeadMessage::count());
        config(['whatsapp.daily_cap' => 3]);
        $this->actingAs($this->user())->post("/admin/campaigns/{$camp->id}/launch", ['confirm' => 1])->assertSessionHasNoErrors();
        $this->assertSame(3, LeadMessage::count());
        $this->actingAs($this->user())->post("/admin/campaigns/{$camp->id}/launch", ['confirm' => 1])->assertSessionHasErrors('launch');   // cannot be started twice
        $this->assertSame(3, LeadMessage::count());
    }

    // ---------------- opt-out, cancel, access ----------------

    public function test_replying_stop_opts_the_customer_out_and_cancels_their_pending_message(): void
    {
        $this->api(); Queue::fake();
        [$p, $a] = $this->audience();
        $camp = $this->launch($p);
        $stop = fn (string $text, string $from) => ['entry' => [['changes' => [['value' => ['messages' => [['from' => $from, 'type' => 'text', 'text' => ['body' => $text]]]]]]]]];
        $from = preg_replace('/\D/', '', $a->phone_e164);
        $this->signed($stop('thanks!', $from))->assertOk();
        $this->assertTrue($a->fresh()->canReceiveMarketing());                                          // ordinary replies change nothing
        $this->signed($stop('  Stop. ', $from))->assertOk();
        $a->refresh();
        $this->assertFalse($a->canReceiveMarketing());
        $this->assertNotNull($a->opted_out_at);
        $this->assertSame('skipped', LeadMessage::where('lead_id', $a->id)->first()->status);
        $this->assertContains('opt_out', $a->activities()->pluck('type')->all());
        $this->signed($stop('STOP', '923999999999'))->assertOk();                                         // unknown number: no error
    }

    public function test_webhook_verification_handshake(): void
    {
        config(['whatsapp.verify_token' => 'vt123']);
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=vt123&hub_challenge=CH4LL')->assertOk()->assertSee('CH4LL');
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=nope&hub_challenge=CH4LL')->assertForbidden();
        config(['whatsapp.verify_token' => null]);
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=&hub_challenge=CH4LL')->assertForbidden();
        config(['whatsapp.app_secret' => null]);
        $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->assertForbidden();   // no secret configured: reject everything
    }

    public function test_cancelling_stops_unsent_messages(): void
    {
        $this->api(); Queue::fake(); Http::fake();
        [$p, $a] = $this->audience();
        $camp = $this->launch($p);
        $this->actingAs($this->user())->post("/admin/campaigns/{$camp->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $camp->fresh()->status);
        $this->assertSame(['skipped'], LeadMessage::pluck('status')->unique()->values()->all());
        app(CampaignService::class)->sendOne(LeadMessage::first()->id);
        Http::assertNothingSent();
        $this->actingAs($this->user())->post("/admin/campaigns/{$camp->id}/cancel")->assertSessionHasErrors('launch');
    }

    public function test_only_marketing_staff_can_use_campaigns(): void
    {
        [$p] = $this->audience();
        $camp = app(CampaignService::class)->create('Drop', $p, null);
        foreach (['/admin/campaigns', '/admin/campaigns/create', "/admin/campaigns/{$camp->id}"] as $u) $this->get($u)->assertRedirect();   // guests first
        foreach (['/admin/campaigns', '/admin/campaigns/create', "/admin/campaigns/{$camp->id}"] as $u) {
            $this->actingAs(User::factory()->create())->get($u)->assertForbidden();
            $this->actingAs($this->user('staff'))->get($u)->assertForbidden();
            $this->actingAs($this->user('manager'))->get($u)->assertOk();
        }
        $this->actingAs($this->user('staff'))->post("/admin/campaigns/{$camp->id}/launch", ['confirm' => 1])->assertForbidden();
        $this->actingAs($this->user('staff'))->post('/admin/campaigns', ['name' => 'x y z', 'product_id' => $p->id])->assertForbidden();
        $this->assertSame(0, LeadMessage::count());
        $this->actingAs($this->user('manager'))->post('/admin/campaigns', ['name' => '', 'product_id' => $p->id])->assertSessionHasErrors('name');
        $this->actingAs($this->user('manager'))->get('/admin/campaigns/create?product='.$p->id)->assertOk()->assertSee('3')->assertSee('customer(s) will receive this')->assertSee('Hi Ayesha');
    }

    public function test_lead_profile_shows_campaign_history(): void
    {
        [$p, $a] = $this->audience();
        $this->launch($p);
        $this->actingAs($this->user())->get("/admin/leads/{$a->id}")->assertOk()->assertSee('Campaign messages')->assertSee('waiting (by hand)')->assertSee('Drop');
        $this->actingAs($this->user())->get("/admin/products/{$p->id}/matching-customers")->assertSee('Start a campaign for the 3 who agreed');
    }
}
