<?php

namespace Tests\Feature\Showroom;

use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShowroomEvent;
use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Stage5ShoppingTest extends TestCase
{
    use RefreshDatabase, MakesProducts;

    protected function form(): array
    {
        return ['customer_name' => 'Showroom Buyer', 'email' => 'b@example.com', 'phone' => '0300 1234567', 'ship_province' => 'Punjab', 'ship_city' => 'Lahore', 'ship_address' => 'House 1, Street 2, Gulberg', 'payment_method' => 'cod', 'terms' => '1'];
    }

    protected function add(User $u, Product $p, ?string $source = 'showroom', int $qty = 1)
    {
        return $this->actingAs($u)->postJson('/cart/add', array_filter(['variant_id' => $p->variants()->first()->id, 'quantity' => $qty, 'source' => $source], fn ($v) => $v !== null));
    }

    public function test_adding_from_the_showroom_uses_the_normal_cart_and_marks_the_line(): void
    {
        $u = User::factory()->create(); $p = $this->stockedProduct();
        $this->add($u, $p)->assertOk()->assertJsonPath('count', 1)->assertJsonPath('ok', true);
        $this->assertSame('showroom', CartItem::firstOrFail()->source);
        $this->actingAs($u)->get('/cart')->assertOk()->assertSee($p->name);                         // it is in the same bag the normal site shows
        $this->add($u, $p, null)->assertOk()->assertJsonPath('count', 2);                            // adding again the ordinary way keeps the original source
        $this->assertSame(['showroom', 2], [CartItem::first()->source, CartItem::first()->quantity]);
    }

    public function test_ordinary_adds_have_no_source_and_a_bad_source_is_rejected(): void
    {
        $u = User::factory()->create(); $p = $this->stockedProduct();
        $this->add($u, $p, null)->assertOk();
        $this->assertNull(CartItem::first()->source);
        $this->add($u, $p, 'facebook')->assertStatus(422)->assertJsonValidationErrors('source');
    }

    public function test_the_server_still_decides_whether_something_can_be_bought(): void
    {
        $u = User::factory()->create();
        $sold = $this->stockedProduct(); $sold->variants()->update(['stock' => 0]);
        $this->add($u, $sold)->assertStatus(422)->assertJsonPath('ok', false);
        $hidden = $this->stockedProduct(); $hidden->update(['status' => 'draft']);
        $this->add($u, $hidden)->assertStatus(422);
        $few = $this->stockedProduct();                                                              // 2 in stock
        $this->add($u, $few, 'showroom', 3)->assertStatus(422);
        $this->assertSame(0, CartItem::count());
        $this->add($u, $few, 'showroom', 2)->assertOk();
        $this->add($u, $few)->assertStatus(422);                                                     // would exceed the stock
        $this->assertSame(2, CartItem::first()->quantity);
    }

    public function test_a_guest_can_shop_from_the_showroom_without_an_account(): void
    {
        $p = $this->stockedProduct();
        $this->postJson('/cart/add', ['variant_id' => $p->variants()->first()->id, 'quantity' => 1, 'source' => 'showroom'])->assertOk()->assertJsonPath('count', 1);
        $this->get('/cart')->assertOk()->assertSee($p->name);
    }

    public function test_an_order_started_in_the_showroom_is_attributed_to_it(): void
    {
        $u = User::factory()->create(); $room = $this->stockedProduct(['name' => 'From the showroom']); $plain = $this->stockedProduct(['name' => 'From the shop']);
        $this->add($u, $room); $this->add($u, $plain, null);
        $this->actingAs($u)->post('/checkout', $this->form())->assertSessionHasNoErrors();
        $o = Order::latest('id')->firstOrFail();
        $this->assertSame('showroom', $o->source);
        $this->assertSame(['showroom', null], [$o->items()->where('product_id', $room->id)->value('source'), $o->items()->where('product_id', $plain->id)->value('source')]);
        $this->assertSame(1, $room->variants()->first()->fresh()->stock);                            // normal order processing: stock moved as always
    }

    public function test_orders_without_showroom_lines_carry_no_source(): void
    {
        $u = User::factory()->create(); $p = $this->stockedProduct();
        $this->add($u, $p, null);
        $this->actingAs($u)->post('/checkout', $this->form())->assertSessionHasNoErrors();
        $this->assertNull(Order::latest('id')->first()->source);
        $this->assertSame(0, Order::where('source', 'showroom')->count());
    }

    public function test_availability_tells_signed_in_customers_what_is_on_their_wishlist(): void
    {
        $u = User::factory()->create(); $a = $this->stockedProduct(); $b = $this->stockedProduct();
        Wishlist::create(['user_id' => $u->id, 'product_id' => $a->id]);
        $r = $this->actingAs($u)->getJson("/virtual-store/availability?ids={$a->id},{$b->id}")->assertOk();
        $this->assertSame([true, false], [$r->json('items.0.wishlisted'), $r->json('items.1.wishlisted')]);
        auth()->logout();
        $this->app['auth']->forgetGuards();
        $this->getJson("/virtual-store/availability?ids={$a->id}")->assertJsonPath('items.0.wishlisted', false);
    }

    public function test_the_wishlist_endpoint_the_showroom_uses_behaves_as_on_the_normal_site(): void
    {
        $p = $this->stockedProduct();
        $this->postJson('/wishlist/toggle', ['product_id' => $p->id])->assertStatus(401)->assertJsonPath('redirect', route('login'));          // guests are sent to sign in
        $u = User::factory()->create();
        $this->actingAs($u)->postJson('/wishlist/toggle', ['product_id' => $p->id])->assertOk()->assertJsonPath('active', true);
        $this->actingAs($u)->postJson('/wishlist/toggle', ['product_id' => $p->id])->assertOk()->assertJsonPath('active', false);
    }

    public function test_the_panel_offers_bag_wishlist_and_checkout_links(): void
    {
        $this->stockedProduct();
        $r = $this->get('/virtual-store')->assertOk();
        foreach (['id="sr-p-add"', 'id="sr-p-wish"', 'Save to wishlist', 'id="sr-p-after"', 'View bag', 'Checkout', 'id="sr-bag"', 'Shopping bag', 'Wishlist', 'Sign in'] as $s) $r->assertSee($s, false);
        $r->assertSee(route('cart.index'), false)->assertSee(route('checkout'), false)->assertSee('data-cart-add-url="'.route('cart.add').'"', false)->assertSee('data-wishlist-url="'.route('wishlist.toggle').'"', false);
    }

    // ---------------- anonymous analytics ----------------

    protected function events(array $o = [])
    {
        return $this->postJson('/virtual-store/events', array_merge(['visit' => 'a1b2c3d4-e5f6-7890', 'tier' => 'balanced', 'device' => 'mobile', 'events' => [['e' => 'view'], ['e' => 'enter'], ['e' => 'section', 'section' => 'nike'], ['e' => 'select', 'product' => 5, 'section' => 'nike'], ['e' => 'add_to_cart', 'product' => 5]]], $o));
    }

    public function test_events_are_stored_without_anything_personal(): void
    {
        $this->events()->assertOk();
        $this->assertSame(5, ShowroomEvent::count());
        $e = ShowroomEvent::where('event', 'add_to_cart')->first();
        $this->assertSame(['a1b2c3d4-e5f6-7890', 5, 'balanced', 'mobile'], [$e->visit, $e->product_id, $e->tier, $e->device]);
        $columns = \Illuminate\Support\Facades\Schema::getColumnListing('showroom_events');
        foreach (['ip', 'ip_address', 'email', 'phone', 'user_id', 'name', 'user_agent'] as $c) $this->assertNotContains($c, $columns);
        $this->events(['events' => [['e' => 'view', 'email' => 'x@y.z', 'name' => 'Ali', 'phone' => '0300']]])->assertOk();             // unknown fields are ignored, never stored
        $this->assertSame(6, ShowroomEvent::count());
    }

    public function test_events_are_validated_and_limited(): void
    {
        $this->events(['events' => [['e' => 'steal_cookies']]])->assertStatus(422);
        $this->events(['visit' => 'bad visit!'])->assertStatus(422);
        $this->events(['visit' => 'x'])->assertStatus(422);
        $this->events(['tier' => 'ultra'])->assertStatus(422);
        $this->events(['events' => []])->assertStatus(422);
        $this->events(['events' => array_fill(0, 21, ['e' => 'view'])])->assertStatus(422);
        $this->events(['events' => [['e' => 'select', 'section' => 'Bad Section!']]])->assertStatus(422);
        $this->assertSame(0, ShowroomEvent::count());
        config(['showroom.enabled' => false]);
        $this->events()->assertNotFound();
    }
}
