<?php

namespace Tests\Feature\Procurement;

use App\Models\AllocationRun;
use App\Models\Bale;
use App\Models\Pair;
use App\Models\PairCostEntry;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AllocationService;
use App\Services\CostService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Stage 4: the cost ledger and the three allocation methods. */
class Stage4CostTest extends TestCase
{
    use RefreshDatabase;

    protected int $seq = 0;

    protected function user(string $role = 'manager'): User
    {
        $u = User::factory()->create(); $u->forceFill(['role' => $role, 'is_active' => true])->save();

        return $u;
    }

    protected function lot(string $landed = '100.00', string $number = 'L-4'): Purchase
    {
        $s = Supplier::firstOrCreate(['name' => 'Bale Brothers'], ['is_active' => true]);
        $p = Purchase::create(['lot_number' => $number.random_int(10, 99999), 'supplier_id' => $s->id, 'purchase_date' => now(), 'currency' => 'PKR', 'purchase_price' => $landed, 'purchase_price_pkr' => $landed, 'landed_cost_pkr' => $landed, 'status' => 'received', 'bales_expected' => 1, 'pairs_expected' => 0]);
        Bale::create(['purchase_id' => $p->id, 'code' => $p->lot_number.'-B01', 'pairs_expected' => 0, 'pairs_received' => 0, 'status' => 'received']);

        return $p->fresh();
    }

    protected function pairs(Purchase $lot, int $n, string $status = 'sellable', ?array $values = null): array
    {
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $out[] = Pair::create(['sku' => 'ZP-'.$lot->lot_number.'-'.sprintf('%04d', ++$this->seq), 'purchase_id' => $lot->id, 'bale_id' => $lot->bales()->value('id'), 'status' => $status, 'estimated_value' => $values[$i] ?? null]);
        }
        $lot->bales()->update(['pairs_received' => $lot->pairs()->count(), 'pairs_expected' => $lot->pairs()->count()]);

