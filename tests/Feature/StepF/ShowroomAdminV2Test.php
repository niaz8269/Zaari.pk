<?php

namespace Tests\Feature\StepF;

use App\Models\Setting;
use App\Models\ShowroomSection;
use App\Models\User;
use App\Services\ShowroomService;
use App\Support\Showroom;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Showroom\MakesProducts;
use Tests\TestCase;

class ShowroomAdminV2Test extends TestCase
{
    use RefreshDatabase, MakesProducts;

    private function user(string $role): User
    {
        $u = User::factory()->create();
        $u->forceFill(['role' => $role, 'is_active' => true])->save();

        return $u;
    }

    private function dept(string $key, array $o = []): ShowroomSection
    {
        return ShowroomSection::create(array_merge(['key' => $key, 'title' => ucfirst($key), 'accent' => '#C9A24A', 'kind' => 'rules', 'slot_limit' => 13, 'position' => 500, 'is_active' => true, 'rule' => ['type' => 'newest', 'days' => 45]], $o));
    }

    private function onlyDepartments(array $keep): void
    {
        ShowroomSection::whereNotIn('key', $keep)->delete();
        ShowroomService::forget();
    }

    // ---------- layouts ----------
    public function test_every_department_has_a_layout_and_the_payload_carries_it(): void
    {
        $this->stockedProduct();
        $this->onlyDepartments(['gal']);
        $this->dept('gal', ['layout' => 'gallery']);
        $d = app(ShowroomService::class)->payload()['departments'];
        $this->assertSame('gallery', $d[0]['layout']);

        $this->onlyDepartments(['std']);
        $this->dept('std');
        $this->assertSame('standard', app(ShowroomService::class)->payload()['departments'][0]['layout']);
    }

    public function test_admin_picks_a_layout_from_the_ready_made_ones_only(): void
    {
        $s = $this->dept('walls');
        $base = ['title' => 'Walls', 'accent' => '#C9A24A', 'kind' => 'rules', 'rule_type' => 'newest', 'rule_days' => 45, 'slot_limit' => 13, 'position' => 500, 'is_active' => 1];
        $this->actingAs($this->user('manager'));

        $this->put(route('admin.showroom.sections.update', $s), $base + ['layout' => 'shelves'])->assertSessionHasNoErrors();
        $this->assertSame('shelves', $s->fresh()->layout);
        $this->put(route('admin.showroom.sections.update', $s), $base + ['layout' => 'x: 4, y: 9'])->assertSessionHasErrors('layout');
        $this->put(route('admin.showroom.sections.update', $s), $base)->assertSessionHasNoErrors();
        $this->assertSame('shelves', $s->fresh()->layout, 'a form that does not send a layout leaves it alone');
        $this->get(route('admin.showroom.sections.edit', $s))->assertOk()->assertSee('Gallery')->assertSee('Shelves only')->assertSee('never type positions');
    }

    public function test_the_3d_code_knows_each_layout_and_never_loses_a_product_slot(): void
    {
        $js = file_get_contents(resource_path('js/showroom/displays.js'));
        $this->assertStringContainsString("gallery: { rows: [1], feature: true }", $js);
        $this->assertStringContainsString("shelves: { rows: [1, 2, 0], feature: false }", $js);
        $this->assertStringContainsString("LAYOUTS[departments[bi]?.layout] || LAYOUTS.standard", $js, 'unknown layouts fall back to standard');
    }

    // ---------- lighting ----------
    public function test_lighting_defaults_to_warm_and_is_saved_from_a_fixed_list(): void
    {
        $this->assertSame('warm', Showroom::lighting());
        $base = ['title' => 'T', 'subtitle' => 'S', 'screen_text' => 'X', 'quality' => 'auto', 'enabled' => 1];
        $this->actingAs($this->user('manager'));

        $this->put(route('admin.showroom.update'), $base + ['lighting' => 'evening'])->assertSessionHasNoErrors();
        $this->assertSame('evening', Showroom::lighting());
        $this->put(route('admin.showroom.update'), $base + ['lighting' => 'neon'])->assertSessionHasErrors('lighting');
        $this->put(route('admin.showroom.update'), $base)->assertSessionHasNoErrors();
        $this->assertSame('evening', Showroom::lighting(), 'older forms leave it unchanged');

        Setting::put('showroom_lighting', 'tampered');
        $this->assertSame('warm', Showroom::lighting(), 'an unknown stored value is ignored');
        $this->get(route('admin.showroom.settings'))->assertOk()->assertSee('Bright daylight')->assertSee('Evening spotlight')->assertSee('Try it');
    }

