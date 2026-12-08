<?php

namespace Tests\Feature\Procurement;

use App\Models\Bale;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Pair;
use App\Models\PairSale;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Purchase;
use App\Models\ReturnRequest;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AllocationService;
use App\Services\CostService;
use App\Services\OrderService;
use App\Services\PairListingService;
use App\Services\PairSaleService;
use App\Services\PairService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Stage 5: publishing, one pair one buyer, reservations, cancellation, delivery, returns, frozen sale records. */
class Stage5StorefrontTest extends TestCase
{
    use RefreshDatabase;

    protected int $n = 0;

    protected function user(string $role = 'manager'): User
    {
        $u = User::factory()->create(); $u->forceFill(['role' => $role, 'is_active' => true])->save();

        return $u;
    }

    protected function png(string $name = 'p.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
    }

    protected function lot(string $landed = '3000.00'): Purchase
    {
        $s = Supplier::firstOrCreate(['name' => 'Bale Brothers'], ['is_active' => true]);
        $p = Purchase::create(['lot_number' => 'L5-'.random_int(1000, 99999), 'supplier_id' => $s->id, 'purchase_date' => now(), 'currency' => 'PKR', 'purchase_price' => $landed, 'purchase_price_pkr' => $landed, 'landed_cost_pkr' => $landed, 'status' => 'received', 'bales_expected' => 1]);
        Bale::create(['purchase_id' => $p->id, 'code' => $p->lot_number.'-B01', 'pairs_expected' => 0, 'pairs_received' => 0, 'status' => 'received']);

        return $p->fresh();
    }

    /** A sellable pair with everything needed to publish: price, photo, grade, size, allocated cost. */
    protected function ready(Purchase $lot, array $over = [], bool $allocate = true): Pair
    {
        Storage::fake('public');
        $pair = Pair::create(array_merge(['sku' => 'ZP-'.$lot->lot_number.'-'.sprintf('%04d', ++$this->n), 'purchase_id' => $lot->id, 'bale_id' => $lot->bales()->value('id'), 'status' => 'sellable',
            'brand' => 'Nike', 'model' => 'Air Max 90', 'shoe_type' => 'sneaker', 'size' => '42', 'size_system' => 'EU', 'colour' => 'White', 'grade' => 'B', 'defects' => 'light creasing', 'selling_price' => 7500], $over));
        app(PairService::class)->addPhotos($pair, [$this->png()], null);
        $lot->bales()->update(['pairs_received' => $lot->pairs()->count(), 'pairs_expected' => $lot->pairs()->count()]);
        if ($allocate) app(AllocationService::class)->apply($lot->fresh(), 'equal', ['confirm_partial' => true], null);

        return $pair->fresh();
    }

    protected function published(Purchase $lot, array $over = []): Pair
    {
        $p = $this->ready($lot, $over);

        return app(PairListingService::class)->publish($p, null);
    }

    protected function form(): array
    {
        return ['customer_name' => 'Buyer One', 'email' => 'b@example.com', 'phone' => '0300 1234567', 'ship_province' => 'Punjab', 'ship_city' => 'Lahore', 'ship_address' => 'House 1, Street 2, Gulberg', 'payment_method' => 'cod', 'terms' => '1'];
    }

    protected function buy(Pair $pair, ?User $as = null, array $extra = []): ?Order
    {
        $as ??= User::factory()->create();
        $this->actingAs($as)->postJson('/cart/add', ['variant_id' => $pair->product_variant_id, 'quantity' => 1])->assertOk();
        $this->actingAs($as)->post('/checkout', array_merge($this->form(), $extra))->assertSessionHasNoErrors();

        return Order::latest('id')->first();
    }

    protected function deliver(Order $o): Order
    {
        $svc = app(OrderService::class);
        $svc->changeStatus($o, 'confirmed'); $svc->changeStatus($o->fresh(), 'shipped'); $svc->changeStatus($o->fresh(), 'delivered');

        return $o->fresh();
    }

