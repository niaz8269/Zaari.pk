<?php

namespace Tests\Feature\StepA;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Showroom\MakesProducts;
use Tests\TestCase;

class AnalyticsAndFontsTest extends TestCase
{
    use RefreshDatabase, MakesProducts;

    private function zx(string $html): array
    {
        preg_match('/<script type="application\/json" id="zx-page">(.*?)<\/script>/s', $html, $m);
        $this->assertNotEmpty($m, 'page has no analytics data');

        return json_decode($m[1], true);
    }

    public function test_product_page_describes_a_view_item_with_real_data_only(): void
    {
        $p = $this->stockedProduct();
        $z = $this->zx($this->get('/product/'.$p->slug)->assertOk()->getContent());
        $this->assertSame('view_item', $z[0][0]);
        $this->assertSame($p->name, $z[0][1]['items'][0]['item_name']);
        $this->assertSame((int) $p->current_price, $z[0][1]['value']);
        $this->assertStringNotContainsString('@', json_encode($z));                      // nothing personal
    }

    public function test_shop_pages_report_list_search_and_filters(): void
    {
        $this->stockedProduct();
        $this->assertSame('view_item_list', $this->zx($this->get('/shop')->getContent())[0][0]);
        $s = $this->zx($this->get('/search?q=sneaker')->getContent());
        $this->assertSame(['search', ['search_term' => 'sneaker']], $s[0]);
    }

    public function test_checkout_and_purchase_events_carry_totals_but_no_personal_data(): void
    {
        $p = $this->stockedProduct();
        $v = $p->variants->first();
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 1])->assertOk();
        $z = $this->zx($this->get('/checkout')->assertOk()->getContent());
        $this->assertSame('begin_checkout', $z[0][0]);
        $this->assertSame(1, $z[0][1]['num_items']);

        $order = Order::create(['number' => 'ZA-T1', 'phone' => '03001234567', 'email' => 'secret@example.com', 'customer_name' => 'Secret Person', 'ship_name' => 'Secret Person', 'ship_phone' => '03001234567', 'ship_province' => 'Punjab', 'ship_city' => 'Lahore', 'ship_address' => '1 Secret Road', 'subtotal' => 8200, 'shipping' => 250, 'total' => 8450, 'payment_method' => 'cod', 'status' => 'pending', 'tracking_token' => 'tok123456789012345678901234567890']);
        \App\Models\OrderItem::create(['order_id' => $order->id, 'product_id' => $p->id, 'name' => $p->name, 'sku' => 'SKU-1', 'size' => '42', 'unit_price' => 8200, 'original_price' => 8200, 'quantity' => 1, 'total' => 8200]);
        $html = $this->get('/order/'.$order->tracking_token.'/thanks')->assertOk()->getContent();
        $z = $this->zx($html);
        $this->assertSame('purchase', $z[0][0]);
        $this->assertSame($order->number, $z[0][1]['transaction_id']);
        $json = json_encode($z);
        foreach (['Secret', 'secret@example.com', '03001234567'] as $pii) $this->assertStringNotContainsString($pii, $json);
    }

    public function test_the_data_block_cannot_break_out_of_its_script_tag(): void
    {
        $this->stockedProduct();
        $html = $this->get('/search?q='.urlencode('</script><script>alert(1)</script>'))->getContent();
        $this->assertStringNotContainsString('</script><script>alert(1)', $html);
    }

    public function test_the_script_respects_do_not_track_and_is_silent_without_ids(): void
    {
        $j = file_get_contents(resource_path('js/analytics.js'));
        foreach (['navigator.doNotTrack', 'globalPrivacyControl', "typeof window.gtag === 'function'", "typeof window.fbq === 'function'", 'zx_purchase_', "'whatsapp_click'", 'catch (e) { return false; }'] as $x) $this->assertStringContainsString($x, $j);
        $app = file_get_contents(resource_path('js/app.js'));
        $this->assertStringContainsString("import { track } from './analytics';", $app);
        $this->assertStringContainsString("'add_to_cart'", $app);
        $this->assertStringContainsString("'remove_from_cart'", $app);
        $this->assertStringContainsString("'add_to_wishlist'", $app);
        $this->assertStringContainsString("'generate_lead'", file_get_contents(resource_path('js/lead-popup.js')));
        $this->assertStringContainsString("'showroom_'", file_get_contents(resource_path('js/showroom/analytics.js')));
    }

    public function test_fonts_come_from_our_own_domain(): void
    {
        $this->stockedProduct();
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('fonts.bunny.net', $html);
        $this->assertStringContainsString('fonts/inter-latin-400-normal.woff2', $html);                          // preloaded
        foreach (['inter-latin-400', 'inter-latin-500', 'inter-latin-600', 'cormorant-garamond-latin-500', 'cormorant-garamond-latin-600'] as $f) $this->assertFileExists(public_path("fonts/$f-normal.woff2"));
        $this->assertStringNotContainsString('fonts.bunny.net', file_get_contents(resource_path('views/admin/layout.blade.php')));
        $this->assertStringContainsString('font-display: swap', file_get_contents(resource_path('css/app.css')));
    }
}
