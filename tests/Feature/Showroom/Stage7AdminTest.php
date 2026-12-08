<?php

namespace Tests\Feature\Showroom;

use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\ShowroomEvent;
use App\Models\ShowroomModel;
use App\Models\ShowroomSection;
use App\Models\User;
use App\Services\ShowroomService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class Stage7AdminTest extends TestCase
{
    use RefreshDatabase, MakesProducts, BuildsGlb;

    protected function user(string $role = 'manager'): User
    {
        $u = User::factory()->create(); $u->forceFill(['role' => $role, 'is_active' => true])->save();

        return $u;
    }

    protected function names(string $key): array
    {
        $d = collect(app(ShowroomService::class)->payload()['departments'])->firstWhere('key', $key);

        return $d ? collect($d['products'])->pluck('name')->all() : [];
    }

    protected function upload(Product $p, string $bytes, string $name = 'shoe.glb')
    {
        return $this->actingAs($this->user())->post('/admin/showroom/models', ['product_id' => $p->id, 'model' => UploadedFile::fake()->createWithContent($name, $bytes)]);
    }

    protected function setUp(): void { parent::setUp(); Storage::fake('public'); }

    // ---------------- access ----------------

    public function test_only_admin_and_manager_can_use_the_showroom_admin(): void
    {
        $urls = ['/admin/showroom', '/admin/showroom/sections', '/admin/showroom/sections/create', '/admin/showroom/models', '/admin/showroom/report'];
        foreach ($urls as $u) $this->get($u)->assertRedirect();
        foreach ($urls as $u) {
            $this->actingAs(User::factory()->create())->get($u)->assertForbidden();
            $this->actingAs($this->user('staff'))->get($u)->assertForbidden();
            foreach (['manager', 'admin'] as $r) $this->actingAs($this->user($r))->get($u)->assertOk();
        }
        $this->actingAs($this->user('staff'))->put('/admin/showroom', [])->assertForbidden();
        $this->actingAs($this->user('staff'))->post('/admin/showroom/models', [])->assertForbidden();
        $this->actingAs($this->user('manager'))->get('/admin')->assertSee('Virtual store');
    }

    // ---------------- settings ----------------

    protected function save(array $o = [])
    {
        return $this->actingAs($this->user())->put('/admin/showroom', array_merge(['enabled' => 1, 'audio' => 1, 'title' => 'Welcome to ZAARI', 'subtitle' => 'See our new pairs.', 'screen_text' => 'NEW EVERY FRIDAY', 'quality' => 'auto'], $o));
    }

    public function test_settings_control_the_page_the_homepage_and_the_scene(): void
    {
        $this->stockedProduct();
        $this->save(['quality' => 'balanced'])->assertSessionHasNoErrors();
        $r = $this->get('/virtual-store')->assertOk()->assertSee('Welcome to ZAARI')->assertSee('See our new pairs.')->assertSee('data-screen-text="NEW EVERY FRIDAY"', false)->assertSee('data-quality="balanced"', false)->assertSee('id="sr-audio"', false);
        $this->save(['audio' => 0])->assertSessionHasNoErrors();
        $this->get('/virtual-store')->assertDontSee('id="sr-audio"', false)->assertSee('data-audio="0"', false);
        $this->save(['enabled' => 0, 'audio' => 0]);
        $this->get('/virtual-store')->assertNotFound();
        $this->getJson('/virtual-store/data')->assertNotFound();
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'showroom_settings']);
    }

    public function test_settings_are_validated_and_the_banner_is_checked(): void
    {
        $this->save(['quality' => 'ultra'])->assertSessionHasErrors('quality');
        $this->save(['title' => ''])->assertSessionHasErrors('title');
        $this->save(['screen_text' => str_repeat('x', 41)])->assertSessionHasErrors('screen_text');
        $this->save(['banner' => UploadedFile::fake()->createWithContent('evil.php', '<?php echo 1;')])->assertSessionHasErrors('banner');
        $this->save(['banner' => UploadedFile::fake()->createWithContent('banner.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='))])->assertSessionHasNoErrors();
        $this->assertNotEmpty(Setting::get('showroom_banner'));
        $this->stockedProduct();
        $this->get('/virtual-store')->assertSee('opacity-35', false);
        $this->save(['remove_banner' => 1]);
        $this->assertEmpty(Setting::get('showroom_banner'));
    }

    public function test_text_is_escaped_on_the_public_page(): void
    {
        $this->stockedProduct();
        $this->save(['title' => '<script>alert(1)</script>Hi', 'subtitle' => '<img src=x onerror=alert(1)>']);
        $html = $this->get('/virtual-store')->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x onerror', $html);
    }

    // ---------------- departments ----------------

    public function test_the_ten_default_departments_are_there_from_the_start(): void
    {
        $this->assertSame(10, ShowroomSection::count());
        $this->assertSame(['new-arrivals', 'premium-finds', 'nike'], ShowroomSection::orderBy('position')->limit(3)->pluck('key')->all());
        $this->actingAs($this->user())->get('/admin/showroom/sections')->assertOk()->assertSee('New Arrivals')->assertSee('Best Deals')->assertSee('Hidden: nothing in stock');
    }

    public function test_an_administrator_can_add_a_department_without_a_developer(): void
    {
        $this->stockedProduct(['name' => 'Bata Formal', 'brand' => 'Bata', 'is_featured' => false, 'published_at' => now()->subDays(200)]);
        $this->assertSame([], $this->names('bata'));
        $m = $this->user();
        $this->actingAs($m)->post('/admin/showroom/sections', ['title' => 'Bata Corner', 'tagline' => 'Local classics', 'accent' => '#b5543c', 'link' => '/shop?q=bata', 'kind' => 'rules', 'rule_type' => 'brand', 'rule_brand' => 'Bata', 'slot_limit' => 6, 'position' => 11, 'is_active' => 1])->assertSessionHasNoErrors();
        $s = ShowroomSection::where('title', 'Bata Corner')->firstOrFail();
        $this->assertSame(['bata-corner', '#B5543C', ['type' => 'brand', 'brand' => 'Bata']], [$s->key, $s->accent, $s->rule]);
        $this->assertSame(['Bata Formal'], $this->names('bata-corner'));                                    // visible straight away: the admin save clears the cache
        $this->actingAs($m)->put("/admin/showroom/sections/{$s->id}", ['title' => 'Bata Classics', 'accent' => '#b5543c', 'kind' => 'rules', 'rule_type' => 'brand', 'rule_brand' => 'Bata', 'slot_limit' => 6, 'position' => 11, 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertSame([], $this->names('bata-corner'));                                                   // switched off
        $this->actingAs($m)->delete("/admin/showroom/sections/{$s->id}")->assertRedirect();
        $this->assertNull(ShowroomSection::find($s->id));
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'showroom_section']);
    }

    public function test_department_input_is_validated(): void
    {
        $post = fn (array $o) => $this->actingAs($this->user())->post('/admin/showroom/sections', array_merge(['title' => 'X Dept', 'accent' => '#112233', 'kind' => 'rules', 'rule_type' => 'newest', 'rule_days' => 30, 'slot_limit' => 5, 'position' => 1, 'is_active' => 1], $o));
        $count = ShowroomSection::count();
        foreach ([['link' => 'javascript:alert(1)'], ['link' => 'http://evil.example/x'], ['link' => '//evil.example'], ['link' => '/a b'], ['accent' => 'red'], ['accent' => '#12345'], ['slot_limit' => 0], ['slot_limit' => 14], ['kind' => 'weird'], ['rule_type' => 'sql'], ['title' => ''],
            ['rule_type' => 'brand', 'rule_brand' => ''], ['rule_type' => 'keywords', 'rule_words' => ' , '], ['rule_days' => 400]] as $bad) $post($bad)->assertSessionHasErrors();
        $this->assertSame($count, ShowroomSection::count());
        $post(['link' => '/shop?q=nike', 'title' => 'Ok Dept'])->assertSessionHasNoErrors();
        $post(['title' => 'Ok Dept'])->assertSessionHasNoErrors();
        $this->assertSame(['ok-dept', 'ok-dept-2'], ShowroomSection::where('title', 'Ok Dept')->orderBy('id')->pluck('key')->all());       // keys stay unique
    }

    public function test_pinned_products_come_first_in_their_chosen_order_and_unavailable_ones_are_skipped(): void
    {
        $a = $this->stockedProduct(['name' => 'Alpha', 'is_featured' => false, 'published_at' => now()->subDays(300), 'brand' => 'Zed']);
        $b = $this->stockedProduct(['name' => 'Bravo', 'is_featured' => false, 'published_at' => now()->subDays(300), 'brand' => 'Zed']);
        $c = $this->stockedProduct(['name' => 'Charlie', 'is_featured' => false, 'published_at' => now()->subDays(300), 'brand' => 'Zed']);
        $other = $this->stockedProduct(['name' => 'Nike Rule', 'brand' => 'Nike', 'is_featured' => false, 'published_at' => now()->subDays(300)]);
        $s = ShowroomSection::where('key', 'nike')->firstOrFail();
        $m = $this->user();
        foreach ([[$c, 1], [$a, 2], [$b, 3]] as [$p, $pos]) $this->actingAs($m)->post("/admin/showroom/sections/{$s->id}/products", ['product_id' => $p->id, 'position' => $pos])->assertSessionHasNoErrors();
        $this->actingAs($m)->post("/admin/showroom/sections/{$s->id}/products", ['product_id' => $c->id, 'position' => 1]);                           // pinning twice does not duplicate
        $this->assertSame(3, $s->products()->count());

        $s->update(['kind' => 'manual']);
        $this->assertSame(['Charlie', 'Alpha', 'Bravo'], $this->names('nike'));                                                                        // only the picks, in order; the Nike rule is ignored
        $s->update(['kind' => 'mixed']); ShowroomService::forget();
        $this->assertSame(['Charlie', 'Alpha', 'Bravo', 'Nike Rule'], $this->names('nike'));                                                           // picks first, then the rule fills in
        $a->variants()->update(['stock' => 0]); $b->update(['status' => 'draft']); ShowroomService::forget();
        $this->assertSame(['Charlie', 'Nike Rule'], $this->names('nike'));                                                                             // sold out or hidden picks are skipped
        $this->actingAs($m)->put("/admin/showroom/sections/{$s->id}", ['title' => 'Nike', 'accent' => '#C9A24A', 'kind' => 'mixed', 'rule_type' => 'brand', 'rule_brand' => 'Nike', 'slot_limit' => 1, 'position' => 3, 'is_active' => 1, 'pins' => [$c->id => 5]])->assertSessionHasNoErrors();
        $this->assertSame(['Charlie'], $this->names('nike'));                                                                                          // the display-place limit applies
        $this->assertSame(5, $s->products()->where('products.id', $c->id)->first()->pivot->position);
        $this->actingAs($m)->delete("/admin/showroom/sections/{$s->id}/products/{$c->id}")->assertSessionHasNoErrors();
        $this->assertSame(['Nike Rule'], $this->names('nike'));
        $this->actingAs($m)->post("/admin/showroom/sections/{$s->id}/products", ['product_id' => 99999])->assertSessionHasErrors('product_id');
    }

    // ---------------- 3D models ----------------

    public function test_a_valid_glb_is_checked_stored_under_a_random_name_and_offered_to_visitors(): void
    {
        $p = $this->stockedProduct(['name' => 'Modelled shoe']);
        $this->upload($p, $this->glb(), 'My Shoe (final).glb')->assertSessionHasNoErrors();
        $m = ShowroomModel::firstOrFail();
        $this->assertSame([12, true], [$m->triangles, $m->is_active]);
        $this->assertMatchesRegularExpression('#^showroom/models/[0-9a-f-]{36}\.glb$#', $m->path);
        $this->assertStringNotContainsString('Shoe', $m->path);
        Storage::disk('public')->assertExists($m->path);
        $this->assertSame(hash('sha256', $this->glb()), $m->checksum);
        $d = collect(app(ShowroomService::class)->payload()['departments'])->first()['products'][0];
        $this->assertSame($m->url, $d['model']['url']);
        $this->assertSame([], $d['model']['hotspots']);
    }

    public function test_re_uploading_replaces_the_old_file_and_deleting_removes_it(): void
    {
        $p = $this->stockedProduct();
        $this->upload($p, $this->glb())->assertSessionHasNoErrors();
        $first = ShowroomModel::firstOrFail()->path;
        $this->upload($p, $this->glb(['meshes' => [['primitives' => [['attributes' => ['POSITION' => 0]]]]]]))->assertSessionHasNoErrors();   // no indices: 8 vertices = 2 triangles
        $this->assertSame(1, ShowroomModel::count());
        $m = ShowroomModel::first();
        $this->assertNotSame($first, $m->path);
        Storage::disk('public')->assertMissing($first);
        $this->assertSame(2, $m->triangles);
        $this->actingAs($this->user())->delete("/admin/showroom/models/{$m->id}")->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($m->path);
        $this->assertSame(0, ShowroomModel::count());
    }

    public function test_unsafe_or_invalid_models_are_refused_and_nothing_is_stored(): void
    {
        $p = $this->stockedProduct();
        $cases = [
            'wrong extension' => [$this->glb(), 'shoe.gltf'], 'php disguised' => ['<?php system($_GET["c"]);', 'shoe.glb'], 'png disguised' => [base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='), 'shoe.glb'],
            'empty' => ['', 'shoe.glb'], 'truncated' => [substr($this->glb(), 0, 80), 'shoe.glb'], 'length mismatch' => [$this->glb([], 99999), 'shoe.glb'],
            'external file' => [$this->glb(['buffers' => [['byteLength' => 168, 'uri' => 'http://evil.example/x.bin']]]), 'shoe.glb'],
            'external image' => [$this->glb(['images' => [['uri' => 'texture.png']]]), 'shoe.glb'],
            'draco' => [$this->glb(['extensionsRequired' => ['KHR_draco_mesh_compression']]), 'shoe.glb'],
            'old version' => [$this->glb(['asset' => ['version' => '1.0']]), 'shoe.glb'],
            'no geometry' => [$this->glb(['meshes' => []]), 'shoe.glb'],
            'too many textures' => [$this->glb(['images' => array_fill(0, 13, ['bufferView' => 0, 'mimeType' => 'image/png'])]), 'shoe.glb'],
            'bad json' => [substr($this->glb(), 0, 20).'{{{{{{{{{{{{{{{{{{{{{{{{{{{{', 'shoe.glb'],
        ];
        foreach ($cases as $label => [$bytes, $name]) {
            $this->upload($p, $bytes, $name)->assertSessionHasErrors('model');
        }
        $this->assertSame(0, ShowroomModel::count());
        $this->assertSame([], Storage::disk('public')->allFiles('showroom/models'));
        config(['showroom.model_max_triangles' => 5]);
        $this->upload($p, $this->glb())->assertSessionHasErrors('model');                                  // 12 triangles over a limit of 5
        config(['showroom.model_max_triangles' => 150000, 'showroom.model_max_mb' => 0]);
        $this->upload($p, $this->glb())->assertSessionHasErrors('model');                                  // over the size limit
        $this->assertSame(0, ShowroomModel::count());
    }

    public function test_hotspots_are_cleaned_and_hidden_models_are_not_offered(): void
    {
        $p = $this->stockedProduct(); $m = $this->user();
        $this->upload($p, $this->glb())->assertSessionHasNoErrors();
        $model = ShowroomModel::first();
        $this->actingAs($m)->put("/admin/showroom/models/{$model->id}", ['is_active' => 1, 'hotspots' => [['label' => '<b>Sole</b>', 'x' => 0.1, 'y' => -0.9, 'z' => 0.2], ['label' => '', 'x' => 1, 'y' => 1, 'z' => 1], ['label' => 'Laces', 'x' => '0.3', 'y' => '0.5', 'z' => '0']]])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta([['label' => 'Sole', 'x' => 0.1, 'y' => -0.9, 'z' => 0.2], ['label' => 'Laces', 'x' => 0.3, 'y' => 0.5, 'z' => 0.0]], $model->fresh()->hotspots, 0.0);
        $d = collect(app(ShowroomService::class)->payload()['departments'])->first()['products'][0];
        $this->assertCount(2, $d['model']['hotspots']);
        $this->actingAs($m)->put("/admin/showroom/models/{$model->id}", ['hotspots' => [['label' => 'Far', 'x' => 500, 'y' => 0, 'z' => 0]]])->assertSessionHasErrors('hotspots.0.x');
        $this->actingAs($m)->put("/admin/showroom/models/{$model->id}", ['hotspots' => array_fill(0, 9, ['label' => 'a', 'x' => 0, 'y' => 0, 'z' => 0])])->assertSessionHasErrors('hotspots');
        $this->actingAs($m)->put("/admin/showroom/models/{$model->id}", ['hotspots' => []]);                                                           // is_active unticked: hidden
        $d = collect(app(ShowroomService::class)->payload()['departments'])->first()['products'][0];
        $this->assertNull($d['model']);
    }

    // ---------------- report ----------------

    public function test_the_report_shows_the_funnel_and_orders_that_began_in_the_showroom(): void
    {
        $p = $this->stockedProduct(['name' => 'Popular shoe']);
        $ev = fn (string $visit, string $e, array $x = []) => ShowroomEvent::create(array_merge(['visit' => $visit, 'event' => $e, 'device' => 'mobile', 'tier' => 'balanced', 'created_at' => now()], $x));
        foreach (['v1', 'v2', 'v3', 'v4'] as $v) $ev($v, 'view');
        foreach (['v1', 'v2'] as $v) $ev($v, 'enter');
        $ev('v1', 'enter');                                                                                  // the same visit entering twice counts once
        $ev('v1', 'section', ['section' => 'nike']); $ev('v2', 'section', ['section' => 'nike']); $ev('v1', 'select', ['product_id' => $p->id]); $ev('v1', 'add_to_cart', ['product_id' => $p->id]); $ev('v1', 'checkout_click');
        $ev('old', 'view', ['created_at' => now()->subDays(90)]);                                          // outside the default 30 days
        $make = fn (string $status, ?string $source, int $total) => Order::create(['number' => 'ZA-'.Str::random(8), 'phone' => '03001234567', 'customer_name' => 'A', 'ship_name' => 'A', 'ship_phone' => '03001234567', 'ship_province' => 'Punjab', 'ship_city' => 'Lahore', 'ship_address' => 'House 1, St 2', 'subtotal' => $total, 'total' => $total, 'payment_method' => 'cod', 'status' => $status, 'tracking_token' => Str::random(30), 'source' => $source]);
        $make('delivered', 'showroom', 7000); $make('pending', 'showroom', 3000); $make('cancelled', 'showroom', 9000); $make('delivered', null, 5000);
        $r = $this->actingAs($this->user())->get('/admin/showroom/report')->assertOk();
        $r->assertSee('50%')->assertSee('Rs. 10,000')->assertSee('nike')->assertSee('2 visits · 2 people')->assertSee('Popular shoe')->assertSee('mobile 2')->assertSee('balanced 2');
        $this->assertSame([4, 2, 1, 1, 1], [$r->viewData('f')['views'], $r->viewData('f')['enters'], $r->viewData('f')['select'], $r->viewData('f')['add_to_cart'], $r->viewData('f')['checkout_click']]);
        $this->assertSame([2, 10000, 3], [$r->viewData('orderCount'), $r->viewData('orderRevenue'), $r->viewData('allOrders')]);          // cancelled order excluded; 2 of 3 live orders began in the showroom
        $this->actingAs($this->user())->get('/admin/showroom/report?from=nonsense')->assertSessionHasErrors('from');
    }
}
