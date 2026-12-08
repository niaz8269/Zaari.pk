<?php

namespace Tests\Feature\Showroom;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The navigation itself runs in the browser (checked there); these tests guard the HTML controls and the rules it relies on. */
class Stage3NavigationTest extends TestCase
{
    use RefreshDatabase, MakesProducts;

    public function test_every_control_is_real_html_with_an_accessible_name(): void
    {
        $r = $this->get('/virtual-store')->assertOk();
        foreach (['Showroom controls', 'Previous department', 'Next department', 'Departments', 'Tour', 'How to explore', 'Navigation guide', 'Got it', 'Exit showroom', 'Normal shop', 'Skip intro', 'Floor plan of the showroom', 'Close departments', 'Current department'] as $s) $r->assertSee($s, false);
        $r->assertSee('role="status" aria-live="polite"', false);            // arrivals are announced to screen readers
        $r->assertSee('aria-modal="true"', false)->assertSee('aria-pressed="false"', false)->assertSee('aria-haspopup="dialog"', false);
        $r->assertSee('data-nav="prev"', false)->assertSee('data-nav="next"', false)->assertSee('data-nav="menu"', false)->assertSee('data-nav="tour"', false)->assertSee('data-nav="guide"', false);
    }

    public function test_each_department_card_can_link_to_its_ordinary_page(): void
    {
        $departments = config('showroom.departments');
        $this->assertCount(10, $departments);
        foreach ($departments as $d) {
            $this->assertNotEmpty($d['link']);
            $this->assertStringStartsWith('/', $d['link']);                      // conventional pages on this site
        }
        $this->stockedProduct();
        $html = $this->get('/virtual-store')->getContent();
        $this->assertStringContainsString('data-data-url=', $html);               // the scene loads its departments and products from the data endpoint
        foreach (['/collections/new-arrivals', '/shop?q=nike'] as $link) $this->assertStringContainsString($link, $html);   // each listed department links to its ordinary page
    }

    public function test_the_stage_is_closed_until_visitors_choose_to_enter_and_exit_is_always_there(): void
    {
        $html = $this->get('/virtual-store')->getContent();
        $this->assertMatchesRegularExpression('/id="sr-stage"[^>]*class="[^"]*\bhidden\b/', $html);          // hidden by default
        $this->assertMatchesRegularExpression('/id="sr-stage"[^>]*aria-hidden="true"/', $html);
        $this->assertSame(2, preg_match_all('/data-sr-exit/', $html) >= 2 ? 2 : 0);                          // HUD exit and error-screen back button
        $this->assertStringContainsString(route('shop'), $html);                                           // always one click from normal shopping
    }

    public function test_navigation_code_enforces_the_comfort_limits(): void
    {
        $src = file_get_contents(resource_path('js/showroom/navigation.js'));
        $this->assertStringContainsString('-1.0, 1.0', $src);                // yaw limited to about 57 degrees
        $this->assertStringContainsString('-0.4, 0.4', $src);                // pitch limited to about 23 degrees
        $this->assertStringContainsString('clamp(0.9 + dist * 0.11, 1.3, 3.4)', $src);   // glide duration capped: speed and acceleration stay gentle
        $this->assertStringNotContainsString('rotation.z', $src);            // no camera roll
        $this->assertStringContainsString('if (reducedMotion', $src);        // reduced motion: instant moves, no tour
    }

    public function test_bundle_budgets_still_hold_after_navigation(): void
    {
        $dir = public_path('build/assets');
        if (! glob("$dir/showroom-*.js")) $this->markTestSkipped('Assets are not built.');
        $heavy = collect(glob("$dir/showroom-*.js"))->reject(fn ($f) => str_contains($f, 'showroom-loader'))->map(fn ($f) => strlen(gzencode(file_get_contents($f), 6)))->first();
        $this->assertLessThan(280 * 1024, $heavy);
    }
}
