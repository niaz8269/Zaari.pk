<?php

namespace Tests\Feature;

use App\Http\Controllers\CheckoutController;
use App\Mail\OrderStatusMail;
use App\Models\Address;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\NewsletterSubscriber;
use App\Models\Order;
use App\Models\OptionType;
use App\Models\OptionValue;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ReturnRequest;
use App\Models\Setting;
use App\Models\StockNotification;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Phase 4: customer journeys, edge cases and the fixes found in the functionality audit. */
class Phase4Test extends TestCase
{
    use RefreshDatabase;

    protected function variant(int $stock = 5, string $name = 'Test Shoe', string $sku = 'T-1', ?Product $product = null, string $size = '41'): ProductVariant
    {
        $type = OptionType::firstOrCreate(['slug' => 'size'], ['name' => 'Size', 'display' => 'button']);
        $sv = OptionValue::firstOrCreate(['option_type_id' => $type->id, 'slug' => $size], ['value' => $size]);
        $product ??= Product::create(['name' => $name, 'slug' => str($name)->slug(), 'sku' => $sku, 'price' => 4000, 'status' => 'active']);
        $v = $product->variants()->create(['sku' => $sku.'-'.$size, 'stock' => $stock]);
        $v->optionValues()->attach($sv->id);

        return $v;
    }

    protected function data(array $over = []): array
    {
        return array_merge([
            'customer_name' => 'Ali Khan', 'email' => 'ali@example.com', 'phone' => '0300 1234567',
            'ship_province' => 'Punjab', 'ship_city' => 'Lahore', 'ship_address' => 'House 1, Street 2, Gulberg',
            'payment_method' => 'cod', 'terms' => '1',
        ], $over);
    }

    protected function admin(): User
    {
        $u = User::factory()->create(); $u->forceFill(['role' => 'admin', 'is_active' => true])->save();

        return $u;
    }

