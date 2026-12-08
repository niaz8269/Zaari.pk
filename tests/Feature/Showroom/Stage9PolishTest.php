<?php

namespace Tests\Feature\Showroom;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Stage9PolishTest extends TestCase
{
    use RefreshDatabase, MakesProducts;

    public function test_the_shop_wears_the_boutique_theme_and_the_light_logo(): void
    {
        $this->stockedProduct();
        $this->get('/')->assertOk()->assertSee('<body class="theme-boutique"', false)->assertSee('zaari-wordmark-white.svg', false)->assertDontSee('zaari-wordmark-black.svg', false);
        $css = file_get_contents(resource_path('css/boutique.css'));
        $this->assertStringContainsString('body.theme-boutique', $css);
        $this->assertStringContainsString("@import './boutique.css';", file_get_contents(resource_path('css/app.css')));
    }

    public function test_landing_shows_real_totals_and_how_it_works(): void
    {
        $this->stockedProduct();
        $r = $this->get('/virtual-store')->assertOk();
        $r->assertSee('Pairs in stock')->assertSee('Styles on show')->assertSee('Walk in')->assertSee('Look closer')->assertSee('Buy as usual');
        $s = app(\App\Services\ShowroomService::class)->stats();
        $this->assertGreaterThanOrEqual(1, $s['departments']);
        $this->assertGreaterThanOrEqual(1, $s['pairs']);
    }

    public function test_home_teaser_shows_totals_only_when_there_is_stock(): void
    {
        \App\Models\HomepageSection::firstOrCreate(['type' => 'hero'], ['title' => 'Hero', 'position' => 1, 'is_active' => true]);
        \App\Models\Banner::create(['placement' => 'hero', 'title' => 'Fresh arrivals', 'link' => '/shop', 'is_active' => true]);
        $this->get('/')->assertOk()->assertDontSee('pairs in stock');
        $this->stockedProduct();
        app(\App\Services\ShowroomService::class)->forget();
        $this->get('/')->assertOk()->assertSee('pairs in stock');
    }

    public function test_small_screen_rules_for_the_stage(): void
    {
        $v = file_get_contents(resource_path('views/shop/virtual-store.blade.php'));
        $this->assertStringContainsString('aria-label="Exit showroom"', $v);                       // icon-sized on phones, still named
        $this->assertStringContainsString('max-h-[calc(100svh-9rem)]', $v);                      // product sheet fits short phones
        $this->assertStringContainsString('aria-label="Guided tour"', $v);
        $d = file_get_contents(resource_path('js/showroom/displays.js'));
        $this->assertStringContainsString('plinth: { w: 0.66, h: 0.74 }', $d);                    // feature card must not hide the rack
    }
    public function test_the_showroom_is_one_click_from_every_page_when_enabled(): void
    {
        $this->stockedProduct();
        $this->get('/shop')->assertOk()->assertSee('href="'.route('virtual-store', ['enter' => 1]).'"', false)->assertSee('Virtual Store');
        config(['showroom.enabled' => false]);
        \App\Support\Showroom::class;
        $this->get('/shop')->assertOk()->assertDontSee('Virtual Store');
    }

    public function test_menu_links_enter_directly_but_never_on_data_saver_or_slow_links(): void
    {
        $l = file_get_contents(resource_path('js/showroom-loader.js'));
        $this->assertStringContainsString("get('enter') === '1'", $l);
        $this->assertStringContainsString("direct && cap.ok && root.dataset.hasStock === '1' && !cap.saveData && !cap.slow", $l);
        $this->assertStringContainsString("history.replaceState", $l);                           // a refresh or Back does not re-enter
        $this->get('/virtual-store?enter=1')->assertOk()->assertSee('Rather shop normally?');   // the landing page still works as the fallback
    }

    public function test_phone_hardening_rules_from_the_ios_and_android_research(): void
    {
        $i = file_get_contents(resource_path('js/showroom/index.js'));
        $this->assertStringContainsString('renderer.forceContextLoss()', $i);                    // iOS Safari limits live WebGL contexts and canvas memory
        $this->assertStringContainsString("renderer.setSize(0, 0, false)", $i);
        $this->assertStringContainsString("coarse ? 'default'", $i);                              // phones: no high-performance GPU request
        $this->assertStringContainsString("antialias: q.antialias && !(coarse && tier !== 'high')", $i);
        $this->assertStringContainsString("e.preventDefault(); if (onLost) onLost()", $i);
        $this->assertStringContainsString('touch-none', $i);                                       // dragging the scene never scrolls the page
        $l = file_get_contents(resource_path('js/showroom-loader.js'));
        $this->assertStringContainsString('async function recover()', $l);
        $this->assertStringContainsString('losses.length > 1', $l);                               // a second loss within 90 s goes one tier lighter
        $v = file_get_contents(resource_path('views/shop/virtual-store.blade.php'));
        $this->assertStringContainsString('overscroll-none', $v);
        $this->assertStringContainsString('[-webkit-touch-callout:none]', $v);
    }

    public function test_products_can_be_zoomed_on_phones_and_desktops(): void
    {
        $n = file_get_contents(resource_path('js/showroom/navigation.js'));
        foreach (['const ZMAX = 3.2', 'pinchD = gap()', "addEventListener('wheel', onWheel, { passive: false })", 'zoomBy', 'zoomReset', 'camera.userData.baseFov'] as $x) $this->assertStringContainsString($x, $n);
        $this->assertStringContainsString('setZoom(1)', $n);                                     // zoom resets whenever the camera travels
        $i = file_get_contents(resource_path('js/showroom/index.js'));
        $this->assertStringContainsString('(w / h) < 0.8 ? 46', $i);                              // tighter lens on upright phones
        $v = $this->stockedProduct() ? $this->get('/virtual-store')->assertOk() : null;
        foreach (['id="sr-zoom"', 'data-zoom="in"', 'data-zoom="out"', 'data-zoom="reset"', 'id="sr-lb"', 'id="sr-lb-img"', 'id="sr-p-enlarge"', 'Tap the photo to zoom', 'touch-action: pan-x pan-y pinch-zoom'] as $x) $v->assertSee($x, false);
        $p = file_get_contents(resource_path('js/showroom/panel.js'));
        $this->assertStringNotContainsString("track('zoom'", $p);                                // the events table only accepts its known event names
    }
}