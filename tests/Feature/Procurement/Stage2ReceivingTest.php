<?php

namespace Tests\Feature\Procurement;

use App\Models\Bale;
use App\Models\Pair;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PairService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Stage 2: receiving, discrepancies, pair records and SKUs, the status workflow, sorting and inspection lists. */
class Stage2ReceivingTest extends TestCase
{
    use RefreshDatabase;

    protected function user(string $role): User
    {
        $u = User::factory()->create(); $u->forceFill(['role' => $role, 'is_active' => true])->save();

        return $u;
    }

    protected function lot(string $number = 'L2612-01', array $balePairs = [10, 6], string $status = 'in_transit'): Purchase
    {
        $s = Supplier::firstOrCreate(['name' => 'Bale Brothers'], ['is_active' => true]);
        $p = Purchase::create(['lot_number' => $number, 'supplier_id' => $s->id, 'purchase_date' => now()->subDays(5), 'currency' => 'PKR', 'purchase_price' => 100000, 'purchase_price_pkr' => 100000, 'landed_cost_pkr' => 123456.78, 'status' => $status, 'bales_expected' => count($balePairs), 'pairs_expected' => array_sum($balePairs)]);
        foreach ($balePairs as $i => $n) Bale::create(['purchase_id' => $p->id, 'code' => $number.'-B'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT), 'pairs_expected' => $n]);

