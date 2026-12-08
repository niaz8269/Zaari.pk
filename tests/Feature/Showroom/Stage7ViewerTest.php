<?php

namespace Tests\Feature\Showroom;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Stage7ViewerTest extends TestCase
{
    use RefreshDatabase, MakesProducts;

    public function test_the_panel_has_an_accessible_3d_viewer_that_is_closed_by_default(): void
    {
        $this->stockedProduct();
        $r = $this->get('/virtual-store')->assertOk();
        foreach (['id="sr-p-3d"', 'View in 3D', 'id="sr-p-3d-host"', '3D model viewer. Drag to rotate', 'aria-label="3D viewer controls"', 'data-3d="reset"', 'data-3d="spin"', 'data-light="studio"', 'data-light="warm"', 'data-light="cool"', 'Reset view', 'Auto-rotate'] as $s) $r->assertSee($s, false);
        $this->assertMatchesRegularExpression('/id="sr-p-3d"[^>]*class="[^"]*\bhidden\b/', $r->getContent());        // only shown for products that have a real model
        $this->assertMatchesRegularExpression('/id="sr-p-3d-host"[^>]*class="[^"]*\bhidden\b/', $r->getContent());
    }

    public function test_the_viewer_code_is_lazy_honest_and_cleans_up(): void
    {
        $v = file_get_contents(resource_path('js/showroom/modelviewer.js'));
        foreach (['OrbitControls', 'GLTFLoader', 'enablePan = true', 'minDistance', 'maxDistance', 'listenToKeyEvents', 'dispose()', 'env.dispose()', 'renderer.dispose()', 'controls.dispose()'] as $s) $this->assertStringContainsString($s, $v);
        $this->assertStringContainsString("autoRotate = false", $v);                                    // never spins by itself
        $this->assertStringContainsString('!!on && !reducedMotion', $v);
        $p = file_get_contents(resource_path('js/showroom/panel.js'));
        $this->assertStringContainsString("await import('./modelviewer.js')", $p);                       // loaded only when someone asks for it
        $this->assertStringContainsString('if (!product?.model) return;', $p);                          // no model, no viewer: photographs are never passed off as 3D
        $this->assertStringContainsString("textContent = h.label", $v);                                  // hotspot text is never inserted as HTML
        $this->assertStringNotContainsString('innerHTML', $v);
        $dir = public_path('build/assets');
        if (glob("$dir/modelviewer-*.js")) {
            $main = collect(glob("$dir/showroom-*.js"))->reject(fn ($f) => str_contains($f, 'showroom-loader'))->first();
            $this->assertStringNotContainsString('GLTFLoader', file_get_contents($main), 'the viewer must stay out of the main showroom chunk');
        }
    }
}