    protected function placeOrder(ProductVariant $v, int $qty = 1, array $over = [], ?User $as = null): Order
    {
        $r = $as ? $this->actingAs($as) : $this;
        $r->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => $qty])->assertOk();
        $r->post('/checkout', $this->data($over))->assertSessionHasNoErrors()->assertRedirect();

        return Order::latest('id')->firstOrFail();
    }

    // ---------- phone numbers ----------
    public function test_every_pakistani_phone_format_normalises_to_the_same_number(): void
    {
        foreach (['+923001234567', '0300 1234567', '0092 300-1234567', '923001234567', '03001234567', '300-1234567'] as $in) {
            $this->assertSame('03001234567', CheckoutController::normalizePhone($in), $in);
        }
        $this->assertNull(CheckoutController::normalizePhone(''));
    }

    public function test_order_lookup_works_with_any_phone_format(): void
    {
        $o = $this->placeOrder($this->variant(), 1, ['phone' => '+92 300 1234567']);
        $this->assertSame('03001234567', $o->phone);
        $this->post('/track-order', ['number' => $o->number, 'phone' => '0300-1234567'])->assertRedirect(route('order.track', $o->tracking_token));
        $this->post('/track-order', ['number' => $o->number, 'phone' => '0345 0000000'])->assertSessionHasErrors('number');
    }

    // ---------- previously crashing pages ----------
    public function test_returns_page_loads_for_a_customer_with_a_request(): void
    {
        $u = User::factory()->create();
        $o = $this->placeOrder($this->variant(), 1, [], $u);
        $o->update(['status' => 'delivered', 'delivered_at' => now()]);
        $this->actingAs($u)->get('/account/returns')->assertOk();
        $this->actingAs($u)->get('/account/orders/'.$o->number.'/return')->assertOk();
    }

    public function test_back_in_stock_request_is_saved_only_for_sold_out_sizes(): void
    {
        $out = $this->variant(0);
        $this->postJson('/back-in-stock', ['variant_id' => $out->id, 'email' => 'Wait@Example.com'])->assertOk()->assertJson(['ok' => true]);
        $this->assertDatabaseHas('stock_notifications', ['product_variant_id' => $out->id, 'email' => 'wait@example.com']);
        $in = $this->variant(3, 'Other Shoe', 'T-2');
        $this->postJson('/back-in-stock', ['variant_id' => $in->id, 'email' => 'x@example.com'])->assertStatus(422);
        $this->assertSame(1, StockNotification::count());
    }

    // ---------- checkout ----------
    public function test_checkout_quote_reflects_an_applied_coupon(): void
    {
        $v = $this->variant(5);
        Coupon::create(['code' => 'SAVE10', 'type' => 'percent', 'value' => 10, 'is_active' => true]);
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 1])->assertOk();
        $this->postJson('/cart/coupon', ['code' => 'save10'])->assertOk();
        $this->getJson('/checkout/quote?province=Punjab&city=Lahore&method=cod')->assertOk()->assertJson(['discount' => 400, 'coupon' => 'SAVE10']);
        $this->postJson('/cart/coupon', ['code' => 'NOPE'])->assertStatus(422);
        $this->postJson('/cart/coupon', ['code' => ''])->assertOk();
        $this->getJson('/checkout/quote?province=Punjab&city=Lahore&method=cod')->assertJson(['discount' => 0]);
    }

    public function test_checkout_keeps_what_the_customer_typed_after_an_error(): void
    {
        $this->postJson('/cart/add', ['variant_id' => $this->variant()->id, 'quantity' => 1])->assertOk();
        $this->post('/checkout', $this->data(['phone' => '12345', 'customer_name' => 'Sara Ahmed', 'ship_city' => 'Karachi', 'ship_province' => 'Sindh']))
            ->assertSessionHasErrors('phone')->assertSessionHasInput('customer_name', 'Sara Ahmed');
        $page = $this->get('/checkout');
        $page->assertOk()->assertSee('Sara Ahmed', false);
    }

    public function test_same_checkout_form_submitted_twice_creates_one_order_and_one_deduction(): void
    {
        $v = $this->variant(5);
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 2])->assertOk();
        $d = $this->data(['idempotency_key' => 'key-123']);
        $first = $this->post('/checkout', $d);
        $second = $this->post('/checkout', $d);
        $first->assertRedirect();
        $this->assertSame($first->headers->get('Location'), $second->headers->get('Location'));
        $this->assertSame(1, Order::count());
        $this->assertSame(3, $v->fresh()->stock);
    }

    public function test_a_limited_coupon_cannot_be_over_used_when_the_order_is_saved(): void
    {
        $v = $this->variant(5);
        $c = Coupon::create(['code' => 'ONCE', 'type' => 'fixed', 'value' => 100, 'is_active' => true, 'usage_limit' => 1, 'used_count' => 0]);
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 1])->assertOk();
        $this->postJson('/cart/coupon', ['code' => 'ONCE'])->assertOk();
        $c->update(['used_count' => 1]); // another customer used it in the meantime
        $this->post('/checkout', $this->data())->assertSessionHasErrors('checkout');
        $this->assertSame(0, Order::count());
        $this->assertSame(5, $v->fresh()->stock);
    }

    public function test_cod_fee_is_stored_separately_from_shipping_and_totals_add_up(): void
    {
        Setting::put('cod_fee', 150);
        $o = $this->placeOrder($this->variant(), 1);
        $this->assertSame(150, $o->cod_fee);
        $this->assertSame($o->subtotal - $o->discount + $o->shipping + $o->cod_fee, $o->total);
    }

    public function test_guest_who_ticks_news_and_offers_becomes_a_subscriber(): void
    {
        $this->placeOrder($this->variant(), 1, ['marketing_consent' => '1']);
        $this->assertDatabaseHas('newsletter_subscribers', ['email' => 'ali@example.com', 'source' => 'checkout', 'email_consent' => true]);
    }

    public function test_invalid_checkout_inputs_are_rejected_and_no_order_or_stock_change_happens(): void
    {
        $v = $this->variant(5);
        $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 1])->assertOk();
        foreach ([['phone' => '12345'], ['ship_province' => 'Atlantis'], ['ship_address' => 'abc'], ['payment_method' => 'bitcoin'], ['email' => 'nope'], ['terms' => null]] as $bad) {
            $this->post('/checkout', $this->data($bad))->assertSessionHasErrors();
        }
        $this->assertSame(0, Order::count());
        $this->assertSame(5, $v->fresh()->stock);
    }

    public function test_script_in_customer_name_is_escaped_on_the_tracking_page(): void
    {
        $o = $this->placeOrder($this->variant(), 1, ['customer_name' => '<script>alert(1)</script>']);
        $this->get('/track/'.$o->tracking_token)->assertOk()->assertDontSee('<script>alert(1)</script>', false);
    }

    // ---------- cancellation ----------
    public function test_pending_order_cancels_at_once_and_stock_returns(): void
    {
        $u = User::factory()->create();
        $v = $this->variant(5);
        $o = $this->placeOrder($v, 2, [], $u);
        $this->assertSame(3, $v->fresh()->stock);
        $this->actingAs($u)->post('/account/orders/'.$o->number.'/cancel', ['reason' => 'Changed my mind'])->assertSessionHas('status');
        $this->assertSame('cancelled', $o->fresh()->status);
        $this->assertSame(5, $v->fresh()->stock);
    }

    public function test_confirmed_order_becomes_a_cancellation_request_that_staff_can_approve_or_decline(): void
    {
        $u = User::factory()->create();
        $v = $this->variant(5);
        $o = $this->placeOrder($v, 1, [], $u);
        app(OrderService::class)->changeStatus($o, 'confirmed');
        $this->actingAs($u)->post('/account/orders/'.$o->number.'/cancel', ['reason' => 'Wrong size'])->assertSessionHas('status');
        $o->refresh();
        $this->assertSame('confirmed', $o->status);
        $this->assertNotNull($o->cancel_requested_at);
        // both screens that show the request must render
        $this->actingAs($u)->get('/account/orders/'.$o->number)->assertOk()->assertSee('Cancellation requested on')->assertDontSee('Request cancellation');
        $this->actingAs($this->admin())->get('/admin/orders/'.$o->id)->assertOk()->assertSee('Customer asked to cancel')->assertSee('Approve and cancel')->assertSee('Decline')->assertSee('Wrong size');
        $this->actingAs($u)->post('/account/orders/'.$o->number.'/cancel')->assertSessionHasErrors('cancel'); // already asked

        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/orders/'.$o->id.'/cancel-request', ['decision' => 'decline'])->assertSessionHas('status');
        $this->assertNull($o->fresh()->cancel_requested_at);
        $this->assertSame('confirmed', $o->fresh()->status);

        $this->actingAs($u)->post('/account/orders/'.$o->number.'/cancel', ['reason' => 'Still want to cancel'])->assertSessionHas('status');
        $this->actingAs($admin)->post('/admin/orders/'.$o->id.'/cancel-request', ['decision' => 'approve'])->assertSessionHas('status');
        $this->assertSame('cancelled', $o->fresh()->status);
        $this->assertSame(5, $v->fresh()->stock);
    }

    public function test_shipped_order_cannot_be_cancelled_by_the_customer(): void
    {
        $u = User::factory()->create();
        $o = $this->placeOrder($this->variant(), 1, [], $u);
        $svc = app(OrderService::class);
        $svc->changeStatus($o, 'confirmed'); $svc->changeStatus($o->fresh(), 'shipped');
        $this->actingAs($u)->post('/account/orders/'.$o->number.'/cancel')->assertSessionHasErrors('cancel');
        $this->assertSame('shipped', $o->fresh()->status);
    }

    public function test_a_customer_cannot_cancel_or_view_someone_elses_order(): void
    {
        $owner = User::factory()->create(); $other = User::factory()->create();
        $o = $this->placeOrder($this->variant(), 1, [], $owner);
        $this->actingAs($other)->get('/account/orders/'.$o->number)->assertNotFound();
        $this->actingAs($other)->post('/account/orders/'.$o->number.'/cancel')->assertNotFound();
    }

    // ---------- status emails & admin atomicity ----------
    public function test_customer_gets_emails_when_order_ships_is_delivered_or_cancelled_but_not_for_internal_steps(): void
    {
        $o = $this->placeOrder($this->variant(), 1);
        Mail::fake();
        $svc = app(OrderService::class);
        $svc->changeStatus($o, 'confirmed');
        $svc->changeStatus($o->fresh(), 'processing');
        Mail::assertNotQueued(OrderStatusMail::class);
        $svc->changeStatus($o->fresh(), 'shipped');
        $svc->changeStatus($o->fresh(), 'delivered');
        Mail::assertQueued(OrderStatusMail::class, 2);
    }

    public function test_admin_order_update_is_all_or_nothing(): void
    {
        $o = $this->placeOrder($this->variant(), 1);
        $this->actingAs($this->admin())->put('/admin/orders/'.$o->id, ['status' => 'delivered', 'courier' => 'TCS', 'tracking_number' => 'X1'])->assertSessionHasErrors('status');
        $o->refresh();
        $this->assertSame('pending', $o->status);
        $this->assertNull($o->courier);
        $this->assertNull($o->tracking_number);
    }

    // ---------- returns ----------
    public function test_return_requests_validate_the_replacement_size_and_block_duplicates(): void
    {
        $u = User::factory()->create();
        $v = $this->variant(5);
        $o = $this->placeOrder($v, 1, [], $u);
        $o->update(['status' => 'delivered', 'delivered_at' => now()]);
        $item = $o->items()->first();
        $foreign = $this->variant(5, 'Another Shoe', 'T-9');

        $bad = ['type' => 'exchange', 'reason' => 'Wrong size', 'items' => [['order_item_id' => $item->id, 'quantity' => 1, 'exchange_variant_id' => $foreign->id]]];
        $this->actingAs($u)->post('/account/orders/'.$o->number.'/return', $bad)->assertSessionHasErrors('return');
        $this->assertSame(0, ReturnRequest::count());

        $size42 = $this->variant(4, 'Test Shoe', 'T-1', $v->product, '42');
        $ok = ['type' => 'exchange', 'reason' => 'Wrong size', 'items' => [['order_item_id' => $item->id, 'quantity' => 1, 'exchange_variant_id' => $size42->id]]];
        $this->actingAs($u)->post('/account/orders/'.$o->number.'/return', $ok)->assertSessionHasNoErrors()->assertRedirect(route('account.returns'));
        $this->assertSame(1, ReturnRequest::count());
        $this->actingAs($u)->get('/account/returns')->assertOk();
        $this->actingAs($u)->post('/account/orders/'.$o->number.'/return', $ok)->assertSessionHasErrors('return'); // duplicate
        $this->assertSame(1, ReturnRequest::count());
    }

    public function test_admin_can_choose_not_to_restock_a_returned_item(): void
    {
        $u = User::factory()->create();
        $v = $this->variant(5);
        $o = $this->placeOrder($v, 1, [], $u);
        $o->update(['status' => 'delivered', 'delivered_at' => now()]);
        $item = $o->items()->first();
        $this->actingAs($u)->post('/account/orders/'.$o->number.'/return', ['type' => 'return', 'reason' => 'Item defective', 'items' => [['order_item_id' => $item->id, 'quantity' => 1]]])->assertSessionHasNoErrors();
        $rr = ReturnRequest::firstOrFail();
        $this->actingAs($this->admin())->put('/admin/returns/'.$rr->id, ['status' => 'completed', 'restock' => '0', 'refund_amount' => 4000])->assertSessionHas('status');
        $this->assertSame(4, $v->fresh()->stock); // 5 - 1 sold, nothing put back
    }

    // ---------- account ----------
    public function test_customer_can_change_password_only_with_the_current_one(): void
    {
        $u = User::factory()->create(['password' => 'old-password-1']);
        $this->actingAs($u)->post('/account/password', ['current_password' => 'wrong', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])->assertSessionHasErrors('current_password');
        $this->actingAs($u)->post('/account/password', ['current_password' => 'old-password-1', 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->actingAs($u)->post('/account/password', ['current_password' => 'old-password-1', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])->assertSessionHasNoErrors();
        $this->assertTrue(\Hash::check('new-password-1', $u->fresh()->password));
        $this->actingAs($u)->get('/account/profile')->assertOk()->assertSee('Change password');
    }

    public function test_profile_update_cannot_change_email_or_role(): void
    {
        $u = User::factory()->create(['email' => 'keep@example.com']);
        $this->actingAs($u)->post('/account/profile', ['name' => 'New Name', 'phone' => '+92 300 1234567', 'email' => 'hacker@example.com', 'role' => 'admin'])->assertSessionHasNoErrors();
        $u->refresh();
        $this->assertSame('keep@example.com', $u->email);
        $this->assertSame('customer', $u->role);
        $this->assertSame('03001234567', $u->phone);
    }

    public function test_customer_can_edit_own_address_but_not_someone_elses(): void
    {
        $u = User::factory()->create(); $other = User::factory()->create();
        $mine = Address::create(['user_id' => $u->id, 'name' => 'Me', 'phone' => '03001234567', 'province' => 'Punjab', 'city' => 'Lahore', 'address' => 'Old street 12345', 'is_default' => true]);
        $theirs = Address::create(['user_id' => $other->id, 'name' => 'Them', 'phone' => '03001234567', 'province' => 'Punjab', 'city' => 'Lahore', 'address' => 'Their street 123', 'is_default' => true]);
        $new = ['name' => 'Me Again', 'phone' => '0301 2345678', 'province' => 'Sindh', 'city' => 'Karachi', 'address' => 'New street 4567, DHA'];
        $this->actingAs($u)->get('/account/addresses')->assertOk();
        $this->actingAs($u)->put('/account/addresses/'.$mine->id, $new)->assertSessionHasNoErrors();
        $this->assertSame('Karachi', $mine->fresh()->city);
        $this->assertSame('03012345678', $mine->fresh()->phone);
        $this->assertTrue((bool) $mine->fresh()->is_default);
        $this->actingAs($u)->put('/account/addresses/'.$theirs->id, $new)->assertNotFound();
        $this->assertSame('Lahore', $theirs->fresh()->city);
    }

    // ---------- search ----------
    public function test_search_handles_plurals_and_typos_and_ranks_name_matches_first(): void
    {
        $cat = Category::create(['name' => 'Sneakers', 'slug' => 'sneakers', 'is_active' => true]);
        Product::create(['name' => 'Everyday Sneaker', 'slug' => 'everyday-sneaker', 'sku' => 'S-1', 'price' => 5000, 'status' => 'active', 'category_id' => $cat->id]);
        Product::create(['name' => 'Court Loafer', 'slug' => 'court-loafer', 'sku' => 'L-1', 'price' => 6000, 'status' => 'active', 'short_description' => 'A smart alternative to a sneaker.']);
        $this->get('/search?q=sneakers')->assertOk()->assertSee('Everyday Sneaker');
        $r = $this->get('/search?q=snekaer')->assertOk();
        $r->assertSee('Showing results for')->assertSee('Everyday Sneaker');
        $this->get('/search?q=snekaer&exact=1')->assertDontSee('Showing results for')->assertDontSee('Everyday Sneaker');
        $this->get('/search?q=zzzzqq')->assertOk()->assertSee('No results found');
        $this->getJson('/search/suggest?q=lofer')->assertOk()->assertJsonPath('corrected', 'loafer');
        $html = $this->get('/search?q=sneaker')->getContent();
        $this->assertLessThan(strpos($html, 'Court Loafer'), strpos($html, 'Everyday Sneaker')); // name match before description match
    }

    public function test_cart_activity_does_not_use_up_the_register_login_or_checkout_rate_limits(): void
    {
        $v = $this->variant(50);
        // 15 normal cart actions in a minute (each route has its own limit, they must not share one bucket)
        for ($i = 0; $i < 15; $i++) $this->postJson('/cart/add', ['variant_id' => $v->id, 'quantity' => 1])->assertOk();
        $this->postJson('/cart/coupon', ['code' => 'NONE'])->assertStatus(422);
        $this->post('/register', ['name' => 'Rate Limit', 'email' => 'rate@example.com', 'password' => 'rate-limit-pw', 'password_confirmation' => 'rate-limit-pw'])->assertRedirect(route('account.dashboard'));
        auth()->logout();
        $this->post('/login', ['email' => 'rate@example.com', 'password' => 'rate-limit-pw'])->assertRedirect();
        // but the limits still protect login: repeated wrong passwords are stopped
        auth()->logout();
        $last = 0;
        for ($i = 0; $i < 12; $i++) $last = $this->post('/login', ['email' => 'rate@example.com', 'password' => 'wrong'])->getStatusCode();
        $this->assertSame(429, $last);
    }

    // ---------- full journey ----------
    public function test_full_customer_journey_from_search_to_delivery_tracking_and_review(): void
    {
        Mail::fake();
        $cat = Category::create(['name' => 'Sneakers', 'slug' => 'sneakers', 'is_active' => true]);
        $p = Product::create(['name' => 'Everyday Sneaker', 'slug' => 'everyday-sneaker', 'sku' => 'J-1', 'price' => 5000, 'sale_price' => 4500, 'status' => 'active', 'category_id' => $cat->id]);
        $v41 = $this->variant(2, 'Everyday Sneaker', 'J-1', $p, '41');
        $v42 = $this->variant(0, 'Everyday Sneaker', 'J-1', $p, '42');
        Coupon::create(['code' => 'WELCOME10', 'type' => 'percent', 'value' => 10, 'is_active' => true]);

        // 1. finds the product by searching (with a typo), opens it and sees stock per size
        $this->get('/search?q=everyday+snekaer')->assertOk()->assertSee('Everyday Sneaker');
        $this->get('/product/everyday-sneaker')->assertOk()->assertSee('Everyday Sneaker');
        // 2. the sold-out size cannot be bought; the in-stock one can; asking for more than stock is refused
        $this->postJson('/cart/add', ['variant_id' => $v42->id, 'quantity' => 1])->assertStatus(422);
        $this->postJson('/cart/add', ['variant_id' => $v41->id, 'quantity' => 3])->assertStatus(422);
        $this->postJson('/cart/add', ['variant_id' => $v41->id, 'quantity' => 2])->assertOk()->assertJson(['count' => 2]);
        // 3. changes the quantity, applies a coupon (bad one first)
        $this->postJson('/cart/update', ['item_id' => CartItem::firstOrFail()->id, 'quantity' => 1])->assertOk()->assertJson(['count' => 1]);
        $this->postJson('/cart/coupon', ['code' => 'FAKE'])->assertStatus(422);
        $this->postJson('/cart/coupon', ['code' => 'WELCOME10'])->assertOk()->assertJson(['discount' => 450]);
        // 4. registers, checks out with a saved address, receives the confirmation
        $this->post('/register', ['name' => 'Journey Customer', 'email' => 'journey@example.com', 'phone' => '+92 300 7654321', 'password' => 'journey-pass-1', 'password_confirmation' => 'journey-pass-1'])->assertSessionHasNoErrors();
        $u = User::where('email', 'journey@example.com')->firstOrFail();
        $this->actingAs($u)->get('/checkout')->assertOk()->assertSee('Place order');
        $this->actingAs($u)->post('/checkout', $this->data(['email' => 'journey@example.com', 'save_address' => '1', 'phone' => '0300-7654321']))->assertSessionHasNoErrors();
        $o = Order::where('email', 'journey@example.com')->firstOrFail();
        $this->assertSame(4500 - 450, $o->subtotal - $o->discount);
        $this->assertSame(1, $v41->fresh()->stock);
        $this->assertSame('WELCOME10', $o->coupon_code);
        $this->assertSame(1, Coupon::where('code', 'WELCOME10')->value('used_count'));
        $this->assertDatabaseHas('addresses', ['user_id' => $u->id, 'city' => 'Lahore']);
        $this->get('/order/'.$o->tracking_token.'/thanks')->assertOk()->assertSee($o->number);
        Mail::assertQueued(\App\Mail\OrderPlacedMail::class, 1);
        // 5. the order is in the customer's history and can be tracked
        $this->actingAs($u)->get('/account/orders')->assertOk()->assertSee($o->number);
        $this->get('/track/'.$o->tracking_token)->assertOk()->assertSee('Order placed');
        // 6. admin confirms, ships with a courier and tracking number, then delivers
        $admin = $this->admin();
        $this->actingAs($admin)->put('/admin/orders/'.$o->id, ['status' => 'confirmed'])->assertSessionHas('status');
        $this->actingAs($admin)->put('/admin/orders/'.$o->id, ['status' => 'shipped', 'courier' => 'TCS', 'tracking_number' => 'TCS-998877'])->assertSessionHas('status');
        $this->get('/track/'.$o->tracking_token)->assertOk()->assertSee('TCS-998877');
        $this->actingAs($admin)->put('/admin/orders/'.$o->id, ['status' => 'delivered'])->assertSessionHas('status');
        Mail::assertQueued(OrderStatusMail::class, 2); // shipped + delivered
        $o->refresh();
        $this->assertSame('delivered', $o->status);
        $this->assertSame('paid', $o->payment_status); // cash collected on delivery
        // 7. the customer can now review the product, and the review waits for approval
        $this->actingAs($u)->post('/account/reviews/'.$p->slug, ['rating' => 5, 'title' => 'Great', 'body' => 'Fits true to size and feels great.'])->assertSessionHas('status');
        $this->assertDatabaseHas('reviews', ['product_id' => $p->id, 'status' => 'pending']);
        // 8. reporting reflects the sale
        $this->actingAs($admin)->get('/admin/reports')->assertOk()->assertSee('Everyday Sneaker');
    }

    // ---------- admin ----------
    public function test_settings_are_validated_and_at_least_one_payment_method_stays_on(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->put('/admin/settings', ['store_email' => 'not-an-email', 'instagram_url' => 'javascript:alert(1)', 'ga4_id' => 'bad', 'cod_enabled' => '1'])
            ->assertSessionHasErrors(['store_email', 'instagram_url', 'ga4_id']);
        $this->actingAs($admin)->put('/admin/settings', ['store_email' => 'info@zaari.pk'])->assertSessionHasErrors('cod_enabled');
        $this->actingAs($admin)->put('/admin/settings', ['store_email' => 'info@zaari.pk', 'cod_enabled' => '1', 'whatsapp_number' => '+92 300 1234567'])->assertSessionHasNoErrors();
        $this->assertSame('info@zaari.pk', Setting::get('store_email'));
        $this->assertSame('923001234567', Setting::get('whatsapp_number'));
    }

    public function test_reports_open_for_admin_export_csv_and_stay_closed_to_customers(): void
    {
        $this->placeOrder($this->variant(), 2);
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/reports')->assertOk()->assertSee('Sales by category')->assertSee('Cash on Delivery');
        $csv = $this->actingAs($admin)->get('/admin/reports/payment/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('"Cash on Delivery",1,', $csv);
        $this->actingAs($admin)->get('/admin/reports/nope/export')->assertNotFound();
        $this->actingAs(User::factory()->create())->get('/admin/reports')->assertForbidden();
        auth()->logout();
        $this->get('/admin/reports')->assertRedirect();
    }
}
