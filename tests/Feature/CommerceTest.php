<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OptionType;
use App\Models\OptionValue;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CartService;
use App\Services\InventoryService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommerceTest extends TestCase
{
    use RefreshDatabase;

    protected function variant(int $stock = 5, int $price = 4000, ?int $sale = null): ProductVariant
    {
        $size = OptionType::create(['name' => 'Size', 'slug' => 'size', 'display' => 'button']);
        $sv = OptionValue::create(['option_type_id' => $size->id, 'value' => '41', 'slug' => '41']);
        $p = Product::create(['name' => 'Test Shoe', 'slug' => 'test-shoe', 'sku' => 'T-1', 'price' => $price, 'sale_price' => $sale, 'status' => 'active']);
        $v = $p->variants()->create(['sku' => 'T-1-41', 'stock' => $stock]);
        $v->optionValues()->attach($sv->id);

        return $v;
    }

    protected function checkoutData(array $over = []): array
    {
        return array_merge([
            'customer_name' => 'Ali Khan', 'email' => 'ali@example.com', 'phone' => '03001234567',
            'ship_province' => 'Punjab', 'ship_city' => 'Lahore', 'ship_address' => 'House 1, Street 2, Gulberg',
            'payment_method' => 'cod', 'terms' => '1',
        ], $over);
    }

    public function test_add_to_cart_rejects_more_than_stock(): void
    {
        $v = $this->variant(2);
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 3])->assertStatus(422);
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 2])->assertOk()->assertJson(['count' => 2]);
    }

    public function test_out_of_stock_variant_cannot_be_added(): void
    {
        $v = $this->variant(0);
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 1])->assertStatus(422);
    }

    public function test_checkout_creates_order_and_deducts_stock_with_movement(): void
    {
        $v = $this->variant(5, 4000);
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 2])->assertOk();

        $res = $this->post('/checkout', $this->checkoutData());
        $order = Order::first();
        $res->assertRedirect(route('order.thanks', $order->tracking_token));

        $this->assertSame(3, $v->fresh()->stock);
        $this->assertSame(8000, $order->subtotal);
        $this->assertTrue($order->stock_deducted);
        $this->assertDatabaseHas('inventory_movements', ['product_variant_id' => $v->id, 'change' => -2, 'type' => 'sale', 'stock_after' => 3]);
    }

    public function test_bank_transfer_order_waits_for_verification(): void
    {
        $v = $this->variant(5);
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 1]);
        $this->post('/checkout', $this->checkoutData(['payment_method' => 'bank_transfer']))->assertSessionHasNoErrors();
        $order = Order::first();
        $this->assertSame('awaiting_verification', $order->payment_status);
        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'status' => 'awaiting_verification']);
        app(OrderService::class)->verifyPayment($order, true);
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_cancelling_restores_stock_exactly_once(): void
    {
        $v = $this->variant(5);
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 2]);
        $this->post('/checkout', $this->checkoutData());
        $order = Order::first();

        $svc = app(OrderService::class);
        $svc->changeStatus($order, 'cancelled');
        $this->assertSame(5, $v->fresh()->stock);
        $svc->changeStatus($order->fresh(), 'cancelled');
        $this->assertSame(5, $v->fresh()->stock, 'second cancel must not restore stock again');
    }

    public function test_oversell_is_blocked_at_checkout_when_stock_changes_after_carting(): void
    {
        $v = $this->variant(3);
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 3]);
        app(InventoryService::class)->setStock($v->id, 1); // someone else bought some

        $this->post('/checkout', $this->checkoutData())->assertSessionHasErrors('checkout');
        $this->assertSame(0, Order::count());
        $this->assertSame(1, $v->fresh()->stock);
    }

    public function test_invalid_pakistani_phone_is_rejected(): void
    {
        $v = $this->variant();
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 1]);
        $this->post('/checkout', $this->checkoutData(['phone' => '12345']))->assertSessionHasErrors('phone');
        $this->assertSame(0, Order::count());
    }

    public function test_coupon_percent_and_minimum_subtotal(): void
    {
        $v = $this->variant(5, 4000);
        Coupon::create(['code' => 'TEN', 'type' => 'percent', 'value' => 10, 'min_subtotal' => 3000, 'is_active' => true]);
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 1]);
        $this->post('/cart/coupon', ['code' => 'ten'])->assertSessionHasNoErrors();

        $summary = app(CartService::class)->summary('Punjab', 'Lahore');
        $this->assertSame(400, $summary['discount']);
        $this->assertSame(3600 + $summary['shipping'], $summary['total']);

        Coupon::create(['code' => 'BIG', 'type' => 'fixed', 'value' => 500, 'min_subtotal' => 99999, 'is_active' => true]);
        $this->post('/cart/coupon', ['code' => 'BIG'])->assertSessionHasErrors('coupon');
    }

    public function test_sale_price_is_used_and_expired_sale_ignored(): void
    {
        $v = $this->variant(5, 4000, 3000);
        $this->assertSame(3000, $v->fresh('product')->current_price);
        $v->product->update(['sale_ends_at' => now()->subDay()]);
        $this->assertSame(4000, $v->fresh('product')->current_price);
    }

    public function test_customer_cannot_access_admin_and_cannot_self_promote(): void
    {
        $user = User::factory()->create(['email' => 'c@example.com']);
        $this->actingAs($user)->get('/admin')->assertForbidden();
        $this->actingAs($user)->post('/account/profile', ['name' => 'Xa', 'email' => 'c@example.com', 'role' => 'admin'])->assertSessionHasNoErrors();
        $this->assertSame('customer', $user->fresh()->role);
    }

    public function test_staff_role_cannot_open_settings_but_admin_can(): void
    {
        $staff = User::factory()->create(); $staff->forceFill(['role' => 'staff', 'is_active' => true])->save();
        $admin = User::factory()->create(); $admin->forceFill(['role' => 'admin', 'is_active' => true])->save();
        $this->actingAs($staff)->get('/admin/settings')->assertForbidden();
        $this->actingAs($staff)->get('/admin/orders')->assertOk();
        $this->actingAs($admin)->get('/admin/settings')->assertOk();
    }

    public function test_guest_is_redirected_from_admin_to_login(): void
    {
        $this->get('/admin')->assertRedirect();
    }

    public function test_storefront_pages_render(): void
    {
        $this->variant();
        foreach (['/', '/shop', '/product/test-shoe', '/cart', '/login', '/register', '/size-guide', '/faqs', '/track-order', '/sitemap.xml', '/robots.txt'] as $url) {
            $this->get($url)->assertOk();
        }
    }
}