    // ---------------- Publishing rules ----------------
    public function test_a_pair_is_published_only_when_every_requirement_is_met(): void
    {
        $lot = $this->lot(); $svc = app(PairListingService::class);
        $p = $this->ready($lot);
        $this->assertSame([], $svc->blockers($p));

        $cases = [
            'selling price' => ['selling_price' => null], 'grade' => ['grade' => null], 'size' => ['size' => null], 'sellable pair' => ['status' => 'awaiting_inspection'],
        ];
        foreach ($cases as $needle => $change) {
            $x = $this->ready($lot, [], false); $x->update($change + []);
            $this->assertStringContainsString($needle, implode(' ', $svc->blockers($x->fresh())), $needle);
            try { $svc->publish($x->fresh(), null); $this->fail("published without $needle"); } catch (ValidationException) {}
            $this->assertNull($x->fresh()->product_id);
        }
        $noPhoto = Pair::create(['sku' => 'ZP-NOPHOTO', 'purchase_id' => $lot->id, 'status' => 'sellable', 'grade' => 'A', 'size' => '40', 'selling_price' => 5000]);
        $this->assertStringContainsString('photograph', implode(' ', $svc->blockers($noPhoto)));
        $noCost = $this->ready($this->lot(), [], false);                                        // lot never allocated
        $this->assertStringContainsString('Allocate the lot cost', implode(' ', $svc->blockers($noCost)));
        foreach (['unsellable', 'rejected', 'received', 'listed', 'sold', 'reserved'] as $status) {
            $y = $this->ready($this->lot(), ['status' => 'sellable']); $y->update(['status' => $status]); // own lot each time: a sold pair freezes its lot
            try { $svc->publish($y->fresh(), null); $this->fail("published a $status pair"); } catch (ValidationException) {}
        }
        $this->assertSame(0, Product::count());
    }

