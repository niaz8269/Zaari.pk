<?php

namespace Tests\Feature\StepE;

use App\Mail\AbandonedCartMail;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Review;
use App\Models\ReviewReport;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\Feature\Showroom\MakesProducts;
use Tests\TestCase;

class ContentAndTrustTest extends TestCase
{
    use RefreshDatabase, MakesProducts;

    private function user(string $role = 'customer', array $o = []): User
    {
        $u = User::factory()->create($o);
        $u->forceFill(['role' => $role, 'is_active' => true])->save();

        return $u;
    }

    private function mkPost(array $o = []): Post
    {
        static $n = 0; $n++;

        return Post::create(array_merge(['title' => "Story $n", 'slug' => "story-$n", 'content' => 'Body', 'status' => 'published', 'published_at' => now()->subDay()], $o));
    }

    // ---------------- Blog ----------------
    public function test_category_page_lists_only_live_posts_of_that_category(): void
    {
        $care = PostCategory::create(['name' => 'Care guides', 'slug' => 'care', 'description' => 'How to look after leather.']);
        $style = PostCategory::create(['name' => 'Style', 'slug' => 'style']);
        $this->mkPost(['title' => 'Clean suede', 'slug' => 'clean-suede', 'post_category_id' => $care->id]);
        $this->mkPost(['title' => 'Hidden care draft', 'slug' => 'hid', 'post_category_id' => $care->id, 'status' => 'draft']);
        $this->mkPost(['title' => 'Wear white sneakers', 'slug' => 'white', 'post_category_id' => $style->id]);

        $html = $this->get('/journal/category/care')->assertOk()->assertSee('How to look after leather.')->getContent();
        $this->assertStringContainsString('Clean suede', $html);
        $this->assertStringNotContainsString('Hidden care draft', $html);
        $this->assertStringNotContainsString('Wear white sneakers', $html);
        $this->assertStringContainsString('<title>Care guides | Journal | ZAARI</title>', $html);
    }

    public function test_empty_or_inactive_categories_are_404_and_journal_shows_topic_chips(): void
    {
        PostCategory::create(['name' => 'Empty', 'slug' => 'empty']);
        PostCategory::create(['name' => 'Off', 'slug' => 'off', 'is_active' => false]);
        $c = PostCategory::create(['name' => 'Care', 'slug' => 'care']);
        $this->mkPost(['post_category_id' => $c->id]);

        $this->get('/journal/category/empty')->assertNotFound();
        $this->get('/journal/category/off')->assertNotFound();
        $this->get('/journal/category/nope')->assertNotFound();
        $this->get('/journal')->assertOk()->assertSee('/journal/category/care', false)->assertDontSee('/journal/category/empty', false);
        $this->assertStringContainsString('/journal/category/care', $this->get('/sitemap.xml')->getContent());
        $this->assertStringNotContainsString('/journal/category/empty', $this->get('/sitemap.xml')->getContent());
    }

    public function test_post_shows_author_category_and_schema_author(): void
    {
        $c = PostCategory::create(['name' => 'Care', 'slug' => 'care']);
        $this->mkPost(['slug' => 'by', 'author_name' => 'Ayesha Khan', 'post_category_id' => $c->id]);
        $this->mkPost(['slug' => 'anon']);

        $this->get('/journal/by')->assertOk()->assertSee('By Ayesha Khan')->assertSee('/journal/category/care', false)->assertSee('"author":{"@type":"Person","name":"Ayesha Khan"}', false);
        $this->get('/journal/anon')->assertOk()->assertSee('By ZAARI')->assertSee('"author":{"@type":"Organization","name":"ZAARI"}', false);
    }

    public function test_shop_the_story_shows_only_real_in_stock_products(): void
    {
        $in = $this->stockedProduct(['sku' => 'SKU-IN', 'name' => 'Story Loafer']);
        $out = $this->stockedProduct(['sku' => 'SKU-OUT', 'name' => 'Sold Loafer']);
        $out->variants()->update(['stock' => 0]);
        $this->mkPost(['slug' => 'with', 'related_skus' => ['SKU-IN', 'SKU-OUT', 'SKU-GHOST']]);
        $this->mkPost(['slug' => 'without']);

        $html = $this->get('/journal/with')->assertOk()->getContent();
        $this->assertStringContainsString('Shop the story', $html);
        $this->assertStringContainsString('Story Loafer', $html);
        $this->assertStringNotContainsString('Sold Loafer', $html);
        $this->get('/journal/without')->assertOk()->assertDontSee('Shop the story');
    }

