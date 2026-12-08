<?php

namespace Tests\Feature\Procurement;

use App\Models\Bale;
use App\Models\Pair;
use App\Models\PairPhoto;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PairService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Stage 3: individual pair records, inspection, photographs, filters, bulk edit, export, cost privacy. */
class Stage3PairsTest extends TestCase
{
    use RefreshDatabase;

    protected function user(string $role): User
    {
        $u = User::factory()->create(); $u->forceFill(['role' => $role, 'is_active' => true])->save();

        return $u;
    }

    protected function lot(string $n = 'L2612-01'): Purchase
    {
        $s = Supplier::firstOrCreate(['name' => 'Bale Brothers'], ['is_active' => true]);
        $p = Purchase::create(['lot_number' => $n, 'supplier_id' => $s->id, 'purchase_date' => now(), 'currency' => 'PKR', 'landed_cost_pkr' => 50000, 'purchase_price_pkr' => 50000, 'status' => 'received', 'bales_expected' => 1, 'pairs_expected' => 50]);
        Bale::create(['purchase_id' => $p->id, 'code' => $n.'-B01', 'pairs_expected' => 50, 'pairs_received' => 50, 'status' => 'received']);

        return $p->fresh();
    }

    protected function pair(array $over = [], ?Purchase $lot = null): Pair
    {
        $lot ??= Purchase::first() ?? $this->lot();
        static $i = 0;

        return Pair::create(array_merge(['sku' => 'ZP-'.$lot->lot_number.'-'.sprintf('%04d', ++$i + random_int(100, 9999)), 'purchase_id' => $lot->id, 'bale_id' => $lot->bales()->value('id'), 'status' => 'awaiting_inspection'], $over));
    }

    /** A real 1x1 PNG so the image validator accepts it without needing the GD extension. */
    protected function png(string $name = 'shoe.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
    }

    // ---------------- Independent records ----------------
    public function test_two_pairs_of_the_same_model_stay_separate_records(): void
    {
        Storage::fake('public');
        $m = $this->user('manager');
        $a = $this->pair(['brand' => 'Nike', 'model' => 'Air Max 90', 'size' => '42', 'grade' => 'A']);
        $b = $this->pair(['brand' => 'Nike', 'model' => 'Air Max 90', 'size' => '42', 'grade' => 'A']);
        $this->assertNotSame($a->sku, $b->sku);
        $this->actingAs($m)->put("/admin/pairs/{$b->id}", ['grade' => 'C', 'defects' => 'sole yellowing', 'colour' => 'white'])->assertSessionHasNoErrors();
        $this->actingAs($m)->post("/admin/pairs/{$a->id}/photos", ['photos' => [$this->png('a1.png'), $this->png('a2.png')]])->assertSessionHasNoErrors();
        $this->assertSame('A', $a->fresh()->grade);
        $this->assertNull($a->fresh()->defects);
        $this->assertSame('C', $b->fresh()->grade);
        $this->assertSame(2, $a->photos()->count());
        $this->assertSame(0, $b->photos()->count());
        $this->actingAs($m)->get('/admin/pairs?q=Air+Max')->assertSee($a->sku)->assertSee($b->sku);
    }

    public function test_unidentified_pairs_can_be_described_graded_and_made_sellable(): void
    {
        $u = $this->user('staff');
        $p = $this->pair();
        $this->assertNull($p->brand);
        $this->actingAs($u)->put("/admin/pairs/{$p->id}", ['shoe_type' => 'sneaker', 'size' => '8.5', 'size_system' => 'UK', 'grade' => 'B', 'colour' => 'grey'])->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame('Unbranded sneaker', $p->display_name);
        $this->actingAs($u)->post("/admin/pairs/{$p->id}/status", ['to' => 'sellable'])->assertSessionHasNoErrors();
        $this->assertSame('sellable', $p->fresh()->status);
        $this->actingAs($u)->get('/admin/pairs?unidentified=1')->assertSee($p->sku);
        $this->pair(['brand' => 'Clarks']);
        $page = $this->actingAs($u)->get('/admin/pairs?unidentified=1');
        $this->assertSame(1, $page->viewData('pairs')->total());
    }

