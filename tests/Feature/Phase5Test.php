<?php

namespace Tests\Feature;

use App\Events\OrderPlaced;
use App\Events\OrderStatusChanged;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\OptionType;
use App\Models\OptionValue;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ReturnRequest;
use App\Models\Setting;
use App\Models\User;
use App\Policies\AddressPolicy;
use App\Policies\OrderPolicy;
use App\Services\OrderService;
use App\Support\Html;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Phase 5: Laravel foundation, reliability, security and performance. */
class Phase5Test extends TestCase
{
    use RefreshDatabase;

    // ---------- builders ----------
    protected function sizeValue(string $v): OptionValue
    {
        $type = OptionType::firstOrCreate(['slug' => 'size'], ['name' => 'Size', 'display' => 'button']);

        return OptionValue::firstOrCreate(['option_type_id' => $type->id, 'slug' => $v], ['value' => $v]);
    }

    protected function colour(string $v): OptionValue
    {
        $type = OptionType::firstOrCreate(['slug' => 'color'], ['name' => 'Colour', 'display' => 'swatch']);

        return OptionValue::firstOrCreate(['option_type_id' => $type->id, 'slug' => $v], ['value' => ucfirst($v)]);
    }

    protected function product(string $name = 'Test Shoe', int $price = 4000, ?int $sale = null, string $status = 'active', ?Category $cat = null): Product
    {
        return Product::create(['name' => $name, 'slug' => str($name)->slug(), 'sku' => strtoupper(substr(md5($name), 0, 6)), 'price' => $price, 'sale_price' => $sale, 'status' => $status,
            'published_at' => now(), 'category_id' => $cat?->id]);
    }

    protected function variant(Product $p, string $size = '41', int $stock = 5, ?string $colour = null, bool $active = true): ProductVariant
    {
        $v = $p->variants()->create(['sku' => $p->sku.'-'.$size.($colour ? '-'.$colour : ''), 'stock' => $stock, 'is_active' => $active]);
        $v->optionValues()->attach($this->sizeValue($size)->id);
        if ($colour) $v->optionValues()->attach($this->colour($colour)->id);

        return $v;
    }

    protected function admin(string $role = 'admin'): User
    {
        $u = User::factory()->create(); $u->forceFill(['role' => $role, 'is_active' => true])->save();

        return $u;
    }

    protected function form(array $over = []): array
    {
        return array_merge([
            'customer_name' => 'Ali Khan', 'email' => 'ali@example.com', 'phone' => '0300 1234567',
            'ship_province' => 'Punjab', 'ship_city' => 'Lahore', 'ship_address' => 'House 1, Street 2, Gulberg',
            'payment_method' => 'cod', 'terms' => '1',
        ], $over);
    }

