<?php

namespace Tests\Feature\Showroom;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Motion and sound run in the browser (checked there); these tests guard the rules they must follow. */
class Stage6PolishTest extends TestCase
{
    use RefreshDatabase, MakesProducts;

    public function test_sound_is_offered_but_always_starts_off(): void
    {
        $this->stockedProduct();
        $r = $this->get('/virtual-store')->assertOk();
        $r->assertSee('id="sr-audio"', false)->assertSee('aria-pressed="false"', false)->assertSee('aria-label="Turn sound on"', false)->assertSee('Sound is off', false)->assertSee('data-audio="1"', false);
        $r->assertSee('for="sr-vol"', false)->assertSee('>Volume<', false)->assertSee('id="sr-vol"', false);            // a labelled volume control
        $this->assertMatchesRegularExpression('/id="sr-vol"[^>]*class="[^"]*\bhidden\b/', $r->getContent());              // shown only once sound is on
    }

    public function test_sound_can_be_switched_off_for_the_whole_showroom(): void
    {
        $this->stockedProduct();
        config(['showroom.audio' => false]);
        $this->get('/virtual-store')->assertOk()->assertDontSee('id="sr-audio"', false)->assertDontSee('id="sr-vol"', false)->assertSee('data-audio="0"', false);
    }

    public function test_audio_code_cannot_autoplay_and_uses_no_audio_files(): void
    {
        $a = file_get_contents(resource_path('js/showroom/audio.js'));
        $this->assertStringNotContainsString('autoplay', strtolower(str_replace('autoplay rules', '', $a)));
        // A track is only ever played if the admin uploaded one (passed in as `music`); nothing is bundled or autoplayed.
        $this->assertSame(1, substr_count($a, 'new Audio('));
        $this->assertStringContainsString("if (!music || !ctx) return false;", $a);
        foreach (['.mp3', '.wav', '.ogg', '.m4a', 'fetch(', 'XMLHttpRequest'] as $x) $this->assertStringNotContainsString($x, $a, "no downloaded audio: $x");
        $this->assertStringContainsString("read(K.on, '0')", $a);                                // default is off
        $this->assertStringContainsString('el.addEventListener(\'pointerdown\', go, { once: true })', $a);   // a remembered "on" waits for a real gesture
        $this->assertStringContainsString('createDynamicsCompressor', $a);                          // everything stays gentle
        $this->assertStringContainsString('await ctx.resume()', $a);
        // the context is created only inside ensure(), which only enable() calls
        $this->assertSame(1, substr_count($a, 'new AC()'));
        $this->assertMatchesRegularExpression('/function ensure\(\)[^}]*new AC\(\)/s', $a);
        $index = file_get_contents(resource_path('js/showroom/index.js'));
        $this->assertStringContainsString('audio.dispose()', $index);                              // released on exit
    }

    public function test_motion_effects_respect_reduced_motion_and_quality(): void
    {
        $i = file_get_contents(resource_path('js/showroom/index.js'));
        $this->assertStringContainsString("q.detail === 'full' && !reducedMotion", $i);            // dust: high quality only, never with reduced motion
        $this->assertStringContainsString('store.fx.setLightLevel(1)', $i);                        // reduced motion: lights simply on
        $this->assertStringContainsString('displays.reveal({ instant: reducedMotion || instant })', $i);
        $this->assertStringContainsString('if (reducedMotion || instant)', $i);
        $d = file_get_contents(resource_path('js/showroom/displays.js'));
        $this->assertStringContainsString('if (instant || reducedMotion)', $d);
        $this->assertStringContainsString('if (reducedMotion) return;', $d);                       // no selection pulse
        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('@media (prefers-reduced-motion: reduce) { .sr-bump { animation: none; } }', $css);
        $b = file_get_contents(resource_path('js/showroom/scene/building.js'));
        $this->assertStringContainsString('calm', $b);                                             // ambient light breathing can be switched off
    }

    public function test_the_guide_mentions_sound_and_the_s_shortcut(): void
    {
        $u = file_get_contents(resource_path('js/showroom/ui.js'));
        $this->assertStringContainsString('<kbd>S</kbd>', $u);
        $this->assertStringContainsString('off by default', $u);
        $this->assertStringContainsString("k === 's'", $u);
    }

    public function test_bundle_budgets_hold_after_polish(): void
    {
        $dir = public_path('build/assets');
        if (! glob("$dir/showroom-*.js")) $this->markTestSkipped('Assets are not built.');
        $heavy = collect(glob("$dir/showroom-*.js"))->reject(fn ($f) => str_contains($f, 'showroom-loader'))->map(fn ($f) => strlen(gzencode(file_get_contents($f), 6)))->first();
        $loader = collect(glob("$dir/showroom-loader-*.js"))->map(fn ($f) => strlen(gzencode(file_get_contents($f), 6)))->first();
        $this->assertLessThan(280 * 1024, $heavy);
        $this->assertLessThan(60 * 1024, $loader);
    }
}