    public function test_the_store_page_hands_the_saved_lighting_to_the_scene(): void
    {
        $this->stockedProduct();
        Setting::put('showroom_lighting', 'bright');
        $this->get('/virtual-store')->assertOk()->assertSee('data-lighting="bright"', false);
        $this->get('/virtual-store?lighting=evening')->assertOk()->assertSee('data-lighting="bright"', false);   // visitors cannot override it
        $this->assertStringContainsString("bright: {", file_get_contents(resource_path('js/showroom/scene/building.js')));
        $this->assertStringContainsString("lighting: root.dataset.lighting", file_get_contents(resource_path('js/showroom-loader.js')));
    }

    // ---------- preview before publish ----------
    public function test_visitors_never_see_drafts_even_with_the_preview_flag(): void
    {
        $this->stockedProduct();
        $this->onlyDepartments(['live', 'draft']);
        $this->dept('live', ['title' => 'Live wall']);
        $this->dept('draft', ['title' => 'Draft wall', 'is_active' => false]);

        $html = $this->get('/virtual-store?preview=1')->assertOk()->getContent();
        $this->assertStringContainsString('Live wall', $html);
        $this->assertStringNotContainsString('Draft wall', $html);
        $this->assertStringNotContainsString('Staff preview', $html);
        $this->assertStringNotContainsString('preview=1', $html);
        $json = $this->getJson('/virtual-store/data?preview=1')->assertOk()->json();
        $this->assertSame(['Live wall'], array_column($json['departments'], 'title'));
    }

    public function test_staff_with_the_showroom_permission_can_preview_drafts_and_try_a_look(): void
    {
        $this->stockedProduct();
        $this->onlyDepartments(['live', 'draft']);
        $this->dept('live', ['title' => 'Live wall']);
        $this->dept('draft', ['title' => 'Draft wall', 'is_active' => false, 'position' => 501]);
        Setting::put('showroom_lighting', 'warm');
        $this->actingAs($this->user('manager'));

        $r = $this->get('/virtual-store?preview=1&lighting=evening')->assertOk();
        $html = $r->getContent();
        $this->assertStringContainsString('Draft wall', $html);
        $this->assertStringContainsString('Staff preview', $html);
        $this->assertStringContainsString('data-lighting="evening"', $html);
        $this->assertStringContainsString('data-events-url=""', $html, 'staff visits are not counted in the usage report');
        $this->assertStringContainsString('virtual-store/data?preview=1', $html);
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $this->assertSame('noindex, nofollow', $r->headers->get('X-Robots-Tag'));

        $data = $this->getJson('/virtual-store/data?preview=1')->assertOk();
        $this->assertSame(['Live wall', 'Draft wall'], array_column($data->json('departments'), 'title'));
        $this->assertTrue($data->json('departments.1.draft'));
        $this->assertStringContainsString('no-store', $data->headers->get('Cache-Control'));
        $this->assertSame('warm', Showroom::lighting(), 'trying a look saves nothing');
    }

    public function test_a_preview_never_leaks_into_the_public_cache(): void
    {
        $this->stockedProduct();
        $this->onlyDepartments(['live', 'draft']);
        $this->dept('live', ['title' => 'Live wall']);
        $this->dept('draft', ['title' => 'Draft wall', 'is_active' => false]);

        $this->actingAs($this->user('manager'))->getJson('/virtual-store/data?preview=1');
        auth()->logout();
        $this->app['auth']->forgetGuards();
        $public = $this->getJson('/virtual-store/data')->assertOk()->json('departments');
        $this->assertSame(['Live wall'], array_column($public, 'title'));
    }

    public function test_staff_without_the_showroom_permission_get_the_public_view(): void
    {
        $this->stockedProduct();
        $this->onlyDepartments(['live', 'draft']);
        $this->dept('live', ['title' => 'Live wall']);
        $this->dept('draft', ['title' => 'Draft wall', 'is_active' => false]);
        $this->actingAs($this->user('staff'));

        $html = $this->get('/virtual-store?preview=1')->assertOk()->getContent();
        $this->assertStringNotContainsString('Draft wall', $html);
        $this->assertStringNotContainsString('Staff preview', $html);
    }

    public function test_admin_screens_link_to_the_preview(): void
    {
        $this->actingAs($this->user('manager'));
        $this->get(route('admin.showroom.sections'))->assertOk()->assertSee('Preview (includes switched-off)')->assertSee('preview=1', false);
        $this->get(route('admin.showroom.sections.create'))->assertOk()->assertSee('keep it as a draft');
    }

    public function test_preview_survives_a_reload_after_direct_entry_cleans_the_address(): void
    {
        $js = file_get_contents(resource_path('js/showroom-loader.js'));
        $this->assertStringContainsString("p.delete('enter')", $js);
    }
}
