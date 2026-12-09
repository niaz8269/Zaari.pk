<?php

namespace Tests\Feature\StepH;

use Tests\TestCase;

/** Guards for the iPhone zoom-lag fix. The behaviour itself is tested in tests/js/capability.test.mjs (node --test). */
class ZoomSmoothnessTest extends TestCase
{
    private function js(string $f): string
    {
        return file_get_contents(resource_path('js/showroom/'.$f));
    }

    public function test_missing_device_memory_is_not_read_as_a_weak_phone(): void
    {
        $c = $this->js('capability.js');
        $this->assertStringContainsString("typeof navigator.deviceMemory === 'number'", $c);
        $this->assertStringNotContainsString('navigator.deviceMemory || (coarse ? 4 : 8)', $c);
        $this->assertStringContainsString('memKnown && mem <= 4', $c);
    }

    public function test_the_frame_cap_never_applies_while_the_visitor_is_interacting(): void
    {
        $i = $this->js('index.js');
        $this->assertStringContainsString('const interacting = nav.busy || (performance.now() - lastInput) < 1200;', $i);
        $this->assertStringContainsString('const cap = interacting ? 0 :', $i);
        $this->assertStringContainsString("nav.on('zoom', wake)", $i, 'the +/- buttons sit outside the canvas and must wake the renderer');
    }

    public function test_a_pinch_or_easing_zoom_counts_as_busy_and_the_readout_is_written_once_per_frame(): void
    {
        $n = $this->js('navigation.js');
        $this->assertStringContainsString('pinchD > 0 || Math.abs(tz - zoom) > 0.002', $n);
        $u = $this->js('ui.js');
        $this->assertStringContainsString('requestAnimationFrame(() => { zReq = 0;', $u);
        $this->assertStringContainsString('cancelAnimationFrame(zReq)', $u);
    }

    public function test_the_stage_still_blocks_browser_gestures_so_a_pinch_is_ours(): void
    {
        $this->assertStringContainsString('touch-none', $this->js('index.js'));
    }
}