    public function test_publishing_creates_a_one_of_one_product_on_the_storefront(): void
    {
        $lot = $this->lot(); $p = $this->published($lot, ['defects' => 'scuff <script>alert(1)</script> on heel']);
        $p->refresh(); $product = $p->product; $variant = $p->variant;
        $this->assertSame('listed', $p->status);
        $this->assertSame(['Nike Air Max 90', 7500, 'active', $p->sku], [$product->name, $product->price, $product->status, $product->sku]);
        $this->assertSame(['Pre-owned', 'Grade B'], $product->badges);
        $this->assertSame('B: good', $product->specs['Condition']);
        $this->assertSame('42 EU', $product->specs['Size']);
        $this->assertSame([1, true, $p->sku], [$variant->stock, $variant->is_active, $variant->sku]);
        $this->assertEqualsCanonicalizing(['42', 'White'], $variant->optionValues->pluck('value')->all()); // size and colour become the variant's options
        $this->assertSame(1, $product->images()->count());
        $this->assertSame($p->photos->first()->path, $product->images->first()->path);
        $this->assertDatabaseHas('inventory_movements', ['product_variant_id' => $variant->id, 'type' => 'listing', 'change' => 1]);
        $this->assertStringContainsString('&lt;script&gt;', $product->description);   // staff text is escaped into the page
        $this->assertStringNotContainsString('<script>', $product->description);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'pair_published']);
        auth()->logout();
        $this->get('/product/'.$product->slug)->assertOk()->assertSee('Nike Air Max 90')->assertSee('Pre-owned')->assertDontSee('<script>alert(1)', false);
        $this->get('/shop')->assertOk()->assertSee('Nike Air Max 90');
        $this->get('/search?q=air+max')->assertOk()->assertSee('Nike Air Max 90');
    }

    public function test_two_pairs_of_the_same_model_are_two_independent_products(): void
    {
        $lot = $this->lot('4000.00');
        $a = $this->ready($lot, ['grade' => 'A', 'selling_price' => 9000]); $b = $this->ready($lot, ['grade' => 'C', 'selling_price' => 5000], false);
        app(AllocationService::class)->apply($lot->fresh(), 'equal', [], null);
        $svc = app(PairListingService::class);
        $a = $svc->publish($a->fresh(), null); $b = $svc->publish($b->fresh(), null);
        $this->assertNotSame($a->product->slug, $b->product->slug);
        $this->assertNotSame($a->product_id, $b->product_id);
        $this->assertSame([9000, 5000], [$a->product->price, $b->product->price]);
        $this->buy($a);
        $this->assertSame('reserved', $a->fresh()->status);
        $this->assertSame('listed', $b->fresh()->status);                 // the other pair is untouched and still for sale
        $this->assertSame(1, $b->fresh()->variant->stock);
        $this->assertSame(0, $a->fresh()->variant->stock);
    }

    // ---------------- One pair, one buyer ----------------
    public function test_ordering_a_pair_reserves_it_and_nobody_else_can_buy_it(): void
    {
        $lot = $this->lot(); $p = $this->published($lot);
        $order = $this->buy($p);
        $p->refresh();
        $this->assertSame(['reserved', $order->id], [$p->status, $p->reserved_order_id]);
        $this->assertSame(0, $p->variant->stock);
        $other = User::factory()->create();
        $this->actingAs($other)->postJson('/cart/add', ['variant_id' => $p->product_variant_id, 'quantity' => 1])->assertStatus(422); // out of stock
        $this->assertSame(1, Order::count());
        $this->assertDatabaseHas('pair_status_histories', ['pair_id' => $p->id, 'to_status' => 'reserved']);
        $this->actingAs($other)->postJson('/cart/add', ['variant_id' => $p->product_variant_id, 'quantity' => 2])->assertStatus(422);
    }

    public function test_two_customers_holding_the_same_pair_in_their_carts_only_one_can_check_out(): void
    {
        $lot = $this->lot(); $p = $this->published($lot);
        $a = User::factory()->create(); $b = User::factory()->create();
        foreach ([$a, $b] as $u) { // two separate customers, each with the same pair in their own cart (carts do not hold stock)
            $cart = \App\Models\Cart::create(['token' => 'cart-'.$u->id, 'user_id' => $u->id, 'last_activity_at' => now()]);
            $cart->items()->create(['product_variant_id' => $p->product_variant_id, 'quantity' => 1]);
        }
        $this->actingAs($a)->post('/checkout', $this->form())->assertSessionHasNoErrors();
        $this->actingAs($b)->post('/checkout', $this->form())->assertSessionHasErrors('checkout');
        $this->assertSame(1, Order::count());
        $this->assertSame(0, $p->fresh()->variant->stock);                                   // never negative
        $this->assertSame(1, $p->fresh()->histories()->where('to_status', 'reserved')->count());
    }

    public function test_the_second_order_is_refused_even_when_it_bypasses_the_cart_checks(): void
    {
        $lot = $this->lot(); $p = $this->published($lot);
        $first = $this->buy($p);
        // Simulate a stale second order for the same unit: the service itself refuses to reserve a pair that is not listed.
        $second = Order::create(['number' => 'ZR-TEST-2', 'phone' => '03001234567', 'customer_name' => 'X', 'ship_name' => 'X', 'ship_phone' => '03001234567', 'ship_province' => 'Punjab', 'ship_city' => 'Lahore', 'ship_address' => 'somewhere 123', 'subtotal' => 7500, 'discount' => 0, 'shipping' => 0, 'total' => 7500, 'payment_method' => 'cod', 'payment_status' => 'pending', 'status' => 'pending', 'tracking_token' => 'tok-second', 'placed_at' => now()]);
        $second->items()->create(['product_id' => $p->product_id, 'product_variant_id' => $p->product_variant_id, 'name' => 'x', 'sku' => $p->sku, 'unit_price' => 7500, 'original_price' => 7500, 'quantity' => 1, 'total' => 7500]);
        $this->assertThrows(fn () => app(PairSaleService::class)->reserveForOrder($second, null), \DomainException::class);
        $this->assertSame($first->id, $p->fresh()->reserved_order_id);
        $this->assertThrows(fn () => app(\App\Services\InventoryService::class)->adjust($p->product_variant_id, -1, 'sale', 'ZR-TEST-2'), \DomainException::class); // and the database-guarded stock refuses too
        $this->assertSame(0, ProductVariant::find($p->product_variant_id)->stock);
    }

    public function test_a_pair_order_reserves_the_pair_even_when_stock_is_normally_deducted_on_confirmation(): void
    {
        Setting::put('stock_deduct_on', 'confirmation');
        $lot = $this->lot(); $p = $this->published($lot);
        $this->buy($p);
        $this->assertSame('reserved', $p->fresh()->status);
        $this->assertSame(0, $p->fresh()->variant->stock);  // taken at placement, so a second customer cannot order it while staff decide
    }

    // ---------------- Cancellation ----------------
    public function test_cancelling_the_order_puts_the_pair_back_on_sale(): void
    {
        $lot = $this->lot(); $p = $this->published($lot); $order = $this->buy($p);
        app(OrderService::class)->changeStatus($order, 'cancelled');
        $p->refresh();
        $this->assertSame(['listed', null], [$p->status, $p->reserved_order_id]);
        $this->assertSame([1, 'active'], [$p->variant->stock, $p->product->status]);
        $this->assertDatabaseHas('pair_status_histories', ['pair_id' => $p->id, 'from_status' => 'reserved', 'to_status' => 'listed']);
        $this->buy($p); // someone else can now buy it
        $this->assertSame('reserved', $p->fresh()->status);
    }

    // ---------------- Delivery: sold, cost locked, frozen record ----------------
    public function test_delivery_sells_the_pair_locks_its_cost_and_freezes_the_sale_record(): void
    {
        $lot = $this->lot('3000.00'); $p = $this->published($lot); // single pair: cost basis Rs. 3,000.00
        app(CostService::class)->addCost($p, 'cleaning', '250.00', 'cleaned', null);
        $order = $this->deliver($this->buy($p));
        $p->refresh();
        $this->assertSame('sold', $p->status);
        $this->assertNotNull($p->sold_at);
        $this->assertNotNull($p->cost_locked_at);
        $this->assertSame('archived', $p->product->status);
        auth()->logout();
        $this->get('/product/'.$p->product->slug)->assertNotFound();      // a sold pair disappears from the shop
        $sale = PairSale::firstOrFail();
        $this->assertSame([$p->id, $order->id, 7500, '0.00', '7500.00', '3250.00', '4250.00', '4250.00'], [$sale->pair_id, $sale->order_id, $sale->gross_price, $sale->discount_share, $sale->net_revenue, $sale->cost_basis, $sale->gross_profit, $sale->contribution_profit]);
        $this->assertNull($sale->reversed_at);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'pair_sold']);
        $this->assertTrue(app(AllocationService::class)->isLocked($lot->fresh()));

        // a later cost correction is a flagged entry and NEVER rewrites the frozen sale
        app(CostService::class)->addCost($p->fresh(), 'repair', '500', 'warranty repair after a complaint', null);
        $this->assertSame('3750.00', $p->fresh()->cost_basis);
        $this->assertSame('3250.00', $sale->fresh()->cost_basis);
        $this->assertSame('4250.00', $sale->fresh()->gross_profit);
        $this->assertTrue(\App\Models\PairCostEntry::where('pair_id', $p->id)->where('post_sale', true)->exists());
    }

    public function test_a_coupon_discount_is_shared_across_the_order_lines_to_the_paisa(): void
    {
        $lot = $this->lot('3000.00'); $p = $this->published($lot);
        $regular = ProductVariant::create(['product_id' => Product::create(['name' => 'Plain Shoe', 'slug' => 'plain-shoe', 'sku' => 'PLAIN-1', 'price' => 2500, 'status' => 'active', 'published_at' => now()])->id, 'sku' => 'PLAIN-1-42', 'stock' => 5, 'is_active' => true]);
        Coupon::create(['code' => 'OFF333', 'type' => 'fixed', 'value' => 333, 'is_active' => true]);
        $u = User::factory()->create();
        $this->actingAs($u)->postJson('/cart/add', ['variant_id' => $p->product_variant_id, 'quantity' => 1])->assertOk();
        $this->actingAs($u)->postJson('/cart/add', ['variant_id' => $regular->id, 'quantity' => 1])->assertOk();
        $this->actingAs($u)->postJson('/cart/coupon', ['code' => 'OFF333'])->assertOk();
        $this->actingAs($u)->post('/checkout', $this->form())->assertSessionHasNoErrors();
        $order = $this->deliver(Order::latest('id')->first());
        $this->assertSame(333, $order->discount);
        $sale = PairSale::firstOrFail();
        $this->assertSame(['249.75', '7250.25', '4250.25'], [$sale->discount_share, $sale->net_revenue, $sale->gross_profit]); // 7500 x 333/10000 = 249.75
        $this->assertSame(4, $regular->fresh()->stock); // the ordinary product in the same order behaved exactly as before
    }

    public function test_selling_expenses_are_tracked_separately_and_change_only_contribution_profit(): void
    {
        $lot = $this->lot('3000.00'); $p = $this->published($lot); $this->deliver($this->buy($p));
        $sale = PairSale::firstOrFail(); $svc = app(PairSaleService::class);
        $svc->recordExpenses($sale, ['packaging_cost' => '150', 'payment_fee' => '80.50', 'other_expense' => '20'], null);
        $sale->refresh();
        $this->assertSame('4500.00', $sale->gross_profit);                                    // 7,500 revenue - 3,000 cost: unchanged by selling expenses
        $this->assertSame(['150.00', '80.50', '20.00', '4249.50'], [$sale->packaging_cost, $sale->payment_fee, $sale->other_expense, $sale->contribution_profit]);
        $this->assertSame('3000.00', $sale->cost_basis);                                         // the cost basis is untouched by selling expenses
        foreach ([['packaging_cost' => '-1'], ['payment_fee' => 'abc'], ['other_expense' => '1.234']] as $bad) $this->assertThrows(fn () => $svc->recordExpenses($sale, $bad, null), ValidationException::class);
        $this->assertSame('4249.50', $sale->fresh()->contribution_profit);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'pair_sale_expenses']);
        $this->actingAs($this->user())->post("/admin/pairs/{$p->id}/sales/{$sale->id}/expenses", ['packaging_cost' => '200', 'payment_fee' => '0', 'other_expense' => '0'])->assertSessionHasNoErrors();
        $this->assertSame('4300.00', $sale->fresh()->contribution_profit);
        $this->actingAs($this->user('staff'))->post("/admin/pairs/{$p->id}/sales/{$sale->id}/expenses", ['packaging_cost' => '1'])->assertForbidden();
    }

    // ---------------- Returns ----------------
    public function test_a_returned_order_sends_the_pair_to_inspection_not_back_to_stock(): void
    {
        $lot = $this->lot('3000.00'); $p = $this->published($lot); $order = $this->deliver($this->buy($p));
        app(OrderService::class)->changeStatus($order, 'returned');
        $p->refresh();
        $this->assertSame('awaiting_inspection', $p->status);
        $this->assertSame(0, $p->variant->stock);                    // NOT restocked
        $this->assertFalse((bool) $p->variant->is_active);
        $this->assertSame('draft', $p->product->status);
        $sale = PairSale::firstOrFail();
        $this->assertNotNull($sale->reversed_at);
        $this->assertSame('3000.00', $sale->cost_basis);             // the old sale is kept, frozen
        $this->assertNotNull($p->cost_locked_at);                     // the lot's costs stay frozen
        auth()->logout();
        $this->get('/product/'.$p->product->slug)->assertNotFound();
        $this->postJson('/cart/add', ['variant_id' => $p->product_variant_id, 'quantity' => 1])->assertStatus(422);

        // inspected again, published again, sold again: two sale rows, the first reversed
        $svc = app(PairService::class);
        $svc->transition($p, 'sellable', 'checked, fine', null);
        $again = app(PairListingService::class)->publish($p->fresh(), null);
        $this->assertSame([1, 'active', $p->product_id], [$again->variant->stock, $again->product->status, $again->product_id]); // same product, back on sale
        $this->deliver($this->buy($again));
        $this->assertSame(2, PairSale::count());
        $this->assertSame(1, PairSale::whereNull('reversed_at')->count());
    }

    public function test_a_completed_customer_return_request_also_sends_the_pair_to_inspection(): void
    {
        $lot = $this->lot('3000.00'); $p = $this->published($lot);
        $customer = User::factory()->create();
        $order = $this->deliver($this->buy($p, $customer));
        $item = $order->items()->first();
        $this->actingAs($customer)->post('/account/orders/'.$order->number.'/return', ['type' => 'return', 'reason' => 'Wrong size', 'items' => [['order_item_id' => $item->id, 'quantity' => 1]]])->assertSessionHasNoErrors();
        $rr = ReturnRequest::firstOrFail();
        $this->actingAs($this->user('admin'))->put('/admin/returns/'.$rr->id, ['status' => 'completed', 'refund_amount' => 7500, 'restock' => '1'])->assertSessionHas('status');
        $p->refresh();
        $this->assertSame('awaiting_inspection', $p->status);
        $this->assertSame(0, $p->variant->stock);                    // "restock" did not put a returned pair back on sale
        $this->assertNotNull(PairSale::firstOrFail()->reversed_at);
        $this->assertSame('refunded', $order->fresh()->payment_status);   // the existing refund recording still works
    }

    // ---------------- Manual holds ----------------
    public function test_holding_a_listed_pair_takes_it_off_sale_and_releasing_gives_it_back(): void
    {
        $lot = $this->lot(); $p = $this->published($lot); $svc = app(PairSaleService::class);
        $svc->manualReserve($p, 'Sara on WhatsApp', now()->addDay(), null);
        $p->refresh();
        $this->assertSame(['reserved', null], [$p->status, $p->reserved_order_id]);
        $this->assertSame(0, $p->variant->stock);
        $this->actingAs(User::factory()->create())->postJson('/cart/add', ['variant_id' => $p->product_variant_id, 'quantity' => 1])->assertStatus(422);
        $svc->releaseManual($p->fresh(), null, 'changed her mind');
        $p->refresh();
        $this->assertSame(['listed', 1], [$p->status, $p->variant->stock]);
        $this->buy($p);
        $this->assertThrows(fn () => $svc->releaseManual($p->fresh(), null), ValidationException::class); // reserved by an ORDER: cancel the order instead
    }

    public function test_holding_an_unlisted_pair_and_the_rules_for_holds(): void
    {
        $lot = $this->lot(); $p = $this->ready($lot); $svc = app(PairSaleService::class);
        $this->assertThrows(fn () => $svc->manualReserve($p, 'x', now()->subDay(), null), ValidationException::class);          // in the past
        $this->assertThrows(fn () => $svc->manualReserve($p, 'x', now()->addDays(91), null), ValidationException::class);       // too long
        $svc->manualReserve($p, 'held for Ali', null, null);
        $this->assertSame('reserved', $p->fresh()->status);
        $svc->releaseManual($p->fresh(), null);
        $this->assertSame('sellable', $p->fresh()->status);                                                                      // it was never listed
        $bad = $this->ready($lot, ['status' => 'awaiting_inspection'], false);
        $this->assertThrows(fn () => $svc->manualReserve($bad, 'x', null, null), ValidationException::class);
    }

    public function test_expired_holds_are_released_by_the_scheduler_and_current_ones_are_kept(): void
    {
        $lot = $this->lot('4000.00'); $old = $this->published($lot); $keep = $this->published($lot);
        $svc = app(PairSaleService::class);
        $svc->manualReserve($old, 'short hold', now()->addHour(), null);
        $svc->manualReserve($keep, 'long hold', now()->addDays(5), null);
        $this->travel(2)->hours();
        $this->artisan('zaari:release-reservations')->expectsOutputToContain('Released 1')->assertSuccessful();
        $this->assertSame(['listed', 1], [$old->fresh()->status, $old->fresh()->variant->stock]);
        $this->assertSame(['reserved', 0], [$keep->fresh()->status, $keep->fresh()->variant->stock]);
        $this->artisan('schedule:list')->expectsOutputToContain('zaari:release-reservations')->assertSuccessful();
    }

    // ---------------- Unpublish, edits, bulk ----------------
    public function test_taking_a_pair_off_sale_and_putting_it_back_reuses_the_same_product(): void
    {
        $lot = $this->lot(); $p = $this->published($lot); $svc = app(PairListingService::class); $productId = $p->product_id;
        $p = $svc->unpublish($p, null);
        $this->assertSame(['sellable', 0, false, 'draft'], [$p->status, $p->variant->stock, (bool) $p->variant->is_active, $p->product->status]);
        auth()->logout();
        $this->get('/product/'.$p->product->slug)->assertNotFound();
        $again = $svc->publish($p->fresh(), null);
        $this->assertSame([$productId, 1, 'active'], [$again->product_id, $again->variant->stock, $again->product->status]);
        $this->assertSame(1, Product::count());
        $this->assertSame(1, ProductVariant::count());
    }

    public function test_a_pair_that_is_reserved_or_just_ordered_cannot_be_taken_off_sale(): void
    {
        $lot = $this->lot(); $p = $this->published($lot); $svc = app(PairListingService::class);
        $this->buy($p);
        $this->assertThrows(fn () => $svc->unpublish($p->fresh(), null), ValidationException::class);   // reserved by an order
        $this->assertSame('reserved', $p->fresh()->status);
        $q = $this->published($this->lot());
        $q->variant->update(['stock' => 0]);                                                             // a customer's order is in flight
        $this->assertThrows(fn () => $svc->unpublish($q->fresh(), null), ValidationException::class);
        $this->assertSame('listed', $q->fresh()->status);
    }

    public function test_editing_a_listed_pair_updates_its_product(): void
    {
        $lot = $this->lot(); $p = $this->published($lot); $m = $this->user();
        $this->actingAs($m)->put("/admin/pairs/{$p->id}", ['selling_price' => 6900, 'defects' => 'new scuff on the toe', 'colour' => 'Cream'])->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame(6900, $p->product->price);
        $this->assertStringContainsString('new scuff on the toe', $p->product->description);
        $this->assertSame('Cream', $p->variant->fresh()->optionValues->firstWhere('type.slug', 'color')->value);
        Storage::fake('public');
        $this->actingAs($m)->post("/admin/pairs/{$p->id}/photos", ['photos' => [$this->png('two.png')]])->assertSessionHasNoErrors();
        $this->assertSame(2, $p->fresh()->product->images()->count());
    }

    public function test_bulk_publish_and_unpublish_report_what_could_not_be_done(): void
    {
        $lot = $this->lot('4000.00'); $a = $this->ready($lot); $b = $this->ready($lot, ['selling_price' => null], false);
        app(AllocationService::class)->apply($lot->fresh(), 'equal', [], null);
        $m = $this->user();
        $res = $this->actingAs($m)->post('/admin/pairs/bulk-listing', ['ids' => [$a->id, $b->id], 'action' => 'publish']);
        $res->assertSessionHas('status', fn ($s) => str_contains($s, '1 pair(s) published') && str_contains($s, '1 could not be done'));
        $res->assertSessionHasErrors();
        $this->assertSame(['listed', 'sellable'], [$a->fresh()->status, $b->fresh()->status]);
        $this->actingAs($m)->post('/admin/pairs/bulk-listing', ['ids' => [$a->id], 'action' => 'unpublish'])->assertSessionHas('status', fn ($s) => str_contains($s, '1 pair(s) taken off sale'));
        $this->assertSame('sellable', $a->fresh()->status);
        $this->actingAs($m)->post('/admin/pairs/bulk-listing', ['ids' => [$a->id], 'action' => 'explode'])->assertSessionHasErrors('action');
    }

    // ---------------- Permissions and privacy ----------------
    public function test_only_finance_roles_can_publish_hold_or_record_expenses_and_customers_never_see_costs(): void
    {
        $lot = $this->lot(); $p = $this->ready($lot);
        foreach (["/admin/pairs/{$p->id}/publish", "/admin/pairs/{$p->id}/unpublish", "/admin/pairs/{$p->id}/reserve", "/admin/pairs/{$p->id}/release", '/admin/pairs/bulk-listing'] as $url) {
            $this->actingAs($this->user('staff'))->post($url, ['note' => 'x', 'ids' => [$p->id], 'action' => 'publish'])->assertForbidden();
            $this->actingAs(User::factory()->create())->post($url, ['note' => 'x', 'ids' => [$p->id], 'action' => 'publish'])->assertForbidden();
        }
        $this->assertSame('sellable', $p->fresh()->status);
        $this->actingAs($this->user())->post("/admin/pairs/{$p->id}/publish")->assertSessionHasNoErrors();
        $this->assertSame('listed', $p->fresh()->status);
        $this->actingAs($this->user('staff'))->get("/admin/pairs/{$p->id}")->assertOk()->assertDontSee('Storefront')->assertDontSee('Publish to the shop');
        $this->actingAs($this->user())->get("/admin/pairs/{$p->id}")->assertOk()->assertSee('Storefront')->assertSee('Take off sale');
        auth()->logout();
        $page = $this->get('/product/'.$p->fresh()->product->slug)->assertOk();
        $page->assertDontSee('cost basis', false)->assertDontSee('Cost basis')->assertDontSee('allocated');
    }

    public function test_the_whole_life_of_a_pair_is_in_its_history(): void
    {
        $lot = $this->lot(); $p = $this->published($lot); $order = $this->deliver($this->buy($p));
        $statuses = $p->fresh()->histories()->reorder('id')->pluck('to_status')->all();
        $this->assertSame(['listed', 'reserved', 'sold'], array_slice($statuses, -3));
        $this->assertSame($lot->id, $p->fresh()->purchase_id);               // traceable to the lot it came from
        $this->assertSame($lot->supplier_id, $p->fresh()->purchase->supplier_id);
        $this->assertSame($order->id, PairSale::firstOrFail()->order_id);
    }
}