        return $p;
    }

    protected function receive(User $u, Purchase $p, array $rows, ?string $date = null)
    {
        return $this->actingAs($u)->post("/admin/receiving/{$p->id}", ['received_at' => $date ?? now()->toDateString(), 'rows' => $rows]);
    }

    protected function counted(Purchase $p, array $counts): Purchase
    {
        foreach ($p->bales()->get() as $i => $b) $b->update(['pairs_received' => $counts[$i] ?? $b->pairs_expected, 'status' => 'received']);

        return $p->fresh();
    }

    // ---------------- Receiving ----------------
    public function test_counting_bales_records_quantities_and_marks_the_lot_received_only_when_every_bale_is_counted(): void
    {
        $p = $this->lot(); $u = $this->user('staff');
        [$b1, $b2] = $p->bales;
        $this->receive($u, $p, [$b1->id => ['received' => 10, 'weight_kg' => '48.5'], $b2->id => ['received' => '']])->assertSessionHasNoErrors();
        $this->assertSame(10, $b1->fresh()->pairs_received);
        $this->assertSame('48.50', $b1->fresh()->weight_kg);
        $this->assertSame('received', $b1->fresh()->status);
        $this->assertNull($b2->fresh()->pairs_received);
        $this->assertSame('in_transit', $p->fresh()->status); // one bale still uncounted
        $this->receive($u, $p, [$b2->id => ['received' => 6]])->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame('received', $p->status);
        $this->assertNotNull($p->received_at);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'purchase_received']);
    }

    public function test_a_quantity_discrepancy_must_be_explained_and_is_recorded(): void
    {
        $p = $this->lot(); $u = $this->user('staff');
        [$b1, $b2] = $p->bales;
        $this->receive($u, $p, [$b1->id => ['received' => 8], $b2->id => ['received' => 6]])->assertSessionHasErrors("rows.{$b1->id}.note");
        $this->assertNull($b1->fresh()->pairs_received); // nothing saved when any row is invalid
        $this->assertNull($b2->fresh()->pairs_received);
        $this->receive($u, $p, [$b1->id => ['received' => 8, 'note' => '2 pairs missing, bale torn at customs'], $b2->id => ['received' => 7, 'note' => 'one extra pair found']])->assertSessionHasNoErrors();
        $this->assertSame(-2, $b1->fresh()->discrepancy);
        $this->assertSame(1, $b2->fresh()->discrepancy);
        $this->assertSame('2 pairs missing, bale torn at customs', $b1->fresh()->discrepancy_note);
        $summary = app(\App\Services\ReceivingService::class)->summary($p->fresh());
        $this->assertSame([16, 15, -1], [$summary['expected'], $summary['received'], $summary['difference']]);
        // a correct count afterwards clears the stale note
        $this->receive($u, $p, [$b1->id => ['received' => 10]])->assertSessionHasNoErrors();
        $this->assertNull($b1->fresh()->discrepancy_note);
    }

    public function test_invalid_counts_are_refused(): void
    {
        $p = $this->lot(); $u = $this->user('staff'); $b1 = $p->bales[0];
        foreach (['abc', '-1', '2.5', '999999'] as $bad) $this->receive($u, $p, [$b1->id => ['received' => $bad, 'note' => 'x y z']])->assertSessionHasErrors("rows.{$b1->id}.received");
        $this->receive($u, $p, [$b1->id => ['received' => 10]], now()->addDay()->toDateString())->assertSessionHasErrors('received_at');
        $this->assertNull($b1->fresh()->pairs_received);
    }

    public function test_cancelled_closed_and_bale_less_lots_cannot_be_received(): void
    {
        $u = $this->user('staff');
        $cancelled = $this->lot('L-C', [5], 'cancelled'); $closed = $this->lot('L-D', [5], 'closed'); $empty = $this->lot('L-E', [], 'ordered');
        foreach ([$cancelled, $closed] as $p) { $this->receive($u, $p, [$p->bales[0]->id => ['received' => 5]])->assertSessionHasErrors('rows'); $this->assertNull($p->bales[0]->fresh()->pairs_received); }
        $this->receive($u, $empty, ['x' => ['received' => 1]])->assertSessionHasErrors('rows');
    }

    public function test_a_count_cannot_be_lowered_below_the_pairs_already_registered(): void
    {
        $p = $this->lot('L-R', [10]); $u = $this->user('staff'); $b = $p->bales[0];
        $this->receive($u, $p, [$b->id => ['received' => 10]]);
        $this->actingAs($u)->post("/admin/receiving/{$p->id}/bales/{$b->id}/pairs", ['count' => 4])->assertSessionHasNoErrors();
        $this->receive($u, $p, [$b->id => ['received' => 3, 'note' => 'recount']])->assertSessionHasErrors("rows.{$b->id}.received");
        $this->assertSame(10, $b->fresh()->pairs_received);
        $this->receive($u, $p, [$b->id => ['received' => 12, 'note' => 'two more pairs found at the bottom']])->assertSessionHasNoErrors(); // raising it is fine
        $this->assertSame(12, $b->fresh()->pairs_received);
    }

    // ---------------- Pair records and SKUs ----------------
    public function test_pair_records_get_unique_sequential_skus_and_cannot_exceed_the_count(): void
    {
        $p = $this->lot('L2612-01', [5, 3]); $u = $this->user('staff'); [$b1, $b2] = $p->bales;
        $this->actingAs($u)->post("/admin/receiving/{$p->id}/bales/{$b1->id}/pairs", ['count' => 2])->assertSessionHasErrors('count'); // not counted yet
        $this->counted($p, [5, 3]);
        $this->actingAs($u)->post("/admin/receiving/{$p->id}/bales/{$b1->id}/pairs", ['count' => 3])->assertSessionHasNoErrors();
        $this->actingAs($u)->post("/admin/receiving/{$p->id}/bales/{$b2->id}/pairs", ['count' => 3])->assertSessionHasNoErrors();
        $this->actingAs($u)->post("/admin/receiving/{$p->id}/bales/{$b1->id}/pairs", ['count' => 2])->assertSessionHasNoErrors();
        $this->actingAs($u)->post("/admin/receiving/{$p->id}/bales/{$b1->id}/pairs", ['count' => 1])->assertSessionHasErrors('count'); // 5 counted, 5 registered
        $skus = Pair::where('purchase_id', $p->id)->orderBy('id')->pluck('sku')->all();
        $this->assertSame(['ZP-L2612-01-0001', 'ZP-L2612-01-0002', 'ZP-L2612-01-0003', 'ZP-L2612-01-0004', 'ZP-L2612-01-0005', 'ZP-L2612-01-0006', 'ZP-L2612-01-0007', 'ZP-L2612-01-0008'], $skus);
        $this->assertSame(8, Pair::count());
        $this->assertCount(8, array_unique($skus));
        $first = Pair::orderBy('id')->first();
        $this->assertSame('received', $first->status);
        $this->assertDatabaseHas('pair_status_histories', ['pair_id' => $first->id, 'from_status' => null, 'to_status' => 'received']);
        foreach ([0, 501, -2] as $bad) $this->actingAs($u)->post("/admin/receiving/{$p->id}/bales/{$b2->id}/pairs", ['count' => $bad])->assertSessionHasErrors('count');
    }

    public function test_skus_stay_unique_across_lots_and_pairs_can_be_left_unidentified(): void
    {
        $a = $this->counted($this->lot('LOT-A', [2]), [2]); $b = $this->counted($this->lot('lot-b', [2]), [2]); $u = $this->user('staff');
        $this->actingAs($u)->post("/admin/receiving/{$a->id}/bales/{$a->bales[0]->id}/pairs", ['count' => 2]);
        $this->actingAs($u)->post("/admin/receiving/{$b->id}/bales/{$b->bales[0]->id}/pairs", ['count' => 2]);
        $this->assertCount(4, array_unique(Pair::pluck('sku')->all()));
        $this->assertSame('ZP-LOT-B-0001', Pair::where('purchase_id', $b->id)->orderBy('id')->value('sku')); // upper-cased
        $p = Pair::first();
        $this->assertNull($p->brand);
        $this->assertNull($p->model);
        $this->assertSame('Unbranded shoe', $p->display_name);
        $p->update(['shoe_type' => 'sneaker']);
        $this->assertSame('Unbranded sneaker', $p->fresh()->display_name);
        $p->update(['brand' => 'Clarks', 'model' => 'Desert Boot']);
        $this->assertSame('Clarks Desert Boot', $p->fresh()->display_name);
    }

    public function test_bale_status_follows_its_pairs(): void
    {
        $p = $this->counted($this->lot('L-S', [3]), [3]); $b = $p->bales[0]; $u = $this->user('staff'); $svc = app(PairService::class);
        $this->assertSame('received', $b->fresh()->status);
        $this->actingAs($u)->post("/admin/receiving/{$p->id}/bales/{$b->id}/pairs", ['count' => 2]);
        $this->assertSame('sorting', $b->fresh()->status); // 2 of 3 registered
        $this->actingAs($u)->post("/admin/receiving/{$p->id}/bales/{$b->id}/pairs", ['count' => 1]);
        $this->assertSame('sorting', $b->fresh()->status); // all registered but still unsorted
        foreach (Pair::all() as $pair) $svc->transition($pair, 'awaiting_inspection', null, $u->id);
        $this->assertSame('sorted', $b->fresh()->status);
    }

    // ---------------- Status workflow ----------------
    protected function pair(string $status = 'received', array $over = []): Pair
    {
        $p = $this->counted($this->lot('L-'.Pair::count().'-'.random_int(100, 999), [50]), [50]);

        return Pair::create(array_merge(['sku' => 'ZP-T-'.(Pair::count() + 1).random_int(1000, 9999), 'purchase_id' => $p->id, 'bale_id' => $p->bales[0]->id, 'status' => $status], $over));
    }

    public function test_every_legal_move_works_and_every_other_move_is_refused(): void
    {
        $svc = app(PairService::class); $u = $this->user('staff');
        $all = array_keys(PairService::MOVES);
        foreach (PairService::MOVES as $from => $targets) {
            foreach ($all as $to) {
                if ($to === $from) continue;
                $pair = $this->pair($from, ['grade' => 'B', 'size' => '42']);
                $legal = in_array($to, $targets, true);
                $manual = ! in_array($from, ['listed', 'reserved', 'sold'], true) && ! in_array($to, ['listed', 'reserved', 'sold'], true);
                try {
                    $svc->transition($pair, $to, 'because it is damaged', $u->id, false);
                    $this->assertTrue($legal && $manual, "$from -> $to must have been refused by hand");
                    $this->assertSame($to, $pair->fresh()->status);
                } catch (ValidationException $e) {
                    $this->assertFalse($legal && $manual, "$from -> $to should be allowed by hand");
                    $this->assertSame($from, $pair->fresh()->status);
                }
                if ($legal && ! $manual) { // the system (publishing and orders) may make the commercial moves
                    $svc->transition($pair, $to, 'system move', null, true);
                    $this->assertSame($to, $pair->fresh()->status, "$from -> $to by the system");
                }
            }
        }
    }

    public function test_a_pair_needs_a_grade_and_size_to_become_sellable_and_a_reason_to_be_written_off(): void
    {
        $svc = app(PairService::class); $u = $this->user('staff');
        $pair = $this->pair('awaiting_inspection');
        try { $svc->transition($pair, 'sellable', null, $u->id); $this->fail('no grade or size'); } catch (ValidationException) {}
        $pair->update(['grade' => 'A']);
        try { $svc->transition($pair, 'sellable', null, $u->id); $this->fail('no size'); } catch (ValidationException) {}
        $pair->update(['size' => '41']);
        $svc->transition($pair, 'sellable', null, $u->id);
        $this->assertSame('sellable', $pair->fresh()->status);
        foreach (['unsellable', 'rejected'] as $to) {
            $other = $this->pair('awaiting_inspection');
            try { $svc->transition($other, $to, '  ', $u->id); $this->fail("$to without a reason"); } catch (ValidationException) {}
            $svc->transition($other, $to, 'sole completely detached', $u->id);
            $this->assertSame($to, $other->fresh()->status);
        }
    }

    public function test_every_status_change_is_recorded_with_who_when_and_why(): void
    {
        $svc = app(PairService::class); $u = $this->user('staff');
        $pair = $this->pair('received', ['grade' => 'B', 'size' => '40']);
        $svc->transition($pair, 'awaiting_inspection', 'identified: Nike', $u->id);
        $svc->transition($pair, 'sellable', 'looks good', $u->id);
        $h = $pair->histories()->reorder('id')->get();
        $this->assertSame(['awaiting_inspection', 'sellable'], $h->pluck('to_status')->all());
        $this->assertSame(['received', 'awaiting_inspection'], $h->pluck('from_status')->all());
        $this->assertSame([$u->id, $u->id], $h->pluck('user_id')->all());
        $this->assertSame('identified: Nike', $h[0]->note);
        $this->assertSame($u->id, $pair->fresh()->inspected_by); // set when it left "awaiting inspection"
        $this->assertNotNull($pair->fresh()->inspected_at);
    }

    // ---------------- Sorting and inspection lists, bulk moves ----------------
    public function test_sorting_and_inspection_lists_show_the_right_stages_with_filters(): void
    {
        $u = $this->user('staff');
        $a = $this->pair('received', ['brand' => 'Adidas', 'grade' => 'A']); $b = $this->pair('awaiting_sorting', ['brand' => 'Puma']);
        $c = $this->pair('awaiting_inspection', ['brand' => 'Clarks', 'grade' => 'B']); $d = $this->pair('requires_repair', ['brand' => 'Bata']); $e = $this->pair('sellable', ['brand' => 'Hush']);
        $sorting = $this->actingAs($u)->get('/admin/sorting')->assertOk();
        $sorting->assertSee($a->sku)->assertSee($b->sku)->assertDontSee($c->sku)->assertDontSee($e->sku);
        $insp = $this->actingAs($u)->get('/admin/inspection')->assertOk();
        $insp->assertSee($c->sku)->assertSee($d->sku)->assertDontSee($a->sku)->assertDontSee($e->sku);
        $this->actingAs($u)->get('/admin/sorting?q=Puma')->assertSee($b->sku)->assertDontSee($a->sku);
        $this->actingAs($u)->get('/admin/sorting?grade=A')->assertSee($a->sku)->assertDontSee($b->sku);
        $this->actingAs($u)->get('/admin/inspection?status=requires_repair')->assertSee($d->sku)->assertDontSee($c->sku);
        $this->actingAs($u)->get('/admin/inspection?purchase_id='.$c->purchase_id)->assertSee($c->sku)->assertDontSee($d->sku);
    }

    public function test_bulk_move_moves_the_valid_pairs_and_reports_the_rest(): void
    {
        $u = $this->user('staff');
        $ok1 = $this->pair('received'); $ok2 = $this->pair('awaiting_sorting'); $sold = $this->pair('sold'); $listed = $this->pair('listed');
        $res = $this->actingAs($u)->post('/admin/pairs/bulk-status', ['ids' => [$ok1->id, $ok2->id, $sold->id, $listed->id], 'to' => 'awaiting_inspection']);
        $res->assertSessionHas('status', fn ($s) => str_contains($s, '2 pair(s) moved') && str_contains($s, '2 could not be moved'));
        $res->assertSessionHasErrors();
        $this->assertSame(['awaiting_inspection', 'awaiting_inspection'], [$ok1->fresh()->status, $ok2->fresh()->status]);
        $this->assertSame('sold', $sold->fresh()->status);
        $this->assertSame('listed', $listed->fresh()->status);
        // write-off needs a note for every pair
        $x = $this->pair('received');
        $this->actingAs($u)->post('/admin/pairs/bulk-status', ['ids' => [$x->id], 'to' => 'unsellable'])->assertSessionHasErrors();
        $this->assertSame('received', $x->fresh()->status);
        $this->actingAs($u)->post('/admin/pairs/bulk-status', ['ids' => [$x->id], 'to' => 'unsellable', 'note' => 'mould damage'])->assertSessionHas('status');
        $this->assertSame('unsellable', $x->fresh()->status);
        // commercial statuses cannot be bulk-set
        foreach (['listed', 'reserved', 'sold', 'nonsense'] as $to) $this->actingAs($u)->post('/admin/pairs/bulk-status', ['ids' => [$ok1->id], 'to' => $to])->assertSessionHasErrors('to');
        $this->actingAs($u)->post('/admin/pairs/bulk-status', ['ids' => [], 'to' => 'sellable'])->assertSessionHasErrors('ids');
    }

    // ---------------- Receiving screens ----------------
    public function test_receiving_screens_filter_by_state_and_show_differences(): void
    {
        $u = $this->user('staff');
        $open = $this->lot('LOT-OPEN', [5]);
        $done = $this->counted($this->lot('LOT-DONE', [5], 'received'), [5]);
        $diff = $this->counted($this->lot('LOT-DIFF', [5], 'received'), [4]);
        $this->actingAs($u)->get('/admin/receiving')->assertOk()->assertSee('LOT-OPEN')->assertDontSee('LOT-DONE');
        $this->actingAs($u)->get('/admin/receiving?show=discrepancies')->assertSee('LOT-DIFF')->assertDontSee('LOT-OPEN')->assertDontSee('LOT-DONE');
        $this->actingAs($u)->get('/admin/receiving?show=all')->assertSee('LOT-OPEN')->assertSee('LOT-DONE')->assertSee('LOT-DIFF');
        $this->actingAs($u)->get("/admin/receiving/{$open->id}")->assertOk()->assertSee('Count the bales')->assertSee('Create pair records');
        $this->actingAs($u)->get("/admin/receiving/{$diff->id}")->assertOk()->assertSee('-1');
    }

    // ---------------- Permissions and cost privacy ----------------
    public function test_floor_staff_can_work_but_never_see_costs_and_customers_are_locked_out(): void
    {
        $p = $this->lot('LOT-PRIV', [4]); $this->counted($p, [4]);
        $pair = Pair::create(['sku' => 'ZP-PRIV-1', 'purchase_id' => $p->id, 'bale_id' => $p->bales[0]->id, 'status' => 'received', 'allocated_cost' => '77777.77']);
        foreach (['/admin/receiving', "/admin/receiving/{$p->id}", '/admin/sorting', '/admin/inspection'] as $path) {
            $this->get($path)->assertRedirect();
            $this->actingAs(User::factory()->create())->get($path)->assertForbidden();
            $page = $this->actingAs($this->user('staff'))->get($path)->assertOk();
            $page->assertDontSee('123,456.78')->assertDontSee('77,777.77')->assertDontSee('Landed cost');
            $this->actingAs($this->user('manager'))->get($path)->assertOk();
            auth()->logout();
        }
        $this->actingAs(User::factory()->create())->post('/admin/pairs/bulk-status', ['ids' => [$pair->id], 'to' => 'awaiting_inspection'])->assertForbidden();
        $this->assertSame('received', $pair->fresh()->status);
        $this->actingAs($this->user('staff'))->get("/admin/purchases/{$p->id}")->assertForbidden(); // the money page stays closed
    }

    public function test_a_received_bale_or_a_bale_with_pairs_cannot_be_deleted(): void
    {
        $p = $this->counted($this->lot('LOT-DEL', [3, 3]), [3, 3]); $b1 = $p->bales[0];
        Pair::create(['sku' => 'ZP-DEL-1', 'purchase_id' => $p->id, 'bale_id' => $b1->id, 'status' => 'received']);
        $this->actingAs($this->user('manager'))->delete("/admin/purchases/{$p->id}/bales/{$b1->id}")->assertStatus(422);
        $this->assertNotNull(Bale::find($b1->id));
    }
}