    public function test_admin_manages_categories_and_posts_with_the_new_fields(): void
    {
        $this->actingAs($this->user('manager'));
        $this->post(route('admin.resource.store', 'post-categories'), ['name' => 'Care guides'])->assertSessionHasNoErrors();
        $cat = PostCategory::firstOrFail();
        $this->assertSame('care-guides', $cat->slug);

        $this->post(route('admin.resource.store', 'posts'), ['title' => 'Suede 101', 'status' => 'published', 'post_category_id' => $cat->id, 'author_name' => 'Sara', 'related_skus' => 'A-1, B-2', 'content' => '<p>x</p>'])->assertSessionHasNoErrors();
        $p = Post::where('title', 'Suede 101')->firstOrFail();
        $this->assertSame($cat->id, $p->post_category_id);
        $this->assertSame(['A-1', 'B-2'], $p->related_skus);
        $this->assertNotNull($p->published_at);
        $this->get(route('admin.resource.edit', ['posts', $p->id]))->assertOk()->assertSee('Shop the story')->assertSee('Care guides');
        $this->post(route('admin.resource.store', 'posts'), ['title' => 'Bad', 'post_category_id' => 9999])->assertSessionHasErrors('post_category_id');
    }

    // ---------------- Reviews ----------------
    private function review(array $o = []): Review
    {
        $p = $o['product'] ?? $this->stockedProduct();
        unset($o['product']);

        return Review::create(array_merge(['product_id' => $p->id, 'author_name' => 'Hina', 'rating' => 5, 'title' => 'Lovely', 'body' => 'Great pair', 'status' => 'approved'], $o));
    }

    public function test_store_reply_shows_under_an_approved_review_only(): void
    {
        $r = $this->review();
        $slug = $r->product->slug;
        $this->actingAs($this->user('manager'))->put(route('admin.reviews.reply', $r), ['reply' => 'Thank you Hina!'])->assertSessionHasNoErrors();
        $this->assertNotNull($r->fresh()->replied_at);
        $this->get('/product/'.$slug)->assertSee('Reply from ZAARI')->assertSee('Thank you Hina!');

        $r->update(['status' => 'rejected']);
        $this->get('/product/'.$slug)->assertDontSee('Thank you Hina!');

        $r->update(['status' => 'approved']);
        $this->put(route('admin.reviews.reply', $r), ['reply' => ''])->assertSessionHasNoErrors();
        $this->assertNull($r->fresh()->reply);
        $this->put(route('admin.reviews.reply', $r), ['reply' => str_repeat('x', 601)])->assertSessionHasErrors('reply');
    }

    public function test_replies_are_plain_text_and_staff_without_the_permission_are_refused(): void
    {
        $r = $this->review();
        $this->actingAs($this->user('manager'))->put(route('admin.reviews.reply', $r), ['reply' => '<script>alert(1)</script>Thanks']);
        $this->get('/product/'.$r->product->slug)->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
        $this->actingAs($this->user('staff'))->put(route('admin.reviews.reply', $r), ['reply' => 'nope'])->assertForbidden();
    }

    public function test_customers_can_report_a_review_once_and_staff_see_it(): void
    {
        $r = $this->review();
        $this->post(route('reviews.report', $r), ['reason' => 'fake', 'note' => 'Looks paid'])->assertSessionHasNoErrors();
        $this->post(route('reviews.report', $r), ['reason' => 'other'])->assertSessionHasNoErrors();
        $this->assertSame(1, ReviewReport::count(), 'the same person cannot pile on');
        $this->assertSame('fake', ReviewReport::first()->reason);
        $this->assertStringNotContainsString('127.0.0.1', json_encode(ReviewReport::first()->toArray()), 'no raw IP is stored');

        $this->post(route('reviews.report', $r), ['reason' => 'bogus'])->assertSessionHasErrors('reason');
        $pending = $this->review(['status' => 'pending']);
        $this->post(route('reviews.report', $pending), ['reason' => 'fake'])->assertNotFound();

        $admin = $this->actingAs($this->user('manager'));
        $this->get(route('admin.reviews', ['status' => 'reported']))->assertOk()->assertSee('1 open report')->assertSee('Looks paid');
        $this->post(route('admin.reviews.reports-handled', $r))->assertSessionHasNoErrors();
        $this->get(route('admin.reviews', ['status' => 'reported']))->assertOk()->assertDontSee('1 open report');
        $this->assertNotNull(ReviewReport::first()->handled_at);
    }

    public function test_product_page_offers_the_report_form_for_published_reviews(): void
    {
        $r = $this->review();
        $this->get('/product/'.$r->product->slug)->assertOk()->assertSee('Report this review')->assertSee(route('reviews.report', $r), false);
    }