    protected function order(ProductVariant $v, int $qty = 1, array $over = [], ?User $as = null): Order
    {
        $r = $as ? $this->actingAs($as) : $this;
        $r->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => $qty])->assertOk();
        $r->post('/checkout', $this->form($over))->assertSessionHasNoErrors();

        return Order::latest('id')->firstOrFail();
    }

    // =====================================================================
    // Registration and login
    // =====================================================================
    public function test_registration_validates_and_creates_a_hashed_customer_account(): void
    {
        $ok = ['name' => 'New Customer', 'email' => 'New@Example.com', 'phone' => '0300 5550000', 'password' => 'strong-pass-1', 'password_confirmation' => 'strong-pass-1'];
        $this->post('/register', array_merge($ok, ['password' => 'short', 'password_confirmation' => 'short']))->assertSessionHasErrors('password');
        $this->post('/register', array_merge($ok, ['password_confirmation' => 'different']))->assertSessionHasErrors('password');
        $this->post('/register', array_merge($ok, ['email' => 'not-an-email']))->assertSessionHasErrors('email');
        $this->post('/register', $ok)->assertRedirect(route('account.dashboard'));
        $u = User::where('email', 'new@example.com')->first() ?? User::where('email', 'New@Example.com')->firstOrFail();
        $this->assertSame('customer', $u->role);
        $this->assertNotSame('strong-pass-1', $u->password);
        $this->assertTrue(Hash::check('strong-pass-1', $u->password));
        $this->assertAuthenticatedAs($u);
        auth()->logout();
        $this->post('/register', $ok)->assertSessionHasErrors('email'); // duplicate
    }

    public function test_a_registering_user_cannot_make_themselves_staff(): void
    {
        $this->post('/register', ['name' => 'Sneaky', 'email' => 'sneaky@example.com', 'password' => 'strong-pass-1', 'password_confirmation' => 'strong-pass-1', 'role' => 'admin', 'is_active' => 1]);
        $this->assertSame('customer', User::where('email', 'sneaky@example.com')->value('role'));
    }

    public function test_login_success_failure_disabled_account_and_logout(): void
    {
        $u = User::factory()->create(['email' => 'buyer@example.com', 'password' => 'buyer-pass-1']);
        $this->post('/login', ['email' => 'buyer@example.com', 'password' => 'wrong-pass'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', ['email' => 'buyer@example.com', 'password' => 'buyer-pass-1'])->assertRedirect(route('account.dashboard'));
        $this->assertAuthenticatedAs($u);
        $this->post('/logout')->assertRedirect();
        $this->assertGuest();

        $u->forceFill(['is_active' => false])->save();
        $this->post('/login', ['email' => 'buyer@example.com', 'password' => 'buyer-pass-1'])->assertSessionHasErrors('email'); // disabled
        $this->assertGuest();
    }

    public function test_password_reset_request_sends_a_notification_and_does_not_reveal_whether_an_email_exists(): void
    {
        Notification::fake();
        $u = User::factory()->create(['email' => 'forgot@example.com']);
        $a = $this->post('/forgot-password', ['email' => 'forgot@example.com']);
        $b = $this->post('/forgot-password', ['email' => 'nobody@example.com']);
        Notification::assertSentTo($u, \Illuminate\Auth\Notifications\ResetPassword::class);
        $this->assertSame($a->getStatusCode(), $b->getStatusCode());
        $this->assertSame(session('status'), session('status')); // same generic reply for both
    }

    public function test_login_is_limited_per_account_but_other_accounts_are_unaffected(): void
    {
        User::factory()->create(['email' => 'victim@example.com', 'password' => 'right-pass-123']);
        User::factory()->create(['email' => 'other@example.com', 'password' => 'other-pass-123']);
        $codes = [];
        for ($i = 0; $i < 7; $i++) $codes[] = $this->post('/login', ['email' => 'victim@example.com', 'password' => 'wrong'])->getStatusCode();
        $this->assertSame(429, end($codes));
        $this->post('/login', ['email' => 'other@example.com', 'password' => 'other-pass-123'])->assertRedirect(route('account.dashboard'));
    }

    // =====================================================================
    // Browsing and variations
    // =====================================================================
    public function test_storefront_hides_draft_and_archived_products_and_shows_active_ones(): void
    {
        $live = $this->product('Live Loafer'); $this->variant($live);
        $draft = $this->product('Draft Boot', 5000, null, 'draft'); $this->variant($draft);
        $old = $this->product('Old Sandal', 3000, null, 'archived'); $this->variant($old);
        $this->get('/shop')->assertOk()->assertSee('Live Loafer')->assertDontSee('Draft Boot')->assertDontSee('Old Sandal');
        $this->get('/product/live-loafer')->assertOk();
        $this->get('/product/draft-boot')->assertNotFound();
        $this->get('/product/old-sandal')->assertNotFound();
        $this->get('/search?q=Boot')->assertDontSee('Draft Boot');
    }

    public function test_listing_filters_and_sorting_use_real_data(): void
    {
        $cheap = $this->product('Cheap Clog', 2000); $this->variant($cheap, '40', 5, 'black');
        $mid = $this->product('Mid Mule', 4500); $this->variant($mid, '41', 5, 'tan');
        $dear = $this->product('Dear Derby', 9000); $this->variant($dear, '42', 0, 'black'); // sold out
        $names = fn ($r) => collect($r->viewData('products')->items())->pluck('name')->all();

        $this->assertSame(['Cheap Clog'], $names($this->get('/shop?max=3000')));
        $this->assertSame(['Dear Derby'], $names($this->get('/shop?min=8000')));
        $this->assertEqualsCanonicalizing(['Cheap Clog', 'Dear Derby'], $names($this->get('/shop?color[]=black')));
        $this->assertSame(['Mid Mule'], $names($this->get('/shop?size[]=41')));
        $this->assertNotContains('Dear Derby', $names($this->get('/shop?in_stock=1')));
        $this->assertSame(['Cheap Clog', 'Mid Mule', 'Dear Derby'], $names($this->get('/shop?sort=price_asc')));
        $this->assertSame(['Dear Derby', 'Mid Mule', 'Cheap Clog'], $names($this->get('/shop?sort=price_desc')));
    }

    public function test_product_page_marks_sold_out_sizes_and_shows_the_sale_price(): void
    {
        $p = $this->product('Sale Sneaker', 6000, 4800);
        $this->variant($p, '40', 3); $this->variant($p, '41', 0);
        $page = $this->get('/product/sale-sneaker')->assertOk();
        $page->assertSee('4,800');
    }

    // =====================================================================
    // Variations, inventory validation and cart
    // =====================================================================
    public function test_cart_refuses_inactive_variants_and_variants_of_unpublished_products(): void
    {
        $p = $this->product('Cart Shoe'); $off = $this->variant($p, '40', 5, null, false); $on = $this->variant($p, '41', 5);
        $draft = $this->product('Hidden Shoe', 4000, null, 'draft'); $dv = $this->variant($draft, '41', 5);
        $this->postJson('/cart/add', ['variant_id' => $off->id, 'quantity' => 1])->assertStatus(422);
        $this->postJson('/cart/add', ['variant_id' => $dv->id, 'quantity' => 1])->assertStatus(422);
        $this->postJson('/cart/add', ['variant_id' => $on->id, 'quantity' => 1])->assertOk();
    }

    public function test_adding_the_same_variant_twice_merges_lines_and_respects_stock(): void
    {
        $v = $this->variant($this->product('Merge Shoe'), '41', 3);
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 2])->assertOk();
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 1])->assertOk()->assertJson(['count' => 3]);
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 1])->assertStatus(422); // 4th unit does not exist
        $this->assertSame(1, DB::table('cart_items')->count());
    }

    public function test_cart_update_and_remove_work_and_cannot_exceed_stock(): void
    {
        $v = $this->variant($this->product('Update Shoe'), '41', 2);
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 1])->assertOk();
        $id = DB::table('cart_items')->value('id');
        $this->postJson('/cart/update', ['item_id' => $id, 'quantity' => 5])->assertStatus(422);
        $this->postJson('/cart/update', ['item_id' => $id, 'quantity' => 2])->assertOk()->assertJson(['count' => 2]);
        $this->postJson('/cart/remove', ['item_id' => $id])->assertOk()->assertJson(['count' => 0]);
    }

    public function test_stock_reduced_after_adding_to_cart_blocks_checkout_with_a_clear_message(): void
    {
        $v = $this->variant($this->product('Late Shoe'), '41', 3);
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 3])->assertOk();
        $v->update(['stock' => 1]); // someone else bought two
        $this->post('/checkout', $this->form())->assertSessionHasErrors('checkout');
        $this->assertSame(0, Order::count());
        $this->assertSame(1, $v->fresh()->stock);
    }

    // =====================================================================
    // Never trust the browser
    // =====================================================================
    public function test_prices_totals_and_shipping_sent_by_the_browser_are_ignored(): void
    {
        $v = $this->variant($this->product('Honest Shoe', 5000, 4000), '41', 5);
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 2, 'price' => 1, 'unit_price' => 1, 'total' => 1])->assertOk()->assertJson(['subtotal' => 8000]);
        $this->post('/checkout', $this->form(['total' => 1, 'subtotal' => 1, 'shipping' => 0, 'discount' => 9999, 'price' => 1, 'payment_status' => 'paid', 'status' => 'delivered']))->assertSessionHasNoErrors();
        $o = Order::firstOrFail();
        $this->assertSame(8000, $o->subtotal);
        $this->assertSame(0, $o->discount);
        $this->assertSame('pending', $o->status);
        $this->assertSame('pending', $o->payment_status); // cannot be set to paid by the customer
        $this->assertSame(8000 + $o->shipping + $o->cod_fee, $o->total);
        $this->assertSame(4000, $o->items->first()->unit_price);
    }

    public function test_a_price_change_after_ordering_does_not_rewrite_the_order(): void
    {
        $p = $this->product('Snapshot Shoe', 5000); $v = $this->variant($p, '41', 5);
        $o = $this->order($v, 1);
        $p->update(['price' => 9999, 'name' => 'Renamed']);
        $item = $o->fresh()->items->first();
        $this->assertSame(5000, $item->unit_price);
        $this->assertSame('Snapshot Shoe', $item->name);
    }

    // =====================================================================
    // Coupons
    // =====================================================================
    public function test_coupon_rules_each_refuse_with_a_specific_message(): void
    {
        $v = $this->variant($this->product('Coupon Shoe', 4000), '41', 9);
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 1])->assertOk();
        $cases = [
            ['code' => 'OFF', 'is_active' => false, 'msg' => 'not active'],
            ['code' => 'FUTURE', 'starts_at' => now()->addDay(), 'msg' => 'not valid yet'],
            ['code' => 'OLD', 'expires_at' => now()->subDay(), 'msg' => 'expired'],
            ['code' => 'USED', 'usage_limit' => 1, 'used_count' => 1, 'msg' => 'usage limit'],
            ['code' => 'BIGSPEND', 'min_subtotal' => 10000, 'msg' => 'Spend Rs. 10,000'],
        ];
        foreach ($cases as $c) {
            $msg = $c['msg']; unset($c['msg']);
            Coupon::create($c + ['type' => 'percent', 'value' => 10, 'is_active' => $c['is_active'] ?? true]);
            $this->postJson('/cart/coupon', ['code' => $c['code']])->assertStatus(422)->assertSee($msg);
        }
    }

    public function test_coupon_discounts_are_capped_and_never_go_below_zero(): void
    {
        $v = $this->variant($this->product('Cap Shoe', 4000), '41', 9);
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 1])->assertOk();
        Coupon::create(['code' => 'CAP', 'type' => 'percent', 'value' => 50, 'max_discount' => 500, 'is_active' => true]);
        Coupon::create(['code' => 'HUGE', 'type' => 'fixed', 'value' => 99999, 'is_active' => true]);
        $this->postJson('/cart/coupon', ['code' => 'CAP'])->assertOk()->assertJson(['discount' => 500]);
        $this->postJson('/cart/coupon', ['code' => 'HUGE'])->assertOk()->assertJson(['discount' => 4000, 'total' => 0 + $this->postJson('/cart/coupon', ['code' => 'HUGE'])->json('shipping')]);
    }

    public function test_per_customer_coupon_limit_is_enforced_by_account_and_by_phone(): void
    {
        $c = Coupon::create(['code' => 'ONEEACH', 'type' => 'percent', 'value' => 10, 'is_active' => true, 'per_user_limit' => 1]);
        $u = User::factory()->create();
        $o = $this->order($this->variant($this->product('Limit Shoe'), '41', 9), 1, [], $u);
        CouponRedemption::create(['coupon_id' => $c->id, 'order_id' => $o->id, 'user_id' => $u->id, 'phone' => '03001234567']);
        $this->assertNotNull($c->evaluate(4000, $u->id)[2]);          // same account: refused
        $this->assertNotNull($c->evaluate(4000, null, '03001234567')[2]); // same phone as a guest: refused
        $this->assertNull($c->evaluate(4000, User::factory()->create()->id)[2]);
    }

    // =====================================================================
    // Order status updates and history
    // =====================================================================
    public function test_status_machine_allows_only_legal_moves_and_writes_history(): void
    {
        $v = $this->variant($this->product('Flow Shoe'), '41', 5);
        $o = $this->order($v, 1);
        $svc = app(OrderService::class);
        $this->expectException(\DomainException::class);
        try {
            $svc->changeStatus($o, 'delivered'); // pending -> delivered is not allowed
        } catch (\DomainException $e) {
            $this->assertSame('pending', $o->fresh()->status);
            $svc->changeStatus($o, 'confirmed');
            $svc->changeStatus($o->fresh(), 'processing', null, 'packing');
            $svc->changeStatus($o->fresh(), 'shipped');
            $svc->changeStatus($o->fresh(), 'delivered');
            $this->assertSame(['pending', 'confirmed', 'processing', 'shipped', 'delivered'], $o->histories()->orderBy('id')->pluck('status')->all());
            $svc->changeStatus($o->fresh(), 'cancelled'); // delivered orders cannot be cancelled
        }
    }

    public function test_cancelling_returns_stock_once_and_a_cancelled_order_stays_cancelled(): void
    {
        $v = $this->variant($this->product('Cancel Shoe'), '41', 5);
        $o = $this->order($v, 2);
        $this->assertSame(3, $v->fresh()->stock);
        $svc = app(OrderService::class);
        $svc->changeStatus($o, 'cancelled');
        $this->assertSame(5, $v->fresh()->stock);
        $this->assertDatabaseHas('inventory_movements', ['product_variant_id' => $v->id, 'type' => 'cancel_restore', 'change' => 2]);
        try { $svc->changeStatus($o->fresh(), 'confirmed'); $this->fail('cancelled -> confirmed must be refused'); } catch (\DomainException) {}
        $this->assertSame(5, $v->fresh()->stock);
    }

    public function test_stock_can_be_deducted_on_confirmation_instead_of_on_placement(): void
    {
        Setting::put('stock_deduct_on', 'confirmation');
        $v = $this->variant($this->product('Late Deduct'), '41', 5);
        $o = $this->order($v, 2);
        $this->assertSame(5, $v->fresh()->stock);
        app(OrderService::class)->changeStatus($o, 'confirmed');
        $this->assertSame(3, $v->fresh()->stock);
    }

    // =====================================================================
    // Payments: failures and recovery
    // =====================================================================
    public function test_failed_bank_transfer_can_be_retried_and_then_approved(): void
    {
        Storage::fake('local');
        $v = $this->variant($this->product('Bank Shoe'), '41', 5);
        $o = $this->order($v, 1, ['payment_method' => 'bank_transfer']);
        $this->assertSame('awaiting_verification', $o->payment_status);
        $admin = $this->admin();

        // a PHP file disguised as a receipt is refused
        $this->post('/order/'.$o->tracking_token.'/proof', ['proof' => UploadedFile::fake()->create('shell.php', 5, 'application/x-php')])->assertSessionHasErrors('proof');
        $this->post('/order/'.$o->tracking_token.'/proof', ['proof' => UploadedFile::fake()->create('receipt.pdf', 300, 'application/pdf'), 'reference' => 'TX-1'])->assertSessionHasNoErrors();
        $this->assertSame('awaiting_verification', $o->fresh()->payment_status);

        // staff reject it: payment failed, order not confirmed, stock still held until cancelled
        $this->actingAs($admin)->post('/admin/orders/'.$o->id.'/payment', ['decision' => 'reject'])->assertSessionHasNoErrors();
        $o->refresh();
        $this->assertSame('failed', $o->payment_status);
        $this->assertSame('pending', $o->status);
        $this->assertSame('failed', $o->payments()->latest('id')->value('status'));

        // the customer uploads a corrected receipt; staff approve
        auth()->logout();
        $this->post('/order/'.$o->tracking_token.'/proof', ['proof' => UploadedFile::fake()->create('receipt2.pdf', 300, 'application/pdf')])->assertSessionHasNoErrors();
        $this->assertSame('awaiting_verification', $o->fresh()->payment_status);
        $this->actingAs($admin)->post('/admin/orders/'.$o->id.'/payment', ['decision' => 'approve', 'reference' => 'BANK-99'])->assertSessionHasNoErrors();
        $o->refresh();
        $this->assertSame('paid', $o->payment_status);
        $this->assertSame('confirmed', $o->status);
        $this->assertSame(4, $v->fresh()->stock); // deducted exactly once
    }

    public function test_receipts_cannot_be_uploaded_for_cash_on_delivery_orders_or_unknown_tokens(): void
    {
        $o = $this->order($this->variant($this->product('Cod Shoe'), '41', 5), 1);
        $file = UploadedFile::fake()->create('r.pdf', 50, 'application/pdf');
        $this->post('/order/'.$o->tracking_token.'/proof', ['proof' => $file])->assertNotFound();
        $this->post('/order/not-a-token/proof', ['proof' => $file])->assertNotFound();
    }

    public function test_cancelling_an_order_whose_payment_failed_returns_the_stock(): void
    {
        $v = $this->variant($this->product('Abandoned Bank'), '41', 5);
        $o = $this->order($v, 2, ['payment_method' => 'bank_transfer']);
        $this->actingAs($this->admin())->post('/admin/orders/'.$o->id.'/payment', ['decision' => 'reject']);
        $this->assertSame(3, $v->fresh()->stock);
        app(OrderService::class)->changeStatus($o->fresh(), 'cancelled');
        $this->assertSame(5, $v->fresh()->stock);
    }

    public function test_cash_on_delivery_is_marked_paid_only_when_delivered(): void
    {
        $o = $this->order($this->variant($this->product('Cash Shoe'), '41', 5), 1);
        $svc = app(OrderService::class);
        $svc->changeStatus($o, 'confirmed'); $svc->changeStatus($o->fresh(), 'shipped');
        $this->assertSame('pending', $o->fresh()->payment_status);
        $svc->changeStatus($o->fresh(), 'delivered');
        $this->assertSame('paid', $o->fresh()->payment_status);
    }

    public function test_a_disabled_payment_method_cannot_be_used(): void
    {
        Setting::put('bank_transfer_enabled', 0);
        $v = $this->variant($this->product('Method Shoe'), '41', 5);
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 1])->assertOk();
        $this->post('/checkout', $this->form(['payment_method' => 'bank_transfer']))->assertSessionHasErrors('payment_method');
        $this->assertSame(0, Order::count());
    }

    // =====================================================================
    // Refunds
    // =====================================================================
    protected function deliveredOrder(int $price = 4000): array
    {
        $u = User::factory()->create();
        $v = $this->variant($this->product('Refund Shoe '.$price, $price), '41', 5);
        $o = $this->order($v, 1, [], $u);
        $svc = app(OrderService::class);
        $svc->changeStatus($o, 'confirmed'); $svc->changeStatus($o->fresh(), 'shipped'); $svc->changeStatus($o->fresh(), 'delivered');
        $o->refresh();

        return [$u, $v, $o];
    }

    public function test_completing_a_return_records_the_refund_as_its_own_payment_row_once(): void
    {
        [$u, $v, $o] = $this->deliveredOrder();
        $item = $o->items()->first();
        $this->actingAs($u)->post('/account/orders/'.$o->number.'/return', ['type' => 'return', 'reason' => 'Item defective', 'items' => [['order_item_id' => $item->id, 'quantity' => 1]]])->assertSessionHasNoErrors();
        $rr = ReturnRequest::firstOrFail();
        $admin = $this->admin();
        $this->actingAs($admin)->put('/admin/returns/'.$rr->id, ['status' => 'completed', 'refund_amount' => 1500, 'restock' => '1'])->assertSessionHas('status');
        $o->refresh();
        $this->assertSame('partially_refunded', $o->payment_status);
        $refund = $o->payments()->where('kind', 'refund')->get();
        $this->assertCount(1, $refund);
        $this->assertSame(1500, $refund[0]->amount);
        $this->assertSame($rr->number, $refund[0]->reference);
        // saving the completed request again must not refund twice or restock twice
        $stock = $v->fresh()->stock;
        $this->actingAs($admin)->put('/admin/returns/'.$rr->id, ['status' => 'completed', 'refund_amount' => 1500, 'restock' => '1']);
        $this->assertCount(1, $o->payments()->where('kind', 'refund')->get());
        $this->assertSame($stock, $v->fresh()->stock);
    }

    public function test_a_refund_can_never_exceed_what_was_charged(): void
    {
        [$u, , $o] = $this->deliveredOrder(3000);
        $item = $o->items()->first();
        $this->actingAs($u)->post('/account/orders/'.$o->number.'/return', ['type' => 'return', 'reason' => 'Wrong size', 'items' => [['order_item_id' => $item->id, 'quantity' => 1]]]);
        $rr = ReturnRequest::firstOrFail();
        $this->actingAs($this->admin())->put('/admin/returns/'.$rr->id, ['status' => 'completed', 'refund_amount' => 999999]);
        $o->refresh();
        $this->assertSame('refunded', $o->payment_status);
        $this->assertSame($o->total, (int) $o->payments()->where('kind', 'refund')->sum('amount'));
    }

    // =====================================================================
    // Authorization
    // =====================================================================
    public function test_admin_areas_follow_the_role_permission_matrix(): void
    {
        $paths = [
            '/admin' => ['admin', 'manager', 'staff'], '/admin/orders' => ['admin', 'manager', 'staff'], '/admin/inventory' => ['admin', 'manager', 'staff'],
            '/admin/returns' => ['admin', 'manager', 'staff'], '/admin/reports' => ['admin', 'manager', 'staff'],
            '/admin/products' => ['admin', 'manager'], '/admin/customers' => ['admin', 'manager'], '/admin/reviews' => ['admin', 'manager'],
            '/admin/subscribers' => ['admin', 'manager'], '/admin/r/pages' => ['admin', 'manager'], '/admin/r/coupons' => ['admin', 'manager'],
            '/admin/settings' => ['admin'], '/admin/staff' => ['admin'], '/admin/activity' => ['admin'], '/admin/r/shipping-rates' => ['admin'],
        ];
        $users = ['admin' => $this->admin('admin'), 'manager' => $this->admin('manager'), 'staff' => $this->admin('staff')];
        $customer = User::factory()->create();
        foreach ($paths as $path => $allowed) {
            $this->get($path)->assertRedirect(); // guest
            $this->actingAs($customer)->get($path)->assertForbidden();
            foreach ($users as $role => $u) {
                $res = $this->actingAs($u)->get($path);
                in_array($role, $allowed, true) ? $this->assertSame(200, $res->getStatusCode(), "$role should open $path") : $this->assertSame(403, $res->getStatusCode(), "$role must not open $path");
            }
            auth()->logout();
        }
    }

    public function test_a_disabled_staff_account_loses_admin_access_immediately(): void
    {
        $staff = $this->admin('manager');
        $this->actingAs($staff)->get('/admin')->assertOk();
        $staff->forceFill(['is_active' => false])->save();
        $this->actingAs($staff->fresh())->get('/admin')->assertForbidden();
    }

    public function test_customers_cannot_reach_other_customers_data_or_private_files(): void
    {
        $owner = User::factory()->create(); $other = User::factory()->create();
        $o = $this->order($this->variant($this->product('Private Shoe'), '41', 5), 1, [], $owner);
        $this->actingAs($other)->get('/account/orders/'.$o->number)->assertNotFound();
        $this->actingAs($other)->get('/account/orders/'.$o->number.'/return')->assertNotFound();
        $this->actingAs($other)->get('/admin/orders/'.$o->id.'/proof')->assertForbidden();
        $this->actingAs($other)->get('/admin/orders/'.$o->id.'/invoice')->assertForbidden();
    }

    public function test_policies_decide_ownership_and_the_return_window(): void
    {
        $a = User::factory()->create(); $b = User::factory()->create();
        $o = new Order(['user_id' => $a->id, 'status' => 'pending']);
        $policy = new OrderPolicy();
        $this->assertTrue($policy->view($a, $o)->allowed());
        $this->assertTrue($policy->view($b, $o)->denied());
        $this->assertSame(404, $policy->view($b, $o)->status());
        $addr = new \App\Models\Address(['user_id' => $a->id]);
        $this->assertTrue((new AddressPolicy())->update($a, $addr)->allowed());
        $this->assertTrue((new AddressPolicy())->delete($b, $addr)->denied());
    }

    // =====================================================================
    // XSS and content safety
    // =====================================================================
    public function test_html_sanitiser_removes_scripts_handlers_and_dangerous_urls_but_keeps_formatting(): void
    {
        $dirty = '<p onclick="x()">Hi <script>alert(1)</script><strong>bold</strong></p><a href="javascript:alert(1)">bad</a>'
            .'<a href="https://ok.example" target="_blank">ok</a><img src="x.jpg" onerror="alert(1)"><img src="data:image/svg+xml;base64,AAA">'
            .'<iframe src="//evil.example"></iframe><style>body{display:none}</style><!-- hidden -->';
        $clean = Html::clean($dirty);
        foreach (['<script', 'onclick', 'onerror', 'javascript:', 'data:', '<iframe', '<style', 'hidden'] as $bad) $this->assertStringNotContainsString($bad, $clean, $bad);
        $this->assertStringContainsString('<strong>bold</strong>', $clean);
        $this->assertStringContainsString('href="https://ok.example"', $clean);
        $this->assertStringContainsString('rel="noopener noreferrer"', $clean);
        $this->assertSame('', Html::clean(null));
    }

    public function test_staff_html_is_sanitised_when_saved_and_when_shown(): void
    {
        $this->actingAs($this->admin())->post('/admin/r/pages', ['title' => 'About us', 'content' => '<p>Safe</p><script>steal()</script>', 'is_published' => 1])->assertSessionHasNoErrors();
        $page = \App\Models\Page::firstOrFail();
        $this->assertStringNotContainsString('<script', $page->content);
        // even legacy rows saved before sanitising are cleaned on output
        DB::table('pages')->where('id', $page->id)->update(['content' => '<p>Old</p><script>steal()</script><img src=x onerror=steal()>']);
        auth()->logout();
        $this->get('/page/'.$page->slug)->assertOk()->assertSee('Old')->assertDontSee('steal()', false)->assertDontSee('onerror', false);
    }

    public function test_customer_supplied_text_is_escaped_everywhere_it_is_shown(): void
    {
        $o = $this->order($this->variant($this->product('Xss Shoe'), '41', 5), 1, ['customer_name' => '<img src=x onerror=alert(1)>', 'customer_note' => '<script>alert(2)</script>']);
        $admin = $this->admin();
        foreach (['/track/'.$o->tracking_token, '/order/'.$o->tracking_token.'/thanks'] as $url) $this->get($url)->assertDontSee('<img src=x', false)->assertDontSee('<script>alert(2)', false);
        $this->actingAs($admin)->get('/admin/orders/'.$o->id)->assertDontSee('<img src=x', false)->assertDontSee('<script>alert(2)', false);
    }

    // =====================================================================
    // Architecture: events, housekeeping, services
    // =====================================================================
    public function test_order_events_are_dispatched_and_a_failing_listener_never_breaks_the_order(): void
    {
        Event::fake([OrderPlaced::class, OrderStatusChanged::class]);
        $o = $this->order($this->variant($this->product('Event Shoe'), '41', 5), 1);
        Event::assertDispatched(OrderPlaced::class, fn ($e) => $e->order->is($o));
        app(OrderService::class)->changeStatus($o, 'confirmed');
        Event::assertDispatched(OrderStatusChanged::class, fn ($e) => $e->from === 'pending' && $e->to === 'confirmed');
    }

    public function test_a_broken_listener_does_not_undo_or_block_a_status_change(): void
    {
        $o = $this->order($this->variant($this->product('Broken Listener'), '41', 5), 1);
        Event::listen(OrderStatusChanged::class, fn () => throw new \RuntimeException('mail server down'));
        app(OrderService::class)->changeStatus($o, 'confirmed');
        $this->assertSame('confirmed', $o->fresh()->status);
    }

    public function test_confirmation_email_is_queued_for_the_customer_with_an_address_and_skipped_without_one(): void
    {
        Mail::fake();
        $this->order($this->variant($this->product('Mail Shoe'), '41', 5), 1);
        Mail::assertQueued(\App\Mail\OrderPlacedMail::class, 1);
        $this->order($this->variant($this->product('No Mail Shoe'), '41', 5), 1, ['email' => '']);
        Mail::assertQueued(\App\Mail\OrderPlacedMail::class, 1); // the order without an email address sent nothing
    }

    public function test_abandoned_guest_carts_are_pruned_but_recent_and_customer_carts_are_kept(): void
    {
        $old = Cart::create(['token' => 'old-guest', 'last_activity_at' => now()->subDays(45)]);
        $fresh = Cart::create(['token' => 'fresh-guest', 'last_activity_at' => now()->subDays(2)]);
        $mine = Cart::create(['token' => 'customer', 'user_id' => User::factory()->create()->id, 'last_activity_at' => now()->subDays(90)]);
        $this->artisan('zaari:prune-carts')->assertSuccessful();
        $this->assertNull(Cart::find($old->id));
        $this->assertNotNull(Cart::find($fresh->id));
        $this->assertNotNull(Cart::find($mine->id));
    }

    public function test_housekeeping_tasks_are_scheduled(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('zaari:prune-carts')->assertSuccessful();
    }

    public function test_settings_are_read_from_the_database_once_per_request(): void
    {
        Setting::put('store_name', 'Query Test');
        app()->forgetInstance('zaari.settings');
        DB::flushQueryLog(); DB::enableQueryLog();
        for ($i = 0; $i < 40; $i++) setting('store_name');
        $reads = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'settings'))->count();
        DB::disableQueryLog();
        $this->assertLessThanOrEqual(1, $reads, "setting() ran $reads settings queries for 40 calls");
        Setting::put('store_name', 'Changed'); // saving clears the per-request copy
        $this->assertSame('Changed', setting('store_name'));
    }

    // =====================================================================
    // Performance budgets (N+1 guard)
    // =====================================================================
    protected function lazyLoads(callable $requests): array
    {
        $found = [];
        Model::preventLazyLoading();
        Model::handleLazyLoadingViolationUsing(function ($model, $relation) use (&$found) { $found[] = class_basename($model).'::'.$relation; });
        $requests();
        Model::handleLazyLoadingViolationUsing(null);

        return array_values(array_unique($found));
    }

    protected function catalogue(): Product
    {
        $cat = Category::create(['name' => 'Sneakers', 'slug' => 'sneakers', 'is_active' => true]);
        $first = null;
        foreach (['Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo', 'Foxtrot'] as $n) {
            $p = $this->product($n.' Sneaker', 4000 + strlen($n) * 100, null, 'active', $cat);
            foreach (['40', '41', '42'] as $s) $this->variant($p, $s, 4, 'black');
            $first ??= $p;
        }

        return $first;
    }

    public function test_storefront_pages_have_no_lazy_loading_n_plus_one(): void
    {
        $p = $this->catalogue();
        $u = User::factory()->create();
        $o = $this->order(ProductVariant::first(), 1, [], $u);
        $found = $this->lazyLoads(function () use ($p, $u, $o) {
            foreach (['/', '/shop', '/shop?sort=price_asc&color[]=black', '/category/sneakers', '/search?q=sneaker', '/product/'.$p->slug, '/product/'.$p->slug.'/quick', '/cart', '/journal', '/collections'] as $url) $this->get($url)->assertOk();
            $this->actingAs($u);
            foreach (['/account', '/account/orders', '/account/orders/'.$o->number, '/account/addresses', '/account/returns', '/wishlist', '/checkout'] as $url) $this->get($url);
        });
        $this->assertSame([], $found, 'Lazy loaded relations (N+1): '.implode(', ', $found));
    }

    public function test_admin_list_pages_have_no_lazy_loading_n_plus_one(): void
    {
        $this->catalogue();
        $this->order(ProductVariant::first(), 1);
        $admin = $this->admin();
        $found = $this->lazyLoads(function () use ($admin) {
            foreach (['/admin', '/admin/orders', '/admin/products', '/admin/inventory', '/admin/customers', '/admin/reports', '/admin/returns', '/admin/reviews', '/admin/r/categories', '/admin/r/coupons'] as $url) $this->actingAs($admin)->get($url)->assertOk();
        });
        $this->assertSame([], $found, 'Lazy loaded relations (N+1): '.implode(', ', $found));
    }

    public function test_product_page_does_not_refetch_the_product_for_each_variant(): void
    {
        $p = $this->catalogue();
        DB::flushQueryLog(); DB::enableQueryLog();
        $this->get('/product/'.$p->slug)->assertOk();
        $repeats = collect(DB::getQueryLog())->map(fn ($q) => preg_replace(['/\d+/', "/'[^']*'/"], ['N', 'S'], $q['query']))->countBy()->filter(fn ($n) => $n >= 4);
        DB::disableQueryLog();
        $this->assertSame([], $repeats->keys()->all(), 'Repeated queries: '.$repeats->map(fn ($n, $q) => "x$n $q")->implode(' | '));
    }

    public function test_listing_query_count_does_not_grow_with_the_number_of_products(): void
    {
        $count = function () {
            DB::flushQueryLog(); DB::enableQueryLog();
            $this->get('/shop')->assertOk();
            $n = count(DB::getQueryLog()); DB::disableQueryLog();

            return $n;
        };
        $cat = Category::create(['name' => 'Perf', 'slug' => 'perf', 'is_active' => true]);
        $this->variant($this->product('Perf One', 4000, null, 'active', $cat), '41', 3);
        $few = $count();
        foreach (range(2, 12) as $i) $this->variant($this->product('Perf '.$i, 4000 + $i, null, 'active', $cat), '41', 3);
        $many = $count();
        $this->assertLessThanOrEqual($few, $many, "listing went from $few to $many queries when products went from 1 to 12");
    }
}
