<?php

namespace Tests\Feature\Leads;

use App\Models\Lead;
use App\Models\User;
use App\Services\LeadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Stage2AdminTest extends TestCase
{
    use RefreshDatabase;

    protected function user(string $role): User
    {
        $u = User::factory()->create(); $u->forceFill(['role' => $role, 'is_active' => true])->save();

        return $u;
    }

    protected function lead(array $o = []): Lead
    {
        static $n = 0; $n++;
        [$lead] = app(LeadService::class)->capture(array_merge([
            'name' => "Lead $n", 'phone_e164' => '+9230012345'.str_pad((string) $n, 2, '0', STR_PAD_LEFT), 'country' => 'PK', 'gender' => 'men', 'size_uk' => '8',
            'categories' => ['sneakers'], 'brands' => ['nike'], 'budget_band' => '5000_8000', 'marketing_consent' => true,
        ], $o));

        return $lead;
    }

    public function test_access_is_limited_to_admin_and_manager(): void
    {
        $l = $this->lead();
        $this->get('/admin/leads')->assertRedirect();
        $this->actingAs(User::factory()->create())->get('/admin/leads')->assertForbidden();
        $this->actingAs($this->user('staff'))->get('/admin/leads')->assertForbidden();
        $this->actingAs($this->user('staff'))->get("/admin/leads/{$l->id}")->assertForbidden();
        $this->actingAs($this->user('staff'))->post("/admin/leads/{$l->id}/status", ['status' => 'contacted'])->assertForbidden();
        $this->actingAs($this->user('staff'))->get('/admin/leads/export')->assertForbidden();
        foreach (['admin', 'manager'] as $r) $this->actingAs($this->user($r))->get('/admin/leads')->assertOk()->assertSee($l->lead_code);
    }

    public function test_overview_counts_are_exact(): void
    {
        $a = $this->lead(); $b = $this->lead(); $c = $this->lead(); $d = $this->lead(); $e = $this->lead();
        $b->update(['status' => 'contacted']); $c->update(['status' => 'interested']); $d->update(['status' => 'converted', 'converted_at' => now()]); $e->update(['status' => 'not_interested']);
        $old = $this->lead(); $old->forceFill(['created_at' => now()->subMonths(2)])->save();
        $o = app(\App\Services\LeadSegmentService::class)->overview();
        $this->assertSame(6, $o['total']);
        $by = $o['by_status']; ksort($by);
        $this->assertSame(['contacted' => 1, 'converted' => 1, 'interested' => 1, 'new' => 2, 'not_interested' => 1], $by);
        $this->assertSame(5, $o['today']);
        $this->assertSame(5, $o['month']);
        $this->assertSame(6, $o['marketing']);
        $html = $this->actingAs($this->user('admin'))->get('/admin/leads')->assertOk()->getContent();
        foreach (['Total leads', 'New', 'Contacted', 'Interested', 'Converted', 'Not interested', 'Registered today', 'This month'] as $s) $this->assertStringContainsString($s, $html);
    }

    public function test_filters_search_and_combination(): void
    {
        $adm = $this->user('admin');
        $n8 = $this->lead(['name' => 'Nike Eight', 'brands' => ['nike'], 'size_uk' => '8', 'budget_band' => '5000_8000']);
        $n9 = $this->lead(['name' => 'Nike Nine', 'brands' => ['nike'], 'size_uk' => '9', 'budget_band' => '5000_8000']);
        $a8 = $this->lead(['name' => 'Adidas Eight', 'brands' => ['adidas'], 'size_uk' => '8', 'budget_band' => '12000_plus', 'gender' => 'women', 'marketing_consent' => false]);
        $names = fn (array $q) => $this->actingAs($adm)->get('/admin/leads?'.http_build_query($q))->assertOk()->viewData('leads')->pluck('name')->sort()->values()->all();
        $this->assertSame(['Nike Eight'], $names(['brand' => 'nike', 'size' => '8', 'budget' => '5000_8000']));
        $this->assertSame(['Adidas Eight', 'Nike Eight'], $names(['size' => '8']));
        $this->assertSame(['Adidas Eight'], $names(['tier' => 'premium']));
        $this->assertSame(['Nike Eight', 'Nike Nine'], $names(['consent' => 'yes', 'brand' => 'nike']));
        $this->assertSame(['Adidas Eight'], $names(['consent' => 'no']));
        $this->assertSame(['Nike Nine'], $names(['q' => 'Nine']));
        $this->assertSame(['Nike Nine'], $names(['q' => $n9->lead_code]));
        $this->assertSame(['Nike Nine'], $names(['q' => substr($n9->phone_e164, -6)]));
        $this->assertSame([], $names(['status' => 'converted']));
        $this->assertSame(['Nike Eight', 'Nike Nine'], $names(['gender' => 'men']));
        $this->assertSame(['Adidas Eight', 'Nike Eight'], $names(['size' => ['8']]));
        $this->assertSame(['Nike Eight', 'Nike Nine'], $names(['brand' => ['nike', 'nike']]));
        $this->assertSame(['Adidas Eight', 'Nike Eight', 'Nike Nine'], $names(['brand' => ['nike', 'adidas']]));
    }

    public function test_status_notes_assignment_followup_and_contact_are_recorded(): void
    {
        $adm = $this->user('admin'); $mgr = $this->user('manager'); $l = $this->lead();
        $this->actingAs($adm)->post("/admin/leads/{$l->id}/contacted", ['note' => 'sent catalogue'])->assertSessionHasNoErrors();
        $l->refresh();
        $this->assertSame('contacted', $l->status);                        // new becomes contacted automatically
        $this->assertNotNull($l->last_contacted_at);
        $this->actingAs($adm)->post("/admin/leads/{$l->id}/status", ['status' => 'interested', 'note' => 'wants UK 8'])->assertSessionHasNoErrors();
        $this->actingAs($adm)->post("/admin/leads/{$l->id}/status", ['status' => 'bogus'])->assertSessionHasErrors('status');
        $this->actingAs($adm)->post("/admin/leads/{$l->id}/note", ['note' => 'Prefers black, no laces'])->assertSessionHasNoErrors();
        $this->actingAs($adm)->post("/admin/leads/{$l->id}/assign", ['assigned_to' => $mgr->id])->assertSessionHasNoErrors();
        $this->actingAs($adm)->post("/admin/leads/{$l->id}/assign", ['assigned_to' => $this->user('staff')->id])->assertSessionHasErrors('assigned_to');   // floor staff cannot own leads
        $tomorrow = now()->addDay()->toDateString();
        $this->actingAs($adm)->post("/admin/leads/{$l->id}/follow-up", ['next_follow_up_at' => $tomorrow])->assertSessionHasNoErrors();
        $this->actingAs($adm)->post("/admin/leads/{$l->id}/follow-up", ['next_follow_up_at' => now()->subDay()->toDateString()])->assertSessionHasErrors('next_follow_up_at');
        $l->refresh();
        $this->assertSame(['interested', $mgr->id, $tomorrow], [$l->status, $l->assigned_to, $l->next_follow_up_at->toDateString()]);
        $types = $l->activities()->pluck('type')->all();
        foreach (['submitted', 'contacted', 'status', 'note', 'assigned', 'follow_up'] as $t) $this->assertContains($t, $types);
        $show = $this->actingAs($adm)->get("/admin/leads/{$l->id}")->assertOk();
        $show->assertSee('Prefers black, no laces')->assertSee('Contacted → Interested')->assertSee($mgr->name)->assertSee('Open WhatsApp')->assertSee('wa.me/923001234', false);
        $this->actingAs($adm)->post("/admin/leads/{$l->id}/follow-up", ['next_follow_up_at' => ''])->assertSessionHasNoErrors();
        $this->assertNull($l->fresh()->next_follow_up_at);
        $this->actingAs($adm)->post("/admin/leads/{$l->id}/status", ['status' => 'converted']);
        $this->assertNotNull($l->fresh()->converted_at);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'lead_status']);
    }

    public function test_editing_preferences_validates_and_keeps_history(): void
    {
        $adm = $this->user('admin'); $l = $this->lead(); $other = $this->lead();
        $put = fn (array $o) => $this->actingAs($adm)->put("/admin/leads/{$l->id}", array_merge(['name' => 'Renamed', 'phone' => $l->phone_e164, 'gender' => 'both', 'size_uk' => '10', 'budget_band' => '12000_plus', 'categories' => ['boots', 'formal'], 'brands' => ['vans'], 'internal_notes' => 'VIP'], $o));
        $put([])->assertSessionHasNoErrors();
        $l = $l->fresh(['categories', 'brands']);
        $this->assertSame(['Renamed', 'both', '10', '12000_plus', 'VIP'], [$l->name, $l->gender, $l->size_uk, $l->budget_band, $l->internal_notes]);
        $this->assertEqualsCanonicalizing(['boots', 'formal'], $l->category_keys);
        $this->assertSame(['vans'], $l->brand_keys);
        $this->assertContains('edited', $l->activities()->pluck('type')->all());
        $put(['phone' => 'abc'])->assertSessionHasErrors('phone');
        $put(['phone' => $other->phone_e164])->assertSessionHasErrors('phone');   // numbers stay unique
        $put(['brands' => ['bogus']])->assertSessionHasErrors('brands.0');
        $put(['size_uk' => '99'])->assertSessionHasErrors('size_uk');
        $put(['phone' => '0301 5550000'])->assertSessionHasNoErrors();
        $this->assertSame('+923015550000', $l->fresh()->phone_e164);
    }

    public function test_bulk_status_and_assignment(): void
    {
        $adm = $this->user('admin'); $mgr = $this->user('manager'); $a = $this->lead(); $b = $this->lead(); $c = $this->lead();
        $this->actingAs($adm)->post('/admin/leads/bulk', ['ids' => [$a->id, $b->id], 'action' => 'status', 'status' => 'contacted'])->assertSessionHasNoErrors();
        $this->actingAs($adm)->post('/admin/leads/bulk', ['ids' => [$a->id, $b->id], 'action' => 'assign', 'assigned_to' => $mgr->id])->assertSessionHasNoErrors();
        $this->assertSame(['contacted', 'contacted', 'new'], [$a->fresh()->status, $b->fresh()->status, $c->fresh()->status]);
        $this->assertSame([$mgr->id, $mgr->id, null], [$a->fresh()->assigned_to, $b->fresh()->assigned_to, $c->fresh()->assigned_to]);
        $this->actingAs($adm)->post('/admin/leads/bulk', ['ids' => [], 'action' => 'status', 'status' => 'contacted'])->assertSessionHasErrors('ids');
        $this->actingAs($adm)->post('/admin/leads/bulk', ['ids' => [$a->id], 'action' => 'status'])->assertSessionHasErrors();
        $this->assertSame(1, $a->activities()->where('type', 'assigned')->count());
    }

    public function test_csv_export_respects_filters_and_neutralises_formulas(): void
    {
        $adm = $this->user('admin');
        $evil = $this->lead(['name' => '=HYPERLINK("http://x","click")', 'brands' => ['nike']]);
        $this->lead(['name' => 'Plain Puma', 'brands' => ['puma']]);
        $res = $this->actingAs($adm)->get('/admin/leads/export?brand=nike')->assertOk();
        $csv = $res->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('Plain Puma', $csv);
        $this->assertStringContainsString($evil->phone_e164, $csv);
        $this->assertStringContainsString('Marketing consent', $csv);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'lead_export']);
    }

    public function test_menu_entry_and_profile_page_render(): void
    {
        $l = $this->lead();
        $this->actingAs($this->user('manager'))->get('/admin/leads')->assertSee('Customer leads');
        $this->actingAs($this->user('manager'))->get("/admin/leads/{$l->id}")->assertOk()->assertSee('Profile and preferences')->assertSee('Consent and source')->assertSee('Form submissions (1)');
        $this->actingAs($this->user('staff'))->get('/admin')->assertDontSee('Customer leads');
    }
}