    // ---------------- Abandoned-cart email ----------------
    private function abandoned(array $user = [], int $idleHours = 7, bool $stock = true): Cart
    {
        $u = $this->user('customer', array_merge(['marketing_consent' => true], $user));
        $p = $this->stockedProduct();
        if (! $stock) $p->variants()->update(['stock' => 0]);
        $cart = Cart::create(['token' => bin2hex(random_bytes(16)), 'user_id' => $u->id, 'last_activity_at' => now()->subHours($idleHours)]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $p->variants()->first()->id, 'quantity' => 1]);

        return $cart;
    }

    public function test_reminder_is_sent_once_to_an_opted_in_customer(): void
    {
        Mail::fake();
        Setting::put('abandoned_cart_email', 1);
        $cart = $this->abandoned();

        $this->artisan('zaari:abandoned-carts')->assertSuccessful();
        Mail::assertQueued(AbandonedCartMail::class, 1);
        $this->assertNotNull($cart->fresh()->recovery_sent_at);

        $this->artisan('zaari:abandoned-carts');
        Mail::assertQueued(AbandonedCartMail::class, 1);
    }

    public function test_nothing_is_sent_when_switched_off_or_without_consent_or_outside_the_window(): void
    {
        Mail::fake();
        $this->abandoned();                                                    // setting off
        $this->artisan('zaari:abandoned-carts');
        Mail::assertNothingOutgoing();

        Setting::put('abandoned_cart_email', 1);
        Cart::query()->delete();
        $this->abandoned(['marketing_consent' => false]);                      // no consent
        $this->abandoned([], 2);                                                // too recent
        $this->abandoned([], 24 * 4);                                           // too old
        $this->abandoned([], 7, false);                                         // nothing left in stock
        $this->artisan('zaari:abandoned-carts');
        Mail::assertNothingOutgoing();
    }

    public function test_no_reminder_after_the_customer_bought_or_for_inactive_accounts(): void
    {
        Mail::fake();
        Setting::put('abandoned_cart_email', 1);
        $bought = $this->abandoned();
        Order::create(['number' => 'ZA-E1', 'user_id' => $bought->user_id, 'phone' => '03001234567', 'email' => 'a@b.test', 'customer_name' => 'A', 'ship_name' => 'A', 'ship_phone' => '03001234567', 'ship_province' => 'Punjab', 'ship_city' => 'Lahore', 'ship_address' => 'x', 'subtotal' => 100, 'shipping' => 0, 'total' => 100, 'payment_method' => 'cod', 'status' => 'pending', 'tracking_token' => str_repeat('a', 32)]);
        $off = $this->abandoned();
        $off->user->forceFill(['is_active' => false])->save();

        $this->artisan('zaari:abandoned-carts');
        Mail::assertNothingOutgoing();
    }

    public function test_dry_run_lists_without_sending_or_marking(): void
    {
        Mail::fake();
        $cart = $this->abandoned();
        $this->artisan('zaari:abandoned-carts --dry')->expectsOutputToContain('Would email')->assertSuccessful();
        Mail::assertNothingOutgoing();
        $this->assertNull($cart->fresh()->recovery_sent_at);
    }

    public function test_email_has_no_invented_offers_and_a_working_unsubscribe(): void
    {
        $cart = $this->abandoned();
        $mail = new AbandonedCartMail($cart->load('user'), $cart->items->load('variant.product'));
        $html = $mail->render();
        $this->assertStringContainsString('Return to your bag', $html);
        $this->assertStringContainsString('Unsubscribe', $html);
        foreach (['discount', '% off', 'coupon', 'hurry'] as $bad) $this->assertStringNotContainsStringIgnoringCase($bad, $html);

        $url = URL::signedRoute('marketing.unsubscribe', ['user' => $cart->user_id]);
        $this->get($url)->assertOk()->assertSee('You are unsubscribed');
        $this->assertFalse((bool) $cart->user->fresh()->marketing_consent);
        $this->get(route('marketing.unsubscribe', ['user' => $cart->user_id]))->assertForbidden();   // an unsigned link does nothing
    }

    public function test_it_is_scheduled_and_the_toggle_is_in_settings_defaulting_to_off(): void
    {
        $this->assertFalse((bool) setting('abandoned_cart_email'));
        $this->actingAs($this->user('admin'))->get(route('admin.settings'))->assertOk()->assertSee('you left something in your bag');
        $this->assertStringContainsString("zaari:abandoned-carts", file_get_contents(base_path('routes/console.php')));
    }
}
