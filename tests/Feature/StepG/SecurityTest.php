<?php

namespace Tests\Feature\StepG;

use App\Models\Category;
use App\Models\Page;
use App\Models\Review;
use App\Models\User;
use App\Support\Html;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\Feature\Showroom\MakesProducts;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase, MakesProducts;

    private function user(string $role): User
    {
        $u = User::factory()->create();
        $u->forceFill(['role' => $role, 'is_active' => true])->save();

        return $u;
    }

    public function test_security_headers_are_on_every_kind_of_page(): void
    {
        foreach (['/', '/login', '/sitemap.xml', '/robots.txt', '/definitely-not-here'] as $path) {
            $h = $this->get($path)->headers;
            $this->assertSame('nosniff', $h->get('X-Content-Type-Options'), $path);
            $this->assertSame('SAMEORIGIN', $h->get('X-Frame-Options'), $path);
            $csp = (string) $h->get('Content-Security-Policy');
            foreach (["object-src 'none'", "base-uri 'self'", "form-action 'self'", "frame-ancestors 'self'"] as $d) $this->assertStringContainsString($d, $csp, $path);
        }
    }

    public function test_admin_pages_are_never_cacheable_by_a_shared_cache(): void
    {
        $r = $this->actingAs($this->user('admin'))->get(route('admin.dashboard'));
        $cc = (string) $r->headers->get('Cache-Control');
        $this->assertTrue(str_contains($cc, 'private') || str_contains($cc, 'no-store'), $cc);
        $this->assertStringContainsString('noindex', $r->getContent());
    }

    public function test_every_admin_route_refuses_visitors_and_customers(): void
    {
        $customer = $this->user('customer');
        $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'admin') && in_array('GET', $r->methods(), true) && ! str_contains($r->uri(), '{'));
        $this->assertGreaterThan(40, $routes->count());
        foreach ($routes as $r) {
            $url = '/'.$r->uri();
            $this->get($url)->assertRedirectContains(route('login'));                               // not signed in
            $this->actingAs($customer)->get($url)->assertStatus(403);                       // signed in, but not staff
            auth()->logout();
            $this->app['auth']->forgetGuards();
        }
    }

    public function test_the_staff_role_is_kept_out_of_content_money_and_settings_areas(): void
    {
        $this->actingAs($this->user('staff'));
        $cat = Category::create(['name' => 'Boots', 'slug' => 'boots', 'is_active' => true, 'position' => 1]);
        $page = Page::create(['title' => 'P', 'slug' => 'p', 'content' => 'x']);
        foreach ([route('admin.settings'), route('admin.showroom.settings'), route('admin.redirects.index'), route('admin.reviews'), route('admin.resource.index', 'pages'), route('admin.resource.index', 'categories'), route('admin.preview', ['page', $page->id])] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('admin.resource.duplicate', ['pages', $page->id]))->assertForbidden();
        $this->postJson(route('admin.resource.reorder', 'banners'), ['ids' => [1, 2]])->assertForbidden();
        $this->put(route('admin.resource.update', ['categories', $cat->id]), ['name' => 'Hacked'])->assertForbidden();
        $this->assertSame('Boots', $cat->fresh()->name);
    }

    public function test_a_manager_cannot_reach_the_admin_only_areas(): void
    {
        $this->actingAs($this->user('manager'));
        $this->get(route('admin.settings'))->assertForbidden();
        $this->get(route('admin.users'))->assertForbidden();
        $this->get(route('admin.activity'))->assertForbidden();
    }

    public function test_canonical_addresses_must_be_http_or_https(): void
    {
        $c = Category::create(['name' => 'Boots', 'slug' => 'boots', 'is_active' => true, 'position' => 1]);
        $url = route('admin.resource.update', ['categories', $c->id]);
        $base = ['name' => 'Boots', 'slug' => 'boots', 'is_active' => 1, 'position' => 1];
        $this->actingAs($this->user('manager'));
        foreach (['javascript:alert(1)', 'ftp://x.test/a', 'data:text/html,x', '//evil.test', 'not a url'] as $bad) {
            $this->put($url, $base + ['canonical_url' => $bad])->assertSessionHasErrors('canonical_url');
        }
        $this->put($url, $base + ['canonical_url' => 'https://zaari.pk/shop'])->assertSessionHasNoErrors();
    }

    public function test_the_html_cleaner_stops_the_classic_script_tricks(): void
    {
        $payloads = ['<img src=x onerror=alert(1)>', '<a href="javascript:alert(1)">x</a>', '<a href="JaVaScRiPt:alert(1)">x</a>', '<a href="&#106;avascript:alert(1)">x</a>', '<svg><script>alert(1)</script></svg>', '<iframe src="//evil"></iframe>', '<p onclick="x()">hi</p>', '<a href="data:text/html;base64,PHNjcmlwdD4=">d</a>', '<style>@import "x"</style>', '<form action="//evil"><input name=a></form>', '<meta http-equiv="refresh" content="0;url=//evil">', '<base href="//evil/">', '<img src="https://x.test/a.png" srcset="javascript:alert(1)">'];
        foreach ($payloads as $p) {
            $out = Html::clean($p);
            $this->assertDoesNotMatchRegularExpression('/on\w+\s*=|javascript:|<script|<iframe|<style|<form|<meta|<base|data:text|<svg|srcset/i', $out, $p);
        }
        $this->assertStringContainsString('rel="noopener noreferrer"', Html::clean('<a href="https://ok.test" target="_blank">ok</a>'));
    }

    public function test_review_replies_and_report_notes_are_escaped(): void
    {
        $p = $this->stockedProduct();
        $r = Review::create(['product_id' => $p->id, 'author_name' => '<b>Hi</b>', 'rating' => 5, 'body' => '<script>x</script>', 'status' => 'approved', 'reply' => '<img src=x onerror=alert(1)>', 'replied_at' => now()]);
        $html = $this->get('/product/'.$p->slug)->getContent();
        $this->assertStringNotContainsString('<script>x</script>', $html);
        $this->assertStringNotContainsString('<img src=x onerror', $html);
        $this->post(route('reviews.report', $r), ['reason' => 'other', 'note' => '<script>alert(1)</script>']);
        $admin = $this->actingAs($this->user('manager'))->get(route('admin.reviews', ['status' => 'reported']))->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $admin);
    }

    public function test_public_forms_are_rate_limited(): void
    {
        $p = $this->stockedProduct();
        $r = Review::create(['product_id' => $p->id, 'author_name' => 'A', 'rating' => 5, 'body' => 'x', 'status' => 'approved']);
        $last = 200;
        for ($i = 0; $i < 8; $i++) $last = $this->post(route('reviews.report', $r), ['reason' => 'other'])->getStatusCode();
        $this->assertSame(429, $last);
    }

    public function test_signed_links_cannot_be_forged_or_reused_for_another_account(): void
    {
        $victim = $this->user('customer');
        $victim->forceFill(['marketing_consent' => true])->save();
        $other = $this->user('customer');
        $url = URL::signedRoute('marketing.unsubscribe', ['user' => $other->id]);
        $forged = str_replace('/'.$other->id.'?', '/'.$victim->id.'?', $url);

        $this->get($forged)->assertForbidden();
        $this->get(route('marketing.unsubscribe', ['user' => $victim->id]))->assertForbidden();
        $this->assertTrue((bool) $victim->fresh()->marketing_consent);
    }

    public function test_uploads_cannot_run_as_programs_and_laravel_file_route_is_off(): void
    {
        $ht = file_get_contents(public_path('.htaccess'));
        $this->assertStringContainsString('RewriteRule ^uploads/.*\.(php|phtml|phar', $ht);
        $this->assertLessThan(strpos($ht, 'Send Requests To Front Controller'), strpos($ht, '^uploads/'), 'the rule must come before the front controller');
        $this->assertFalse(config('filesystems.disks.local.serve'));
        $this->assertFileDoesNotExist(public_path('robots.txt'));
    }

    public function test_private_uploads_are_not_on_the_public_disk(): void
    {
        $src = file_get_contents(app_path('Http/Controllers/CheckoutController.php')).file_get_contents(app_path('Services/PurchaseService.php')).file_get_contents(app_path('Services/ReturnService.php'));
        foreach (["'payment-proofs', 'local'", "'local'", "'return-photos', 'local'"] as $needle) $this->assertStringContainsString($needle, $src);
    }

    public function test_error_pages_do_not_leak_internals(): void
    {
        $body = $this->get('/definitely-not-here')->assertNotFound()->getContent();
        foreach (['Stack trace', 'vendor/laravel', 'APP_KEY', 'Whoops', 'SQLSTATE'] as $leak) $this->assertStringNotContainsString($leak, $body);
    }

    public function test_session_cookies_are_hardened_in_production_config(): void
    {
        $this->assertTrue(config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
    }
}
