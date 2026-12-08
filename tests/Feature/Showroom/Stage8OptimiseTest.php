<?php

namespace Tests\Feature\Showroom;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Frame rate and memory are measured in the browser (see ZAARI_3D_PERFORMANCE_REPORT.md); these guard the rules. */
class Stage8OptimiseTest extends TestCase
{
    use RefreshDatabase, MakesProducts;

    public function test_quality_menu_retry_toast_and_slow_note_are_present(): void
    {
        $this->stockedProduct();
        $r = $this->get('/virtual-store')->assertOk();
        foreach (['id="sr-quality"', 'aria-haspopup="true"', 'id="sr-retry"', 'id="sr-toast"', 'id="sr-slow"'] as $x) $r->assertSee($x, false);
        $r->assertSee('Try again, lighter', false)->assertSee('Continue Shopping', false);
    }

    public function test_tiers_get_progressively_lighter(): void
    {
        $c = file_get_contents(resource_path('js/showroom/capability.js'));
        preg_match_all('/dpr: ([\d.]+)/', $c, $m);
        $this->assertSame(['2', '1.5', '1'], $m[1]);
        $this->assertStringContainsString('saveData', $c);
        $this->assertStringContainsString('effectiveType', $c);
    }

    public function test_idle_throttle_and_watchdog_are_wired_but_never_fight_a_manual_choice(): void
    {
        $i = file_get_contents(resource_path('js/showroom/index.js'));
        $this->assertStringContainsString('document.hidden', $i);
        $this->assertStringContainsString('monitor.push(dt)', $i);
        $this->assertStringContainsString('idle ? 24', $i);
        $l = file_get_contents(resource_path('js/showroom-loader.js'));
        $this->assertStringContainsString("zs_quality_auto", $l);
        $this->assertStringContainsString("getItem('zs_quality')", $l);
    }

    public function test_watchdog_logic_behaves(): void
    {
        $node = trim((string) @shell_exec('where node 2>NUL') ?: (string) @shell_exec('command -v node 2>/dev/null'));
        if ($node === '') $this->markTestSkipped('node is not available');
        $src = str_replace('export ', '', file_get_contents(resource_path('js/showroom/perf.js')));
        $js = $src . <<<'JS'
const slow = createMonitor({ windowFrames: 10, warmup: 5 }); let fired = 0;
for (let i = 0; i < 40; i++) if (slow.push(0.1)) fired++;
const fast = createMonitor({ windowFrames: 10, warmup: 5 }); let f2 = 0;
for (let i = 0; i < 200; i++) if (fast.push(0.016)) f2++;
console.log(JSON.stringify([fired, f2, stepDown('high'), stepDown('balanced'), stepDown('performance')]));
JS;
        $f = tempnam(sys_get_temp_dir(), 'perf') . '.js'; file_put_contents($f, $js);
        $out = trim((string) shell_exec('node ' . escapeshellarg($f))); @unlink($f);
        $this->assertSame('[1,0,"balanced","performance",null]', $out);
    }

    public function test_bundle_budgets(): void
    {
        $m = json_decode(@file_get_contents(public_path('build/manifest.json')), true);
        if (! $m) $this->markTestSkipped('assets not built');
        $size = fn ($k) => strlen(gzencode(file_get_contents(public_path('build/' . $m[$k]['file'])), 6));
        $this->assertLessThan(8 * 1024, $size('resources/js/showroom-loader.js'), 'loader stays tiny');
        $this->assertLessThan(280 * 1024, $size('resources/js/showroom/index.js'), 'showroom chunk budget');
    }
}