    public function test_pair_details_are_validated_and_cleaned(): void
    {
        $u = $this->user('staff'); $p = $this->pair(['brand' => 'Old']);
        foreach ([['grade' => 'Z'], ['size' => 'abc'], ['size' => '42.55'], ['shoe_type' => 'spaceboot'], ['size_system' => 'XX'], ['defects' => str_repeat('x', 2001)], ['brand' => str_repeat('b', 121)]] as $bad) {
            $this->actingAs($u)->put("/admin/pairs/{$p->id}", $bad)->assertSessionHasErrors();
        }
        $this->assertSame('Old', $p->fresh()->brand);
        $this->actingAs($u)->put("/admin/pairs/{$p->id}", ['brand' => '   ', 'model' => '  Desert Boot  ', 'colour' => '', 'size' => '42'])->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertNull($p->brand);
        $this->assertSame('Desert Boot', $p->model);
        $this->assertNull($p->colour);
    }

    // ---------------- Money stays with finance roles ----------------
    public function test_only_procurement_roles_can_set_prices_and_see_costs(): void
    {
        $staff = $this->user('staff'); $manager = $this->user('manager');
        $p = $this->pair(['allocated_cost' => '1234.56', 'cost_basis' => '1234.56']);
        $this->actingAs($staff)->put("/admin/pairs/{$p->id}", ['grade' => 'B', 'selling_price' => 9999, 'estimated_value' => '5000'])->assertSessionHasNoErrors();
        $this->assertNull($p->fresh()->selling_price);          // sent by a staff member: ignored
        $this->assertNull($p->fresh()->estimated_value);
        $this->assertSame('B', $p->fresh()->grade);            // the permitted part still saved
        $staffPage = $this->actingAs($staff)->get("/admin/pairs/{$p->id}")->assertOk();
        $staffPage->assertDontSee('Selling price')->assertDontSee('1,234.56')->assertDontSee('Cost basis');
        $this->actingAs($staff)->get('/admin/pairs')->assertDontSee('1,234.56')->assertDontSee('Cost basis');
        $this->actingAs($manager)->put("/admin/pairs/{$p->id}", ['selling_price' => '7,500', 'estimated_value' => '5,000.50'])->assertSessionHasNoErrors();
        $this->assertSame(7500, $p->fresh()->selling_price);
        $this->assertSame('5000.50', $p->fresh()->estimated_value);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'pair_price']);
        $this->actingAs($manager)->get("/admin/pairs/{$p->id}")->assertSee('Selling price')->assertSee('1,234.56')->assertSee('Cost basis');
        $this->actingAs($manager)->get('/admin/pairs')->assertSee('Cost basis');
        $this->actingAs($manager)->put("/admin/pairs/{$p->id}", ['selling_price' => -5])->assertSessionHasErrors('selling_price');
        $this->actingAs($manager)->put("/admin/pairs/{$p->id}", ['estimated_value' => '12.345'])->assertSessionHasErrors('estimated_value');
    }

    // ---------------- Inspection ----------------
    public function test_complete_inspection_saves_the_result_and_moves_the_pair_in_one_step(): void
    {
        $u = $this->user('staff'); $p = $this->pair(['status' => 'received']);
        $this->actingAs($u)->post("/admin/pairs/{$p->id}/inspect", ['outcome' => 'sellable', 'size' => '43', 'defects' => 'none visible'])->assertSessionHasErrors('grade'); // grade is required
        $this->assertSame('received', $p->fresh()->status);
        $this->actingAs($u)->post("/admin/pairs/{$p->id}/inspect", ['outcome' => 'sellable', 'grade' => 'A', 'size' => '43', 'size_system' => 'EU', 'defects' => 'none visible', 'inspection_notes' => 'clean, like new'])->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame(['sellable', 'A', '43', 'clean, like new'], [$p->status, $p->grade, $p->size, $p->inspection_notes]);
        $this->assertSame(['received', 'awaiting_inspection'], $p->histories()->reorder('id')->pluck('from_status')->all());
        $this->assertSame(['awaiting_inspection', 'sellable'], $p->histories()->reorder('id')->pluck('to_status')->all());
        $this->assertSame($u->id, $p->inspected_by);
    }

    public function test_inspection_outcomes_follow_the_workflow_rules(): void
    {
        $u = $this->user('staff');
        $none = $this->pair(); // no size
        $this->actingAs($u)->post("/admin/pairs/{$none->id}/inspect", ['outcome' => 'sellable', 'grade' => 'B'])->assertSessionHasErrors('status'); // sellable needs a size
        $this->assertSame('awaiting_inspection', $none->fresh()->status);
        $this->actingAs($u)->post("/admin/pairs/{$none->id}/inspect", ['outcome' => 'requires_cleaning', 'grade' => 'C', 'inspection_notes' => 'mud'])->assertSessionHasNoErrors();
        $this->assertSame('requires_cleaning', $none->fresh()->status);
        $bad = $this->pair();
        $this->actingAs($u)->post("/admin/pairs/{$bad->id}/inspect", ['outcome' => 'unsellable'])->assertSessionHasErrors('note'); // needs a reason
        $this->actingAs($u)->post("/admin/pairs/{$bad->id}/inspect", ['outcome' => 'unsellable', 'inspection_notes' => 'sole separated, not repairable'])->assertSessionHasNoErrors(); // grade not needed
        $this->assertSame('unsellable', $bad->fresh()->status);
        foreach (['listed', 'sold', 'rejected', ''] as $outcome) $this->actingAs($u)->post("/admin/pairs/{$this->pair()->id}/inspect", ['outcome' => $outcome, 'grade' => 'A'])->assertSessionHasErrors();
    }

    // ---------------- Frozen pairs ----------------
    public function test_a_reserved_or_sold_pair_keeps_its_description_and_photos(): void
    {
        Storage::fake('public');
        $m = $this->user('manager');
        foreach (['reserved', 'sold'] as $status) {
            $p = $this->pair(['status' => $status, 'brand' => 'Adidas', 'grade' => 'A', 'size' => '42', 'selling_price' => 8000]);
            $this->actingAs($m)->put("/admin/pairs/{$p->id}", ['brand' => 'Hacked', 'grade' => 'D', 'selling_price' => 1, 'inspection_notes' => 'packed for dispatch'])->assertSessionHasNoErrors();
            $p->refresh();
            $this->assertSame(['Adidas', 'A', 8000, 'packed for dispatch'], [$p->brand, $p->grade, $p->selling_price, $p->inspection_notes]);
            $this->actingAs($m)->post("/admin/pairs/{$p->id}/photos", ['photos' => [$this->png()]])->assertSessionHasErrors('photos');
            $this->assertSame(0, $p->photos()->count());
            $this->actingAs($m)->get("/admin/pairs/{$p->id}")->assertOk()->assertSee('only the notes can change');
        }
    }

    // ---------------- Photographs ----------------
    public function test_photographs_are_stored_publicly_the_first_is_main_and_there_is_a_limit(): void
    {
        Storage::fake('public');
        $u = $this->user('staff'); $p = $this->pair();
        $this->actingAs($u)->post("/admin/pairs/{$p->id}/photos", ['photos' => [$this->png('1.png'), $this->png('2.png'), $this->png('3.png')]])->assertSessionHasNoErrors();
        $photos = $p->photos()->get();
        $this->assertCount(3, $photos);
        $this->assertTrue($photos[0]->is_primary);
        $this->assertFalse($photos[1]->is_primary);
        foreach ($photos as $ph) { Storage::disk('public')->assertExists($ph->path); $this->assertStringStartsWith('pairs/'.$p->id.'/', $ph->path); }
        $this->actingAs($u)->post("/admin/pairs/{$p->id}/photos", ['photos' => array_map(fn ($i) => $this->png("x$i.png"), range(1, 10))])->assertSessionHasErrors('photos'); // 3 + 10 > 12
        $this->assertSame(3, $p->photos()->count());
        $this->actingAs($u)->post("/admin/pairs/{$p->id}/photos", ['photos' => array_map(fn ($i) => $this->png("y$i.png"), range(1, 9))])->assertSessionHasNoErrors(); // exactly 12
        $this->assertSame(12, $p->photos()->count());
    }

    public function test_only_real_images_are_accepted(): void
    {
        Storage::fake('public');
        $u = $this->user('staff'); $p = $this->pair();
        // Real files on disk: a genuine upload is checked by its CONTENT, so a script renamed to .png is refused.
        $real = function (string $name, string $content) {
            $path = tempnam(sys_get_temp_dir(), 'zup');
            file_put_contents($path, $content);

            return new UploadedFile($path, $name, null, null, true);
        };
        $bad = [
            $real('fake.png', '<?php echo "pwned"; ?>'),
            $real('page.jpg', '<html><script>alert(1)</script></html>'),
            $real('doc.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"),
            UploadedFile::fake()->create('shell.php', 5, 'application/x-php'),
        ];
        foreach ($bad as $file) {
            $this->actingAs($u)->post("/admin/pairs/{$p->id}/photos", ['photos' => [$file]])->assertSessionHasErrors();
        }
        $this->assertSame(0, $p->photos()->count());
        $good = $real('real.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
        $this->actingAs($u)->post("/admin/pairs/{$p->id}/photos", ['photos' => [$good]])->assertSessionHasNoErrors();
        $this->assertSame(1, $p->photos()->count());
    }

    public function test_main_photo_can_be_changed_and_deleting_it_promotes_another(): void
    {
        Storage::fake('public');
        $u = $this->user('staff'); $p = $this->pair();
        $this->actingAs($u)->post("/admin/pairs/{$p->id}/photos", ['photos' => [$this->png('1.png'), $this->png('2.png')]]);
        [$first, $second] = $p->photos()->get()->all();
        $this->actingAs($u)->post("/admin/pairs/{$p->id}/photos/{$second->id}/primary")->assertSessionHasNoErrors();
        $this->assertSame($second->id, $p->fresh()->photos()->first()->id);
        $this->assertSame(1, $p->photos()->where('is_primary', true)->count());
        $this->actingAs($u)->delete("/admin/pairs/{$p->id}/photos/{$second->id}")->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($second->path);
        $this->assertTrue($first->fresh()->is_primary);
        // a photo from another pair cannot be touched through this pair
        $other = $this->pair();
        $this->actingAs($u)->post("/admin/pairs/{$other->id}/photos", ['photos' => [$this->png('o.png')]]);
        $foreign = $other->photos()->first();
        $this->actingAs($u)->post("/admin/pairs/{$p->id}/photos/{$foreign->id}/primary")->assertNotFound();
        $this->actingAs($u)->delete("/admin/pairs/{$p->id}/photos/{$foreign->id}")->assertNotFound();
        $this->assertNotNull(PairPhoto::find($foreign->id));
    }

    // ---------------- List, filters, sort ----------------
    public function test_the_pairs_list_filters_by_every_attribute(): void
    {
        $u = $this->user('staff');
        $lotA = $this->lot('LOT-A'); $lotB = $this->lot('LOT-B');
        $a = $this->pair(['brand' => 'Nike', 'model' => 'Pegasus', 'shoe_type' => 'sports', 'size' => '43', 'colour' => 'Black', 'grade' => 'A', 'status' => 'sellable'], $lotA);
        $b = $this->pair(['brand' => 'Clarks', 'model' => 'Desert', 'shoe_type' => 'boot', 'size' => '41', 'colour' => 'Tan', 'grade' => 'C', 'status' => 'requires_repair', 'defects' => 'torn lining'], $lotB);
        $c = $this->pair(['status' => 'received'], $lotB);
        $skus = fn ($qs) => $this->actingAs($u)->get('/admin/pairs?'.$qs)->viewData('pairs')->pluck('sku')->all();
        $this->assertEqualsCanonicalizing([$a->sku, $b->sku, $c->sku], $skus(''));
        $this->assertSame([$a->sku], $skus('status=sellable'));
        $this->assertEqualsCanonicalizing([$b->sku, $c->sku], $skus('purchase_id='.$lotB->id));
        $this->assertSame([$b->sku], $skus('grade=C'));
        $this->assertSame([$a->sku], $skus('brand=nik'));
        $this->assertSame([$b->sku], $skus('size=41'));
        $this->assertSame([$b->sku], $skus('shoe_type=boot'));
        $this->assertSame([$a->sku], $skus('q=black'));
        $this->assertSame([$b->sku], $skus('q=torn'));          // searches defects too
        $this->assertSame([$c->sku], $skus('q='.$c->sku));
        $this->assertSame([$c->sku], $skus('unidentified=1'));
        $this->assertSame([], $skus('q=nothing-like-this'));
        $this->assertCount(3, $skus('sort=size')); // every sort option runs without error
    }

    public function test_size_sort_is_numeric_not_alphabetical(): void
    {
        $u = $this->user('staff');
        $s9 = $this->pair(['size' => '9', 'status' => 'sellable']); $s42 = $this->pair(['size' => '42', 'status' => 'sellable']); $s85 = $this->pair(['size' => '8.5', 'status' => 'sellable']);
        $order = $this->actingAs($u)->get('/admin/pairs?sort=size')->viewData('pairs')->pluck('size')->all();
        $this->assertSame(['8.5', '9', '42'], $order);
    }

    public function test_photo_filters_and_status_counts(): void
    {
        Storage::fake('public');
        $u = $this->user('staff');
        $with = $this->pair(['status' => 'sellable']); $without = $this->pair(['status' => 'sellable']);
        $this->actingAs($u)->post("/admin/pairs/{$with->id}/photos", ['photos' => [$this->png()]]);
        $this->assertSame([$without->sku], $this->actingAs($u)->get('/admin/pairs?photos=none')->viewData('pairs')->pluck('sku')->all());
        $this->assertSame([$with->sku], $this->actingAs($u)->get('/admin/pairs?photos=some')->viewData('pairs')->pluck('sku')->all());
        $this->assertSame(2, (int) $this->actingAs($u)->get('/admin/pairs')->viewData('counts')['sellable']);
    }

    // ---------------- Bulk edit ----------------
    public function test_bulk_edit_applies_to_selected_pairs_and_skips_frozen_ones(): void
    {
        $m = $this->user('manager');
        $a = $this->pair(); $b = $this->pair(); $sold = $this->pair(['status' => 'sold', 'grade' => 'A']); $untouched = $this->pair();
        $this->actingAs($m)->post('/admin/pairs/bulk-edit', ['ids' => [$a->id, $b->id, $sold->id], 'grade' => 'B', 'shoe_type' => 'loafer', 'colour' => 'brown', 'selling_price' => 5500])->assertSessionHas('status', fn ($s) => str_contains($s, '2 pair(s) updated') && str_contains($s, '1 skipped'));
        foreach ([$a, $b] as $p) $this->assertSame(['B', 'loafer', 'brown', 5500], [$p->fresh()->grade, $p->fresh()->shoe_type, $p->fresh()->colour, $p->fresh()->selling_price]);
        $this->assertSame('A', $sold->fresh()->grade);
        $this->assertNull($untouched->fresh()->grade);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'pairs_bulk_edit']);
    }

    public function test_staff_bulk_edit_cannot_set_prices_and_bad_values_are_refused(): void
    {
        $staff = $this->user('staff'); $p = $this->pair();
        $this->actingAs($staff)->post('/admin/pairs/bulk-edit', ['ids' => [$p->id], 'grade' => 'A', 'selling_price' => 100])->assertSessionHasNoErrors();
        $this->assertSame('A', $p->fresh()->grade);
        $this->assertNull($p->fresh()->selling_price);
        foreach ([['grade' => 'Q'], ['shoe_type' => 'nope'], ['size_system' => 'XX'], ['ids' => []], ['ids' => range(1, 501)]] as $bad) $this->actingAs($staff)->post('/admin/pairs/bulk-edit', array_merge(['ids' => [$p->id], 'grade' => 'A'], $bad))->assertSessionHasErrors();
        $this->actingAs($staff)->post('/admin/pairs/bulk-edit', ['ids' => [$p->id]])->assertSessionHas('status', fn ($s) => str_contains($s, '0 pair(s) updated')); // nothing to change
    }

    // ---------------- Export ----------------
    public function test_csv_export_follows_the_filters_guards_formulas_and_hides_costs_from_floor_staff(): void
    {
        $manager = $this->user('manager'); $staff = $this->user('staff');
        $a = $this->pair(['brand' => 'Nike', 'status' => 'sellable', 'defects' => '=HYPERLINK("http://evil")', 'cost_basis' => '4321.50', 'selling_price' => 9000]);
        $b = $this->pair(['brand' => 'Clarks', 'status' => 'received']);
        $csv = $this->actingAs($manager)->get('/admin/pairs/export?status=sellable')->assertOk()->streamedContent();
        $this->assertStringContainsString($a->sku, $csv);
        $this->assertStringNotContainsString($b->sku, $csv);
        $this->assertStringContainsString('Cost basis', $csv);
        $this->assertStringContainsString('4321.50', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);                  // formula neutralised
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
        $staffCsv = $this->actingAs($staff)->get('/admin/pairs/export')->assertOk()->streamedContent();
        $this->assertStringContainsString($a->sku, $staffCsv);
        $this->assertStringNotContainsString('Cost basis', $staffCsv);
        $this->assertStringNotContainsString('4321.50', $staffCsv);
        $this->assertStringNotContainsString('9000', $staffCsv);
    }

    // ---------------- Permissions ----------------
    public function test_customers_and_guests_cannot_reach_any_pair_screen(): void
    {
        $p = $this->pair(); $customer = User::factory()->create();
        foreach (['get' => ['/admin/pairs', "/admin/pairs/{$p->id}", '/admin/pairs/export'], 'post' => ["/admin/pairs/{$p->id}/inspect", "/admin/pairs/{$p->id}/status", '/admin/pairs/bulk-edit', "/admin/pairs/{$p->id}/photos"], 'put' => ["/admin/pairs/{$p->id}"]] as $verb => $urls) {
            foreach ($urls as $url) {
                $this->$verb($url)->assertRedirect();
                $this->actingAs($customer)->$verb($url)->assertForbidden();
                auth()->logout();
            }
        }
        $this->assertSame('awaiting_inspection', $p->fresh()->status);
    }

    public function test_pair_page_shows_the_full_history_and_the_lot_link_only_to_finance_roles(): void
    {
        $manager = $this->user('manager'); $staff = $this->user('staff');
        $p = $this->pair(['status' => 'received', 'grade' => 'B', 'size' => '41']);
        app(PairService::class)->transition($p, 'awaiting_inspection', 'identified as Bata', $staff->id);
        $this->actingAs($manager)->get("/admin/pairs/{$p->id}")->assertOk()->assertSee('identified as Bata')->assertSee('href="'.route('admin.purchases.show', $p->purchase).'"', false);
        $this->actingAs($staff)->get("/admin/pairs/{$p->id}")->assertOk()->assertSee('identified as Bata')->assertDontSee('href="'.route('admin.purchases.show', $p->purchase).'"', false);
    }
}
