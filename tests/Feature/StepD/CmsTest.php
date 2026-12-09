<?php

namespace Tests\Feature\StepD;

use App\Models\Banner;
use App\Models\HomepageSection;
use App\Models\Page;
use App\Models\Post;
use App\Models\ShowroomSection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CmsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $u = User::factory()->create();
        $u->forceFill(['role' => $role, 'is_active' => true])->save();

        return $u;
    }

    private function mkPage(array $o = []): Page
    {
        static $n = 0; $n++;

        return Page::create(array_merge(['title' => "Page $n", 'slug' => "page-$n", 'content' => '<p>Hello</p>'], $o));
    }

    private function mkPost(array $o = []): Post
    {
        static $n = 0; $n++;

        return Post::create(array_merge(['title' => "Post $n", 'slug' => "post-$n", 'content' => 'Body', 'status' => 'published', 'published_at' => now()->subDay()], $o));
    }

    public function test_page_is_public_only_when_published_and_due(): void
    {
        $live = $this->mkPage(['slug' => 'live']);
        $draft = $this->mkPage(['slug' => 'draft', 'status' => 'draft']);
        $arch = $this->mkPage(['slug' => 'arch', 'status' => 'archived']);
        $soon = $this->mkPage(['slug' => 'soon', 'publish_at' => now()->addDay()]);
        $past = $this->mkPage(['slug' => 'past', 'publish_at' => now()->subHour()]);

        $this->get('/page/live')->assertOk();
        $this->get('/page/past')->assertOk();
        foreach (['draft', 'arch', 'soon'] as $s) $this->get("/page/$s")->assertNotFound();
        $this->assertSame(['Published', 'Draft', 'Archived', 'Scheduled', 'Published'], [$live->state, $draft->state, $arch->state, $soon->state, $past->state]);

        $xml = $this->get('/sitemap.xml')->getContent();
        $this->assertStringContainsString('/page/live', $xml);
        foreach (['draft', 'arch', 'soon'] as $s) $this->assertStringNotContainsString("/page/$s", $xml);
    }

    public function test_the_old_published_flag_still_works_and_stays_in_step(): void
    {
        $off = $this->mkPage(['slug' => 'off', 'is_published' => false]);
        $this->assertSame('draft', $off->fresh()->status);
        $this->get('/page/off')->assertNotFound();

        $off->update(['is_published' => true]);
        $this->assertSame('published', $off->fresh()->status);
        $off->update(['status' => 'archived']);
        $this->assertFalse((bool) $off->fresh()->is_published);
    }

    public function test_post_states_control_the_journal_and_the_sitemap(): void
    {
        $this->mkPost(['slug' => 'live-post']);
        $this->mkPost(['slug' => 'draft-post', 'status' => 'draft']);
        $this->mkPost(['slug' => 'arch-post', 'status' => 'archived']);
        $this->mkPost(['slug' => 'future-post', 'published_at' => now()->addDays(2)]);

        $html = $this->get('/journal')->assertOk()->getContent();
        $this->assertStringContainsString('live-post', $html);
        foreach (['draft-post', 'arch-post', 'future-post'] as $s) {
            $this->assertStringNotContainsString($s, $html);
            $this->get("/journal/$s")->assertNotFound();
        }
        $this->get('/journal/live-post')->assertOk();
        $this->assertStringNotContainsString('draft-post', $this->get('/sitemap.xml')->getContent());
    }

    public function test_publishing_a_post_without_a_date_means_now(): void
    {
        $p = $this->mkPost(['slug' => 'x', 'status' => 'draft', 'published_at' => null]);
        $this->assertSame('Draft', $p->state);
        $p->update(['status' => 'published']);
        $this->assertNotNull($p->fresh()->published_at);
        $this->get('/journal/x')->assertOk();
    }

    public function test_admin_can_schedule_a_page_from_the_form(): void
    {
        $this->actingAs($this->user('manager'))->post(route('admin.resource.store', 'pages'), ['title' => 'Care guide', 'content' => '<p>x</p>', 'status' => 'published', 'publish_at' => now()->addDays(3)->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $page = Page::where('title', 'Care guide')->firstOrFail();
        $this->assertSame('Scheduled', $page->state);
        $this->get('/page/'.$page->slug)->assertNotFound();
        $this->put(route('admin.resource.update', ['pages', $page->id]), ['title' => 'Care guide', 'status' => 'bogus'])->assertSessionHasErrors('status');
    }

    public function test_staff_can_preview_any_state_but_visitors_and_other_roles_cannot(): void
    {
        $draft = $this->mkPage(['slug' => 'secret', 'status' => 'draft']);
        $post = $this->mkPost(['slug' => 'secret-post', 'status' => 'draft', 'published_at' => null]);

        $this->get(route('admin.preview', ['page', $draft->id]))->assertRedirect();   // not logged in
        $this->actingAs($this->user('staff'))->get(route('admin.preview', ['page', $draft->id]))->assertForbidden();

        $r = $this->actingAs($this->user('manager'))->get(route('admin.preview', ['page', $draft->id]))->assertOk()->assertSee('Staff preview', false);
        $this->assertSame('noindex, nofollow', $r->headers->get('X-Robots-Tag'));
        $this->assertStringContainsString('content="noindex, nofollow"', $r->getContent());
        $this->get(route('admin.preview', ['post', $post->id]))->assertOk()->assertSee('Staff preview', false);
        $this->get(route('admin.preview', ['product', 1]))->assertNotFound();
        $this->get('/page/secret')->assertNotFound();
    }

    public function test_duplicate_makes_a_hidden_draft_with_its_own_slug(): void
    {
        $orig = $this->mkPage(['slug' => 'about', 'title' => 'About']);
        $this->actingAs($this->user('manager'))->post(route('admin.resource.duplicate', ['pages', $orig->id]))->assertRedirect();
        $this->post(route('admin.resource.duplicate', ['pages', $orig->id]));

        $copies = Page::where('slug', 'like', 'about-copy%')->orderBy('id')->get();
        $this->assertSame(['about-copy', 'about-copy-2'], $copies->pluck('slug')->all());
        $this->assertSame('About (copy)', $copies[0]->title);
        $this->assertSame('draft', $copies[0]->status);
        $this->get('/page/about-copy')->assertNotFound();
        $this->get('/page/about')->assertOk();
    }

    public function test_duplicating_a_banner_copies_the_image_and_switches_it_off(): void
    {
        Storage::fake('public');
        $path = UploadedFile::fake()->image('b.jpg', 300, 200)->store('banners', 'public');
        $b = Banner::create(['placement' => 'promo', 'title' => 'Sale', 'image' => $path, 'position' => 1, 'is_active' => true]);

        $this->actingAs($this->user('manager'))->post(route('admin.resource.duplicate', ['banners', $b->id]))->assertRedirect();
        $copy = Banner::where('id', '!=', $b->id)->firstOrFail();
        $this->assertFalse((bool) $copy->is_active);
        $this->assertNotSame($path, $copy->image);
        Storage::disk('public')->assertExists($copy->image);
        Storage::disk('public')->assertExists($path);
    }

    public function test_only_duplicable_resources_can_be_duplicated(): void
    {
        $c = \App\Models\Category::create(['name' => 'Boots', 'slug' => 'boots', 'is_active' => true, 'position' => 1]);
        $this->actingAs($this->user('manager'))->post(route('admin.resource.duplicate', ['categories', $c->id]))->assertNotFound();
        $this->actingAs($this->user('staff'))->post(route('admin.resource.duplicate', ['pages', $this->mkPage()->id]))->assertForbidden();
    }

    public function test_drag_and_drop_order_is_saved(): void
    {
        $a = HomepageSection::create(['type' => 'products', 'title' => 'A', 'position' => 1, 'is_active' => true]);
        $b = HomepageSection::create(['type' => 'products', 'title' => 'B', 'position' => 2, 'is_active' => true]);
        $c = HomepageSection::create(['type' => 'products', 'title' => 'C', 'position' => 3, 'is_active' => true]);
        $this->actingAs($this->user('manager'));

        $this->postJson(route('admin.resource.reorder', 'homepage-sections'), ['ids' => [$c->id, $a->id, $b->id]])->assertOk();
        $this->assertSame([$c->id, $a->id, $b->id], HomepageSection::orderBy('position')->pluck('id')->all());

        $this->postJson(route('admin.resource.reorder', 'homepage-sections'), ['ids' => [$a->id, 9999]])->assertStatus(422);
        $this->postJson(route('admin.resource.reorder', 'homepage-sections'), ['ids' => [$a->id]])->assertStatus(422);
        $this->postJson(route('admin.resource.reorder', 'faqs'), ['ids' => [1, 2]])->assertNotFound();
    }

    public function test_reorder_needs_the_right_permission(): void
    {
        $a = HomepageSection::create(['type' => 'products', 'title' => 'A', 'position' => 1, 'is_active' => true]);
        $b = HomepageSection::create(['type' => 'products', 'title' => 'B', 'position' => 2, 'is_active' => true]);
        $this->actingAs($this->user('staff'))->postJson(route('admin.resource.reorder', 'homepage-sections'), ['ids' => [$b->id, $a->id]])->assertForbidden();
        $this->assertSame(1, $a->fresh()->position);
    }

    public function test_showroom_departments_reorder(): void
    {
        $mk = fn ($t, $p) => ShowroomSection::create(['key' => strtolower($t), 'title' => $t, 'accent' => '#C9A24A', 'kind' => 'rules', 'slot_limit' => 5, 'position' => $p, 'is_active' => true, 'rule' => ['type' => 'newest', 'days' => 45]]);
        [$a, $b] = [$mk('Men', 901), $mk('Women', 902)];
        $all = ShowroomSection::orderBy('position')->pluck('id')->all();   // the page always sends the whole list
        $new = array_merge([$b->id, $a->id], array_values(array_diff($all, [$a->id, $b->id])));
        $this->actingAs($this->user('manager'))->postJson(route('admin.showroom.sections.reorder'), ['ids' => $new])->assertOk();
        $this->assertSame($new, ShowroomSection::orderBy('position')->pluck('id')->all());
        $this->get(route('admin.showroom.sections'))->assertOk()->assertSee('data-sortable', false)->assertSee('Drag the');
    }

    public function test_list_screens_offer_preview_duplicate_and_handles(): void
    {
        $this->mkPage(['slug' => 'p1']);
        HomepageSection::create(['type' => 'products', 'title' => 'A', 'position' => 1, 'is_active' => true]);
        $this->actingAs($this->user('manager'));
        $this->get(route('admin.resource.index', 'pages'))->assertOk()->assertSee('Preview')->assertSee('Duplicate')->assertDontSee('data-sortable', false);
        $this->get(route('admin.resource.index', 'homepage-sections'))->assertOk()->assertSee('data-sortable', false)->assertSee('data-handle', false)->assertSee('Duplicate');
        $this->get(route('admin.resource.index', 'menu-items'))->assertOk();
        $this->get(route('admin.resource.index', 'banners'))->assertOk();
        $this->get(route('admin.resource.create', 'pages'))->assertOk()->assertSee('Go live at');
    }
}