        return $out;
    }

    protected function svc(): AllocationService
    {
        return app(AllocationService::class);
    }

    protected function ledgerSum(Pair $p, ?string $kind = null): string
    {
        $q = PairCostEntry::where('pair_id', $p->id)->whereNull('voided_at');
        if ($kind) $q->where('kind', $kind);

        return Money::round($q->sum('amount'));
    }

    // ---------------- Equal ----------------
    public function test_equal_allocation_splits_to_the_paisa_and_records_the_run(): void
    {
        $lot = $this->lot('100.00'); $pairs = $this->pairs($lot, 3);
        $run = $this->svc()->apply($lot, 'equal', [], $this->user()->id);
        $this->assertSame(['33.34', '33.33', '33.33'], array_map(fn ($p) => $p->fresh()->allocated_cost, $pairs)); // the extra paisa goes to the first pair
        $this->assertSame('100.00', Money::add(...array_map(fn ($p) => $p->fresh()->allocated_cost, $pairs)));
        $this->assertSame(['equal', '100.00', '100.00', 3, false, '0.00'], [$run->method, $run->landed_cost, $run->total_allocated, $run->pairs_count, $run->excluded_unsellable, $run->moved_writeoff]);
        foreach ($pairs as $p) {
            $p->refresh();
            $this->assertSame($p->allocated_cost, $this->ledgerSum($p, 'acquisition')); // the cache equals the ledger
            $this->assertSame($p->allocated_cost, $p->cost_basis);
            $this->assertSame('0.00', $p->processing_cost);
        }
        $this->assertSame($run->id, $lot->fresh()->current_allocation_run_id);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'allocation_run']);
    }

    public function test_one_paisa_split_three_ways_gives_one_pair_one_paisa(): void
    {
        $lot = $this->lot('0.01'); $pairs = $this->pairs($lot, 3);
        $this->svc()->apply($lot, 'equal', [], null);
        $this->assertSame(['0.01', '0.00', '0.00'], array_map(fn ($p) => $p->fresh()->allocated_cost, $pairs));
    }

    public function test_a_free_lot_allocates_zero_and_still_counts_as_allocated(): void
    {
        $lot = $this->lot('0.00'); $pairs = $this->pairs($lot, 2);
        $this->svc()->apply($lot, 'equal', [], null);
        $this->assertSame(['0.00', '0.00'], array_map(fn ($p) => $p->fresh()->allocated_cost, $pairs));
        $this->assertCount(0, $this->svc()->pairsWithoutAllocation($lot));
    }

    // ---------------- Weighted ----------------
    public function test_weighted_allocation_follows_estimated_resale_value(): void
    {
        $lot = $this->lot('1000.00'); $pairs = $this->pairs($lot, 3, 'sellable', ['300.00', '500.00', '1100.00']);
        $this->svc()->apply($lot, 'weighted', [], null);
        $this->assertSame(['157.89', '263.16', '578.95'], array_map(fn ($p) => $p->fresh()->allocated_cost, $pairs));
        $this->assertSame('1000.00', Money::add(...array_map(fn ($p) => $p->fresh()->allocated_cost, $pairs)));
    }

    public function test_weighted_allocation_refuses_pairs_without_an_estimate_and_saves_nothing(): void
    {
        $lot = $this->lot('1000.00'); $pairs = $this->pairs($lot, 3, 'sellable', ['300.00', null, '0.00']);
        try { $this->svc()->apply($lot, 'weighted', [], null); $this->fail('should refuse'); } catch (ValidationException $e) {
            $this->assertStringContainsString($pairs[1]->sku, $e->errors()['method'][0]);
            $this->assertStringContainsString($pairs[2]->sku, $e->errors()['method'][0]);
        }
        $this->assertSame(0, PairCostEntry::count());
        $this->assertSame(0, AllocationRun::count());
        $this->assertNull($lot->fresh()->current_allocation_run_id);
    }

    // ---------------- Manual ----------------
    public function test_manual_allocation_must_add_up_exactly(): void
    {
        $lot = $this->lot('500.00'); [$a, $b, $c] = $this->pairs($lot, 3);
        $ok = [$a->id => '200.10', $b->id => '99.90', $c->id => '200.00'];
        $this->svc()->apply($lot, 'manual', ['amounts' => $ok], null);
        $this->assertSame(['200.10', '99.90', '200.00'], [$a->fresh()->allocated_cost, $b->fresh()->allocated_cost, $c->fresh()->allocated_cost]);

        $lot2 = $this->lot('500.00'); [$x, $y] = $this->pairs($lot2, 2);
        foreach ([[$x->id => '250.00', $y->id => '249.99'], [$x->id => '250.01', $y->id => '250.00']] as $bad) {
            try { $this->svc()->apply($lot2, 'manual', ['amounts' => $bad], null); $this->fail('mismatch accepted'); } catch (ValidationException $e) { $this->assertStringContainsString('must match exactly', $e->errors()['amounts'][0]); }
        }
        try { $this->svc()->apply($lot2, 'manual', ['amounts' => [$x->id => '500.00']], null); $this->fail('missing pair'); } catch (ValidationException $e) { $this->assertStringContainsString($y->sku, $e->errors()['amounts'][0]); }
        foreach (['abc', '-5', '1.234', ''] as $bad) {
            try { $this->svc()->apply($lot2, 'manual', ['amounts' => [$x->id => $bad, $y->id => '500.00']], null); $this->fail("accepted '$bad'"); } catch (ValidationException) {}
        }
        try { $this->svc()->apply($lot2, 'manual', ['amounts' => [$x->id => '250.00', $y->id => '250.00', 99999 => '1.00']], null); $this->fail('foreign pair'); } catch (ValidationException) {}
        $this->assertSame(0, PairCostEntry::where('pair_id', $x->id)->count());
        $this->assertSame('250.00', $this->svc()->plan($lot2, 'manual', ['amounts' => [$x->id => '250.00', $y->id => '250.00']])['rows'][0]['amount']);
    }

    // ---------------- Who shares the cost ----------------
    public function test_rejected_pairs_are_not_allocated_any_cost(): void
    {
        $lot = $this->lot('90.00'); $good = $this->pairs($lot, 3); [$rejected] = $this->pairs($lot, 1, 'rejected');
        $this->svc()->apply($lot, 'equal', [], null);
        foreach ($good as $p) $this->assertSame('30.00', $p->fresh()->allocated_cost);
        $this->assertSame('0.00', $rejected->fresh()->allocated_cost);
        $this->assertSame(0, PairCostEntry::where('pair_id', $rejected->id)->count());
        $plan = $this->svc()->plan($lot, 'equal');
        $this->assertSame([$rejected->id], $plan['excluded']->pluck('id')->all());
    }

    public function test_unsellable_pairs_keep_their_own_share_so_the_loss_stays_visible(): void
    {
        $lot = $this->lot('400.00'); $sellable = $this->pairs($lot, 3); [$bad] = $this->pairs($lot, 1, 'unsellable');
        $this->svc()->apply($lot, 'equal', [], null);
        foreach ($sellable as $p) $this->assertSame('100.00', $p->fresh()->allocated_cost); // NOT inflated by the write-off
        $this->assertSame('100.00', $bad->fresh()->allocated_cost);
        $sum = app(CostService::class)->lotSummary($lot->fresh());
        $this->assertSame(['pairs' => 1, 'allocated' => '100.00', 'processing' => '0.00', 'basis' => '100.00'], $sum['groups']['written_off']);
        $this->assertSame('300.00', $sum['groups']['on_sale']['allocated']);
        $this->assertSame('0.00', $sum['unallocated']);
    }

    public function test_leaving_unsellable_pairs_out_is_explicit_and_records_what_was_moved(): void
    {
        $lot = $this->lot('400.00'); $sellable = $this->pairs($lot, 3); [$bad] = $this->pairs($lot, 1, 'unsellable');
        $run = $this->svc()->apply($lot, 'equal', ['exclude_unsellable' => true], null);
        $this->assertSame(['133.34', '133.33', '133.33'], array_map(fn ($p) => $p->fresh()->allocated_cost, $sellable)); // the extra paisa goes to the first pair
        $this->assertSame('400.00', Money::add(...array_map(fn ($p) => $p->fresh()->allocated_cost, $sellable)));
        $this->assertSame('0.00', $bad->fresh()->allocated_cost);
        $this->assertTrue($run->excluded_unsellable);
        $this->assertSame('100.00', $run->moved_writeoff); // what the unsellable pair would have carried
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'allocation_run', 'description' => $lot->lot_number.' run #'.$run->id.' (equal): Rs. 400.00 over 3 pair(s); unsellable pairs left out, Rs. 100.00 moved onto the others']);
    }

    public function test_counted_pairs_without_records_block_the_allocation_unless_confirmed(): void
    {
        $lot = $this->lot('100.00'); $this->pairs($lot, 3);
        $lot->bales()->update(['pairs_received' => 5]); // 5 counted, 3 registered
        $this->assertSame(2, $this->svc()->unregistered($lot));
        try { $this->svc()->apply($lot, 'equal', [], null); $this->fail('should block'); } catch (ValidationException $e) { $this->assertArrayHasKey('partial', $e->errors()); }
        $this->assertSame(0, AllocationRun::count());
        $this->svc()->apply($lot, 'equal', ['confirm_partial' => true], null);
        $this->assertSame(1, AllocationRun::count());
    }

    public function test_a_lot_without_accepted_pairs_cannot_be_allocated(): void
    {
        $lot = $this->lot('100.00'); $this->pairs($lot, 2, 'rejected');
        $this->expectException(ValidationException::class);
        $this->svc()->apply($lot, 'equal', [], null);
    }

    // ---------------- Re-running keeps history ----------------
    public function test_running_again_replaces_the_allocation_but_keeps_the_old_one_visible(): void
    {
        $lot = $this->lot('100.00'); $pairs = $this->pairs($lot, 2, 'sellable', ['100.00', '300.00']);
        $first = $this->svc()->apply($lot, 'equal', [], null);
        $second = $this->svc()->apply($lot, 'weighted', [], null);
        $this->assertSame(['25.00', '75.00'], array_map(fn ($p) => $p->fresh()->allocated_cost, $pairs));
        $this->assertSame($second->id, $lot->fresh()->current_allocation_run_id);
        $this->assertNotNull($first->fresh()->superseded_at);
        $this->assertSame($second->id, $first->fresh()->superseded_by);
        $this->assertNull($second->fresh()->superseded_at);
        // the first run's lines still exist, voided, with the reason
        $old = PairCostEntry::where('allocation_run_id', $first->id)->get();
        $this->assertCount(2, $old);
        foreach ($old as $e) { $this->assertNotNull($e->voided_at); $this->assertStringContainsString('Superseded by allocation run #'.$second->id, $e->voided_reason); }
        // the active ledger adds up to the landed cost, and only the second run is active
        $this->assertSame('100.00', Money::round(PairCostEntry::whereNull('voided_at')->sum('amount')));
        $this->assertSame(2, PairCostEntry::whereNull('voided_at')->where('allocation_run_id', $second->id)->count());
        $this->assertSame(2, AllocationRun::count());
    }

    public function test_a_preview_changes_nothing(): void
    {
        $lot = $this->lot('100.00'); $this->pairs($lot, 3);
        $manager = $this->user();
        $res = $this->actingAs($manager)->post("/admin/allocation/{$lot->id}/preview", ['method' => 'equal'])->assertOk();
        $res->assertSee('not saved yet')->assertSee('33.34')->assertSee('adds up exactly');
        $this->assertSame(0, PairCostEntry::count());
        $this->assertSame(0, AllocationRun::count());
        $this->assertNull($lot->fresh()->current_allocation_run_id);
        $this->actingAs($manager)->post("/admin/allocation/{$lot->id}", ['method' => 'equal'])->assertSessionHasNoErrors();
        $this->assertSame(1, AllocationRun::count());
    }

    // ---------------- Locking ----------------
    public function test_costs_freeze_when_a_pair_is_reserved_or_sold(): void
    {
        foreach (['reserved', 'sold'] as $status) {
            $lot = $this->lot('100.00'); [$a, $b] = $this->pairs($lot, 2);
            $this->svc()->apply($lot, 'equal', [], null);
            $this->assertFalse($this->svc()->isLocked($lot));
            $a->update(['status' => $status]);
            $this->assertTrue($this->svc()->isLocked($lot));
            try { $this->svc()->apply($lot, 'manual', ['amounts' => [$a->id => '99.00', $b->id => '1.00']], null); $this->fail('allocation changed after '.$status); } catch (ValidationException $e) { $this->assertStringContainsString('frozen', $e->errors()['method'][0]); }
            $this->assertSame('50.00', $a->fresh()->allocated_cost);
        }
        $lot = $this->lot('100.00'); [$x] = $this->pairs($lot, 1);
        $this->svc()->apply($lot, 'equal', [], null);
        $x->update(['cost_locked_at' => now()]); // locked by a sale record even if the status moved on
        $this->assertTrue($this->svc()->isLocked($lot));
    }

    public function test_changing_the_lot_cost_after_allocation_marks_it_stale_or_is_refused_when_frozen(): void
    {
        $m = $this->user(); $s = Supplier::first() ?? Supplier::create(['name' => 'S']);
        $payload = ['lot_number' => 'L-STALE', 'supplier_id' => $s->id, 'purchase_date' => now()->subDay()->toDateString(), 'currency' => 'PKR', 'exchange_rate' => '1', 'purchase_price' => '1000', 'transport_cost' => '0', 'customs_cost' => '0', 'other_cost' => '0', 'bales_expected' => 1, 'pairs_expected' => 2];
        $this->actingAs($m)->post('/admin/purchases', $payload)->assertSessionHasNoErrors();
        $lot = Purchase::where('lot_number', 'L-STALE')->firstOrFail();
        [$a, $b] = $this->pairs($lot, 2);
        $this->svc()->apply($lot, 'equal', [], null);
        $this->assertFalse($lot->fresh()->allocation_stale);
        $this->actingAs($m)->put('/admin/purchases/'.$lot->id, array_merge($payload, ['purchase_price' => '1200']))->assertSessionHasNoErrors();
        $this->assertTrue($lot->fresh()->allocation_stale);
        $this->actingAs($m)->get('/admin/allocation?show=stale')->assertSee('L-STALE')->assertSee('re-allocate');
        $this->svc()->apply($lot->fresh(), 'equal', [], null);
        $this->assertFalse($lot->fresh()->allocation_stale);
        $this->assertSame('1200.00', Money::add($a->fresh()->allocated_cost, $b->fresh()->allocated_cost));
        // a change that does not touch the cost never marks it stale
        $this->actingAs($m)->put('/admin/purchases/'.$lot->id, array_merge($payload, ['purchase_price' => '1200', 'notes' => 'checked']))->assertSessionHasNoErrors();
        $this->assertFalse($lot->fresh()->allocation_stale);
        // once frozen the lot cost cannot change at all
        $a->update(['status' => 'sold']);
        $this->actingAs($m)->put('/admin/purchases/'.$lot->id, array_merge($payload, ['purchase_price' => '5000']))->assertSessionHasErrors('purchase_price');
        $this->assertSame('1200.00', $lot->fresh()->purchase_price_pkr);
    }

    // ---------------- Processing costs and the ledger ----------------
    public function test_cleaning_and_repair_costs_add_to_the_cost_basis(): void
    {
        $lot = $this->lot('100.00'); [$a, $b] = $this->pairs($lot, 2);
        $this->svc()->apply($lot, 'equal', [], null);
        $cost = app(CostService::class);
        $cost->addCost($a, 'cleaning', '45.50', 'deep clean and deodorise', null);
        $cost->addCost($a, 'repair', '120', 'new insole', null);
        $cost->addCost($a, 'other', '10.25', null, null);
        $a->refresh();
        $this->assertSame(['50.00', '175.75', '225.75'], [$a->allocated_cost, $a->processing_cost, $a->cost_basis]);
        $this->assertSame('50.00', $b->fresh()->cost_basis); // other pairs untouched
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'pair_cost']);
        $this->assertSame($a->processing_cost, Money::add($this->ledgerSum($a, 'cleaning'), $this->ledgerSum($a, 'repair'), $this->ledgerSum($a, 'other')));
    }

    public function test_cost_entries_are_validated(): void
    {
        $lot = $this->lot('100.00'); [$a] = $this->pairs($lot, 1);
        $cost = app(CostService::class); $check = fn (callable $f) => $this->assertThrows($f, ValidationException::class);
        $check(fn () => $cost->addCost($a, 'bribes', '5', null, null));
        $check(fn () => $cost->addCost($a, 'cleaning', 'abc', null, null));
        $check(fn () => $cost->addCost($a, 'cleaning', '0', null, null));
        $check(fn () => $cost->addCost($a, 'cleaning', '99999999999', null, null));
        $check(fn () => $cost->addCost($a, 'cleaning', '-5', null, null));          // negative needs a reason
        $check(fn () => $cost->addCost($a, 'cleaning', '-5', 'x', null));            // too short
        $this->assertSame(0, PairCostEntry::count());
        $cost->addCost($a, 'cleaning', '20', null, null);
        $check(fn () => $cost->addCost($a, 'cleaning', '-50', 'entered twice by mistake', null)); // would go below zero
        $this->assertSame('20.00', $a->fresh()->cost_basis);
        $cost->addCost($a, 'cleaning', '-5.50', 'entered Rs 5.50 too much', null);
        $this->assertSame('14.50', $a->fresh()->cost_basis);
    }

    public function test_voiding_keeps_the_line_visible_and_recomputes_the_totals(): void
    {
        $lot = $this->lot('100.00'); [$a] = $this->pairs($lot, 1);
        $this->svc()->apply($lot, 'equal', [], null);
        $cost = app(CostService::class);
        $e1 = $cost->addCost($a, 'repair', '300', null, null); $e2 = $cost->addCost($a, 'cleaning', '50', null, null);
        $this->assertSame('450.00', $a->fresh()->cost_basis);
        $this->assertThrows(fn () => $cost->voidEntry($e1, 'no', null), ValidationException::class); // reason too short
        $cost->voidEntry($e1, 'repair was not carried out', null);
        $this->assertSame('150.00', $a->fresh()->cost_basis);
        $this->assertNotNull($e1->fresh()->voided_at);
        $this->assertSame('repair was not carried out', $e1->fresh()->voided_reason);
        $this->assertSame(3, PairCostEntry::where('pair_id', $a->id)->count()); // nothing deleted
        $this->assertThrows(fn () => $cost->voidEntry($e1, 'void again please', null), ValidationException::class);
        $alloc = PairCostEntry::where('allocation_run_id', '!=', null)->first();
        $this->assertThrows(fn () => $cost->voidEntry($alloc, 'trying to edit the split', null), ValidationException::class); // only a re-run replaces these
    }

    public function test_after_a_sale_cost_changes_are_flagged_reasoned_corrections_and_history_is_untouched(): void
    {
        $lot = $this->lot('100.00'); [$a] = $this->pairs($lot, 1);
        $this->svc()->apply($lot, 'equal', [], null);
        $cost = app(CostService::class);
        $before = PairCostEntry::where('pair_id', $a->id)->get()->map->only(['id', 'kind', 'amount', 'voided_at'])->all();
        $a->update(['status' => 'sold', 'cost_locked_at' => now()]);
        $this->assertThrows(fn () => $cost->addCost($a, 'repair', '10', null, null), ValidationException::class); // reason required
        $entry = $cost->addCost($a, 'repair', '10', 'customer returned it with a damaged sole, repaired before resale', null);
        $this->assertTrue($entry->post_sale);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'pair_cost_post_sale']);
        $this->assertThrows(fn () => $cost->voidEntry($entry, 'undo that correction', null), ValidationException::class); // not voidable once locked
        $this->assertSame($before, PairCostEntry::where('pair_id', $a->id)->where('post_sale', false)->get()->map->only(['id', 'kind', 'amount', 'voided_at'])->all()); // original lines unchanged
        $this->assertSame('110.00', $a->fresh()->cost_basis);
        $this->actingAs($this->user())->get("/admin/pairs/{$a->id}")->assertOk()->assertSee('post-sale');
    }

    // ---------------- Properties over many random cases ----------------
    public function test_allocations_always_add_up_exactly_across_many_random_lots(): void
    {
        mt_srand(20261211);
        for ($case = 0; $case < 60; $case++) {
            $landed = sprintf('%d.%02d', mt_rand(0, 900000), mt_rand(0, 99));
            $n = mt_rand(1, 40);
            $lot = $this->lot($landed, 'RND'.$case);
            $vals = array_map(fn () => sprintf('%d.%02d', mt_rand(1, 20000), mt_rand(0, 99)), range(1, $n));
            $pairs = $this->pairs($lot, $n, 'sellable', $vals);
            $method = $case % 2 ? 'weighted' : 'equal';
            $this->svc()->apply($lot, $method, [], null);
            $shares = array_map(fn ($p) => $p->fresh()->allocated_cost, $pairs);
            $this->assertSame(Money::round($landed), Money::add(...$shares), "case $case ($method, $n pairs, landed $landed)");
            foreach ($shares as $s) $this->assertGreaterThanOrEqual(0, (float) $s);
            if ($method === 'equal') $this->assertLessThanOrEqual(0.0100001, (float) max($shares) - (float) min($shares));
            // the cached cost equals the ledger for every pair
            foreach ($pairs as $p) $this->assertSame($p->fresh()->cost_basis, Money::add($this->ledgerSum($p)));
        }
    }

    public function test_a_thousand_pair_lot_allocates_exactly(): void
    {
        $lot = $this->lot('987654.32'); mt_srand(7);
        $vals = array_map(fn () => sprintf('%d.%02d', mt_rand(1, 9000), mt_rand(0, 99)), range(1, 1000));
        $pairs = $this->pairs($lot, 1000, 'sellable', $vals);
        $this->svc()->apply($lot, 'weighted', [], null);
        $this->assertSame('987654.32', Money::round(Pair::where('purchase_id', $lot->id)->sum('allocated_cost')));
        $this->assertSame('987654.32', Money::round(PairCostEntry::whereNull('voided_at')->sum('amount')));
        $this->assertSame(1000, PairCostEntry::count());
    }

    public function test_the_lot_cost_map_accounts_for_every_rupee(): void
    {
        $lot = $this->lot('1000.00');
        $pairs = $this->pairs($lot, 9, 'sellable');
        $this->svc()->apply($lot, 'equal', [], null); // 9 accepted pairs
        // afterwards the pairs move on, as they would in real life
        foreach (array_slice($pairs, 0, 2) as $p) $p->update(['status' => 'sold', 'cost_locked_at' => now()]);
        foreach (array_slice($pairs, 2, 3) as $p) $p->update(['status' => 'listed']);
        foreach (array_slice($pairs, 5, 2) as $p) $p->update(['status' => 'awaiting_inspection']);
        $pairs[7]->update(['status' => 'unsellable']);
        $pairs[8]->update(['status' => 'rejected']);       // rejected AFTER the split: its share is still on it and shows up
        $sum = app(CostService::class)->lotSummary($lot->fresh());
        $share = Money::allocate('1000.00', array_fill(0, 9, 1)); // 111.12, then 111.11 x 8
        $this->assertSame([2, 3, 2, 1, 1], [$sum['groups']['sold']['pairs'], $sum['groups']['on_sale']['pairs'], $sum['groups']['in_process']['pairs'], $sum['groups']['written_off']['pairs'], $sum['groups']['rejected']['pairs']]);
        $this->assertSame(Money::add($share[0], $share[1]), $sum['groups']['sold']['allocated']);
        $this->assertSame(Money::add($share[7]), $sum['groups']['written_off']['allocated']);
        $this->assertSame('1000.00', $sum['allocated_total']); // every rupee is somewhere
        $this->assertSame('0.00', $sum['unallocated']);
        $parts = array_map(fn ($g) => $g['allocated'], $sum['groups']);
        $this->assertSame('1000.00', Money::add(...array_values($parts)));
    }

    // ---------------- Screens and permissions ----------------
    public function test_allocation_screens_render_and_are_closed_to_everyone_without_the_procurement_permission(): void
    {
        $lot = $this->lot('100.00'); [$a] = $this->pairs($lot, 2);
        $this->svc()->apply($lot, 'equal', [], null);
        $manager = $this->user();
        $this->actingAs($manager)->get('/admin/allocation')->assertOk()->assertSee($lot->lot_number);
        $this->actingAs($manager)->get("/admin/allocation/{$lot->id}")->assertOk()->assertSee('Where the lot')->assertSee('Allocation history')->assertSee('Run #');
        $this->actingAs($manager)->get("/admin/pairs/{$a->id}")->assertOk()->assertSee('Ledger')->assertSee('Equal allocation');
        $writes = ['post' => ["/admin/allocation/{$lot->id}/preview", "/admin/allocation/{$lot->id}", "/admin/pairs/{$a->id}/costs"]];
        foreach (['staff', 'customer'] as $who) {
            $u = $who === 'staff' ? $this->user('staff') : User::factory()->create();
            foreach (['/admin/allocation', "/admin/allocation/{$lot->id}"] as $url) $this->actingAs($u)->get($url)->assertForbidden();
            foreach ($writes['post'] as $url) $this->actingAs($u)->post($url, ['method' => 'equal', 'kind' => 'cleaning', 'amount' => '5'])->assertForbidden();
        }
        auth()->logout();
        $this->get('/admin/allocation')->assertRedirect();
        $this->assertSame(1, AllocationRun::count());
        $this->assertSame('0.00', $a->fresh()->processing_cost);
    }

    public function test_cost_entry_endpoints_validate_and_protect_other_pairs_lines(): void
    {
        $lot = $this->lot('100.00'); [$a, $b] = $this->pairs($lot, 2); $m = $this->user();
        $this->actingAs($m)->post("/admin/pairs/{$a->id}/costs", ['kind' => 'cleaning', 'amount' => '1,250.50', 'reason' => 'professional clean'])->assertSessionHasNoErrors();
        $this->assertSame('1250.50', $a->fresh()->processing_cost);
        $this->actingAs($m)->post("/admin/pairs/{$a->id}/costs", ['kind' => 'cleaning', 'amount' => '12.345'])->assertSessionHasErrors('amount');
        $this->actingAs($m)->post("/admin/pairs/{$a->id}/costs", ['kind' => 'magic', 'amount' => '5'])->assertSessionHasErrors('kind');
        $entry = PairCostEntry::where('pair_id', $a->id)->firstOrFail();
        $this->actingAs($m)->post("/admin/pairs/{$b->id}/costs/{$entry->id}/void", ['reason' => 'void through another pair'])->assertNotFound();
        $this->actingAs($m)->post("/admin/pairs/{$a->id}/costs/{$entry->id}/void", ['reason' => 'entered by mistake'])->assertSessionHasNoErrors();
        $this->assertSame('0.00', $a->fresh()->processing_cost);
    }
}
