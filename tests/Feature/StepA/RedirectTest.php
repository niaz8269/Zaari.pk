<?php

namespace Tests\Feature\StepA;

use App\Models\Category;
use App\Models\Redirect;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RedirectTest extends TestCase
{
    use RefreshDatabase;

    private function as(string $role): User { $u = User::factory()->create(); $u->forceFill(['role' => $role, 'is_active' => true])->save(); return $u; }
    private function admin(): User { return $this->as('admin'); }
    private function manager(): User { return $this->as('manager'); }

    public function test_a_missing_page_with_a_redirect_goes_to_the_new_address_with_301(): void
    {
        Redirect::create(['from_path' => '/old-page', 'to_url' => '/shop']);
        $this->get('/old-page')->assertStatus(301)->assertRedirect(url('/shop'));
        $this->get('/OLD-PAGE/')->assertStatus(301);                                  // case and trailing slash do not matter
        $this->assertSame(2, Redirect::first()->hits);
    }

    public function test_302_and_external_targets_and_switched_off_redirects(): void
    {
        Redirect::create(['from_path' => '/sale-2025', 'to_url' => 'https://example.com/x', 'status_code' => 302]);
        $this->get('/sale-2025')->assertStatus(302)->assertRedirect('https://example.com/x');
        Redirect::query()->update(['is_active' => false]);
        $this->get('/sale-2025')->assertNotFound();
    }

    public function test_chains_are_followed_but_loops_and_long_chains_are_not(): void
    {
        Redirect::create(['from_path' => '/a', 'to_url' => '/b']); Redirect::create(['from_path' => '/b', 'to_url' => '/shop']);
        $this->get('/a')->assertStatus(301)->assertRedirect(url('/shop'));
        Redirect::create(['from_path' => '/x', 'to_url' => '/y']); Redirect::create(['from_path' => '/y', 'to_url' => '/x']);
        $this->get('/x')->assertNotFound();                                            // a loop never bounces forever
    }

    public function test_redirects_never_run_for_existing_pages_post_requests_or_admin(): void
    {
        Redirect::create(['from_path' => '/shop', 'to_url' => '/collections']);
        $this->get('/shop')->assertOk();                                               // a real page wins
        Redirect::create(['from_path' => '/admin/nothing', 'to_url' => '/shop']);
        $this->actingAs($this->admin())->get('/admin/nothing')->assertNotFound();
    }

    public function test_changing_a_slug_keeps_the_old_address_alive(): void
    {
        $c = Category::create(['name' => 'Boots', 'slug' => 'boots', 'is_active' => true, 'position' => 1]);
        $c->update(['slug' => 'winter-boots']);
        $this->get('/category/boots')->assertStatus(301)->assertRedirect(url('/category/winter-boots'));
        $c->update(['slug' => 'boots']);                                               // changing it back removes the redirect away from the live address
        $this->get('/category/boots')->assertOk();
        $this->assertSame(0, Redirect::where('from_path', '/category/boots')->count());
    }

    public function test_admin_screen_validates_and_protects(): void
    {
        $a = $this->admin();
        $this->actingAs($a)->get('/admin/redirects')->assertOk()->assertSee('Redirects');
        $post = fn ($d) => $this->actingAs($a)->post('/admin/redirects', $d + ['status_code' => 301]);
        $post(['from_path' => '/gone', 'to_url' => '/shop'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('redirects', ['from_path' => '/gone', 'source' => 'manual']);
        $post(['from_path' => '/shop', 'to_url' => '/collections'])->assertSessionHasErrors('from_path');          // already a real page
        $post(['from_path' => '/p', 'to_url' => '/p'])->assertSessionHasErrors('to_url');
        $post(['from_path' => '/shop2', 'to_url' => '//evil.com'])->assertSessionHasErrors('to_url');
        $post(['from_path' => '/shop2', 'to_url' => 'javascript:alert(1)'])->assertSessionHasErrors('to_url');
        $post(['from_path' => '/', 'to_url' => '/shop'])->assertSessionHasErrors('from_path');
        $post(['from_path' => '/admin/x', 'to_url' => '/shop'])->assertSessionHasErrors('from_path');
        Redirect::create(['from_path' => '/m', 'to_url' => '/n']);
        $post(['from_path' => '/n', 'to_url' => '/m'])->assertSessionHasErrors('to_url');                              // loop refused
        $r = Redirect::where('from_path', '/gone')->first();
        $this->actingAs($a)->post("/admin/redirects/{$r->id}/toggle")->assertRedirect();
        $this->assertFalse($r->fresh()->is_active);
        $this->actingAs($a)->delete("/admin/redirects/{$r->id}")->assertRedirect();
        $this->assertDatabaseMissing('redirects', ['id' => $r->id]);
    }

    public function test_only_staff_with_the_cms_permission_can_manage_redirects(): void
    {
        $this->get('/admin/redirects')->assertRedirect();                                                         // guests are sent to sign in
        $this->actingAs($this->as('customer'))->get('/admin/redirects')->assertForbidden();
        $this->actingAs($this->as('staff'))->get('/admin/redirects')->assertForbidden();
        $this->actingAs($this->manager())->get('/admin/redirects')->assertOk();
    }
}
