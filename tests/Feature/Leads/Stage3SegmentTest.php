<?php

namespace Tests\Feature\Leads;

use App\Models\Lead;
use App\Models\LeadSegment;
use App\Models\User;
use App\Services\LeadSegmentService;
use App\Services\LeadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Stage3SegmentTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(string $role = 'admin'): User
    {
        $u = User::factory()->create(); $u->forceFill(['role' => $role, 'is_active' => true])->save();

        return $u;
    }

    protected function lead(string $name, array $o = []): Lead
    {
        static $n = 0; $n++;
        [$l] = app(LeadService::class)->capture(array_merge([
            'name' => $name, 'phone_e164' => '+92301777'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'country' => 'PK', 'gender' => 'men', 'size_uk' => '8',
            'categories' => ['sneakers'], 'brands' => ['nike'], 'budget_band' => '5000_8000', 'marketing_consent' => true,
        ], $o));

        return $l;
    }

    /** 10 leads with known preferences; every expected count below is worked out by hand from this table. */
    protected function makeLeads(): void
    {
        $this->lead('A', ['size_uk' => '6', 'brands' => ['nike'], 'categories' => ['sneakers', 'running'], 'budget_band' => 'under_3000']);
        $this->lead('B', ['size_uk' => '7', 'brands' => ['nike', 'adidas'], 'categories' => ['running'], 'budget_band' => '3000_5000', 'gender' => 'women']);
        $this->lead('C', ['size_uk' => '8', 'brands' => ['nike'], 'categories' => ['sneakers'], 'budget_band' => '5000_8000']);
        $this->lead('D', ['size_uk' => '8', 'brands' => ['adidas'], 'categories' => ['sports'], 'budget_band' => '8000_12000', 'marketing_consent' => false]);
        $this->lead('E', ['size_uk' => '9', 'brands' => ['puma'], 'categories' => ['casual'], 'budget_band' => '12000_plus']);
        $this->lead('F', ['size_uk' => '10', 'brands' => ['new-balance'], 'categories' => ['sneakers'], 'budget_band' => 'flexible', 'gender' => 'both']);
        $this->lead('G', ['size_uk' => '5', 'brands' => ['other'], 'categories' => ['formal'], 'budget_band' => '5000_8000']);
        $this->lead('H', ['size_uk' => 'other', 'brands' => [], 'categories' => ['any'], 'budget_band' => null]);
        $this->lead('I', ['size_uk' => '8', 'brands' => ['nike'], 'categories' => ['sneakers'], 'budget_band' => '5000_8000', 'gender' => 'women']);
        $x = $this->lead('J', ['size_uk' => '8', 'brands' => ['nike'], 'budget_band' => '5000_8000']);
        $x->delete();   // a deleted lead is in no segment
    }

    protected function names(array $f): array
    {
        return app(LeadSegmentService::class)->apply(Lead::query(), $f)->pluck('name')->sort()->values()->all();
    }

    public function test_breakdown_counts_match_hand_calculation(): void
    {
        $this->makeLeads();
        $b = app(LeadSegmentService::class)->breakdown();
        $pick = fn (string $group) => collect($b[$group])->mapWithKeys(fn ($r) => [$r['label'] => $r['n']])->all();
        $this->assertSame(['UK 6 customers' => 1, 'UK 7 customers' => 1, 'UK 8 customers' => 3, 'UK 9 customers' => 1, 'UK 10 customers' => 1, 'Other sizes' => 2], $pick('By shoe size'));   // G (5) + H (other)
        $brand = $pick('By brand');
        $this->assertSame([4, 2, 1, 1, 0, 0, 0, 0, 0, 0, 1], array_values($brand));
        $this->assertSame('Nike enthusiasts', array_key_first($brand));
        $this->assertSame(['Budget shoppers' => 2, 'Mid-range shoppers' => 4, 'Premium shoppers' => 1, 'Flexible' => 1], $pick('By budget'));
        $cat = $pick('By category');
        $this->assertSame(['Sneakers buyers' => 4, 'Running Shoes buyers' => 2, 'Sports Shoes buyers' => 1, 'Casual Shoes buyers' => 1, 'Formal Shoes buyers' => 1, 'Boots buyers' => 0, 'Slides / Sandals buyers' => 0, 'Any Interesting Finds buyers' => 1], $cat);
        $this->assertSame(['Men (incl. both)' => 7, 'Women (incl. both)' => 3, 'Both' => 1], $pick('By gender'));
        foreach ($b['By shoe size'] as $r) $this->assertSame($r['n'], app(LeadSegmentService::class)->apply(Lead::query(), $r['filter'])->count(), $r['label'].' link reproduces its count');
        foreach ($b as $rows) foreach ($rows as $r) $this->assertSame($r['n'], app(LeadSegmentService::class)->apply(Lead::query(), $r['filter'])->count(), $r['label']);
    }

    public function test_combined_filters_return_the_exact_segment(): void
    {
        $this->makeLeads();
        $this->assertSame(['C', 'I'], $this->names(['brand' => ['nike'], 'size' => ['8'], 'budget' => ['5000_8000']]));           // the brief's example
        $this->assertSame(['C', 'D', 'I'], $this->names(['size' => ['8']]));
        $this->assertSame(['A', 'B', 'C', 'I'], $this->names(['brand' => ['nike']]));
        $this->assertSame(['A', 'B', 'C', 'D', 'I'], $this->names(['brand' => ['nike', 'adidas']]));
        $this->assertSame(['C', 'D', 'I'], $this->names(['brand' => ['nike', 'adidas'], 'size' => ['8']]));
        $this->assertSame(['C', 'G', 'I'], $this->names(['budget' => ['5000_8000']]));
        $this->assertSame(['C', 'D', 'G', 'I'], $this->names(['tier' => ['mid']]));
        $this->assertSame(['B', 'F', 'I'], $this->names(['gender' => ['women']]));                                                 // F wants both, so also women's
        $this->assertSame(['A', 'C', 'D', 'E', 'F', 'G', 'H'], $this->names(['gender' => ['men']]));
        $this->assertSame(['D'], $this->names(['consent' => 'no']));
        $this->assertSame(['A', 'B', 'C', 'E', 'F', 'G', 'H', 'I'], $this->names(['consent' => 'yes']));
        $this->assertSame([], $this->names(['brand' => ['nike'], 'size' => ['9']]));
        $this->assertSame(['G', 'H'], $this->names(['size' => ['3', '4', '5', '11', '12', '13', 'other']]));
        $this->assertSame(10, Lead::withTrashed()->count());
    }

    public function test_segment_builder_page_shows_counts_and_marketing_reach(): void
    {
        $this->makeLeads();
        $q = http_build_query(['brand' => ['nike'], 'size' => ['8'], 'budget' => ['5000_8000']]);
        $this->actingAs($this->admin())->get('/admin/lead-segments?'.$q)->assertOk()->assertSee('2 matching lead(s)')->assertSee('2 of them agreed to WhatsApp marketing')->assertSee('Brand: Nike')->assertSee('Size: UK 8');
        $this->actingAs($this->admin())->get('/admin/lead-segments?'.http_build_query(['size' => ['8']]))->assertOk()->assertSee('3 matching lead(s)')->assertSee('2 of them agreed');   // D did not agree
        $this->actingAs($this->admin())->get('/admin/lead-segments')->assertOk()->assertSee('UK 8 customers')->assertSee('Nike enthusiasts')->assertSee('Mid-range shoppers')->assertSee('Sneakers buyers');
    }

    public function test_saved_segments_are_live_and_deletable(): void
    {
        $this->makeLeads();
        $adm = $this->admin();
        $f = ['brand' => ['nike'], 'size' => ['8'], 'budget' => ['5000_8000']];
        $this->actingAs($adm)->post('/admin/lead-segments', ['name' => 'Nike UK 8 mid', 'filters' => $f])->assertSessionHasNoErrors();
        $this->actingAs($adm)->post('/admin/lead-segments', ['name' => 'Nike UK 8 mid', 'filters' => $f])->assertSessionHasErrors('name');      // unique
        $this->actingAs($adm)->post('/admin/lead-segments', ['name' => 'Empty', 'filters' => []])->assertSessionHasErrors('name');               // refuses a segment with no filters
        $this->actingAs($adm)->post('/admin/lead-segments', ['name' => 'Junk', 'filters' => ['evil' => 'x', 'size' => ['']]])->assertSessionHasErrors('name');   // unknown keys dropped
        $seg = LeadSegment::firstOrFail();
        $this->assertEquals($f, $seg->filters);
        $this->actingAs($adm)->get('/admin/lead-segments')->assertSee('Nike UK 8 mid')->assertSee('2 lead(s) now');
        $this->lead('K', ['size_uk' => '8', 'brands' => ['nike'], 'budget_band' => '5000_8000']);                                              // a new matching lead joins automatically
        $this->actingAs($adm)->get('/admin/lead-segments')->assertSee('3 lead(s) now');
        $this->actingAs($adm)->delete("/admin/lead-segments/{$seg->id}")->assertRedirect();
        $this->assertSame(0, LeadSegment::count());
        $this->assertSame(11, Lead::withTrashed()->count());                                                                                      // leads untouched
    }

    public function test_only_lead_staff_can_use_segments(): void
    {
        $this->actingAs($this->admin('staff'))->get('/admin/lead-segments')->assertForbidden();
        $this->actingAs($this->admin('staff'))->post('/admin/lead-segments', ['name' => 'x', 'filters' => ['size' => ['8']]])->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/admin/lead-segments')->assertForbidden();
        $this->actingAs($this->admin('manager'))->get('/admin/lead-segments')->assertOk();
    }

    public function test_the_list_page_accepts_multi_value_filters(): void
    {
        $this->makeLeads();
        $this->actingAs($this->admin())->get('/admin/leads?'.http_build_query(['brand' => ['nike', 'adidas'], 'size' => ['8']]))->assertOk()->assertViewHas('leads', fn ($p) => $p->total() === 3);
    }
}
