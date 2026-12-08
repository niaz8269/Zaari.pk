<?php

namespace Tests\Feature\Procurement;

use App\Models\Bale;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

/** Stage 1: exact money, suppliers, purchases (bulk lots), bales, documents, permissions. */
class Stage1PurchasesTest extends TestCase
{
    use RefreshDatabase;

    protected function user(string $role): User
    {
        $u = User::factory()->create(); $u->forceFill(['role' => $role, 'is_active' => true])->save();

        return $u;
    }

    protected function supplier(string $name = 'Bale Brothers UK', bool $active = true): Supplier
    {
        return Supplier::create(['name' => $name, 'country' => 'United Kingdom', 'is_active' => $active]);
    }

    protected function payload(Supplier $s, array $over = []): array
    {
        return array_merge([
            'lot_number' => 'L2612-01', 'supplier_id' => $s->id, 'purchase_date' => now()->subDays(3)->toDateString(),
            'currency' => 'USD', 'exchange_rate' => '278.4567', 'purchase_price' => '1234.56',
            'transport_cost' => '5000', 'customs_cost' => '12000.50', 'other_cost' => '750.25',
            'bales_expected' => 3, 'pairs_expected' => 10, 'amount_paid_pkr' => '0',
        ], $over);
    }

    // ---------------- Money ----------------
    public function test_money_arithmetic_is_exact_and_rounds_half_away_from_zero(): void
    {
        $this->assertSame('343771.50', Money::mul('1234.56', '278.4567')); // 343,771.503552 by hand
        $this->assertSame('0.30', Money::add('0.1', '0.2'));                // the classic float failure
        $this->assertSame('2.68', Money::round('2.675'));
        $this->assertSame('-2.68', Money::round('-2.675'));
        $this->assertSame('0.00', Money::round('0.004'));
        $this->assertSame('1234.50', Money::sub('2000', '765.5'));
        $this->assertSame(123450, Money::toPaisa('1234.50'));
        $this->assertSame('1,234.50', Money::format('1234.5', false));
        $this->assertSame('Rs. 1,234.50', Money::format('1,234.5'));
        $this->assertTrue(Money::isZero('0.000'));
        $this->assertSame(1, Money::cmp('0.01', '0.00'));
    }

    public function test_money_rejects_garbage_instead_of_guessing(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::dec('12abc');
    }

    public function test_allocation_always_adds_up_to_the_paisa(): void
    {
        foreach (['100.00' => 3, '98765.43' => 7, '0.01' => 4, '1000000.07' => 13] as $total => $n) {
            $shares = Money::allocate($total, array_fill(0, $n, 1));
            $sum = '0'; foreach ($shares as $s) $sum = bcadd($sum, $s, 2);
            $this->assertSame(Money::round($total), $sum, "equal split of $total into $n");
            $this->assertLessThanOrEqual(0.01 + 1e-9, max($shares) - min($shares), 'shares differ by at most one paisa');
        }
        $weighted = Money::allocate('1000.00', ['a' => 3, 'b' => 5, 'c' => 11]);
        $this->assertSame(['a' => '157.89', 'b' => '263.16', 'c' => '578.95'], $weighted);
        $this->assertSame('1000.00', bcadd(bcadd($weighted['a'], $weighted['b'], 2), $weighted['c'], 2));
        $this->assertSame(['x' => '0.00', 'y' => '50.00'], Money::allocate('50', ['x' => 0, 'y' => 1])); // zero weight gets nothing
    }

    // ---------------- Purchases ----------------
    public function test_purchase_landed_cost_is_calculated_exactly_and_bales_are_created(): void
    {
        $s = $this->supplier();
        $this->actingAs($this->user('manager'))->post('/admin/purchases', $this->payload($s))->assertSessionHasNoErrors()->assertRedirect();
        $p = Purchase::firstOrFail();
        $this->assertSame('343771.50', $p->purchase_price_pkr);
        $this->assertSame('361522.25', $p->landed_cost_pkr); // 343,771.50 + 5,000 + 12,000.50 + 750.25
        $this->assertSame('unpaid', $p->payment_status);
        $bales = $p->bales;
        $this->assertSame(['L2612-01-B01', 'L2612-01-B02', 'L2612-01-B03'], $bales->pluck('code')->all());
        $this->assertSame([4, 3, 3], $bales->pluck('pairs_expected')->all()); // 10 pairs spread over 3 bales
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'purchase_created']);
    }

    public function test_local_currency_purchases_ignore_any_exchange_rate_sent(): void
    {
        $s = $this->supplier();
        $this->actingAs($this->user('manager'))->post('/admin/purchases', $this->payload($s, ['currency' => 'PKR', 'exchange_rate' => '99', 'purchase_price' => '250000', 'transport_cost' => '0', 'customs_cost' => '0', 'other_cost' => '0']))->assertSessionHasNoErrors();
        $p = Purchase::firstOrFail();
        $this->assertSame('1.000000', $p->exchange_rate);
        $this->assertSame('250000.00', $p->landed_cost_pkr);
    }

    public function test_a_supplier_credit_can_be_entered_as_a_negative_other_cost_but_not_below_zero_total(): void
    {
        $s = $this->supplier(); $m = $this->user('manager');
        $this->actingAs($m)->post('/admin/purchases', $this->payload($s, ['currency' => 'PKR', 'purchase_price' => '1000', 'transport_cost' => '0', 'customs_cost' => '0', 'other_cost' => '-200.50']))->assertSessionHasNoErrors();
        $this->assertSame('799.50', Purchase::firstOrFail()->landed_cost_pkr);
        $this->actingAs($m)->post('/admin/purchases', $this->payload($s, ['lot_number' => 'L-NEG', 'currency' => 'PKR', 'purchase_price' => '100', 'transport_cost' => '0', 'customs_cost' => '0', 'other_cost' => '-500']))->assertSessionHasErrors('other_cost');
        $this->assertSame(1, Purchase::count());
    }

    public function test_purchase_validation_rejects_bad_input_with_no_record_created(): void
    {
        $s = $this->supplier(); $m = $this->user('manager');
        $bad = [
            ['lot_number' => ''], ['lot_number' => 'has space'], ['supplier_id' => 9999], ['purchase_date' => now()->addDay()->toDateString()],
            ['purchase_price' => '-5'], ['purchase_price' => '12.345'], ['purchase_price' => 'abc'], ['exchange_rate' => '0'], ['currency' => 'XXX'],
            ['transport_cost' => '-1'], ['bales_expected' => -1], ['bales_expected' => 9999],
        ];
        foreach ($bad as $over) $this->actingAs($m)->post('/admin/purchases', $this->payload($s, $over))->assertSessionHasErrors();
        $this->assertSame(0, Purchase::count());
        $this->actingAs($m)->post('/admin/purchases', $this->payload($s))->assertSessionHasNoErrors();
        $this->actingAs($m)->post('/admin/purchases', $this->payload($s))->assertSessionHasErrors('lot_number'); // duplicate
        $this->assertSame(1, Purchase::count());
    }

    public function test_numbers_with_thousands_separators_are_accepted(): void
    {
        $s = $this->supplier();
        $this->actingAs($this->user('manager'))->post('/admin/purchases', $this->payload($s, ['currency' => 'PKR', 'purchase_price' => '1,250,000.50', 'transport_cost' => '0', 'customs_cost' => '0', 'other_cost' => '0']))->assertSessionHasNoErrors();
        $this->assertSame('1250000.50', Purchase::firstOrFail()->landed_cost_pkr);
    }

    public function test_editing_a_purchase_recalculates_everything_and_is_logged(): void
    {
        $s = $this->supplier(); $m = $this->user('manager');
        $this->actingAs($m)->post('/admin/purchases', $this->payload($s));
        $p = Purchase::firstOrFail();
        $this->actingAs($m)->put('/admin/purchases/'.$p->id, $this->payload($s, ['purchase_price' => '1000.00', 'exchange_rate' => '280', 'transport_cost' => '1000', 'customs_cost' => '0', 'other_cost' => '0']))->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame('280000.00', $p->purchase_price_pkr);
        $this->assertSame('281000.00', $p->landed_cost_pkr);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'purchase_updated']);
    }

    public function test_payment_status_follows_the_amounts_and_overpayment_is_refused(): void
    {
        $s = $this->supplier(); $m = $this->user('manager');
        $this->actingAs($m)->post('/admin/purchases', $this->payload($s, ['currency' => 'PKR', 'purchase_price' => '1000', 'transport_cost' => '0', 'customs_cost' => '0', 'other_cost' => '0']));
        $p = Purchase::firstOrFail();
        $this->assertSame('unpaid', $p->payment_status);
        $this->actingAs($m)->post("/admin/purchases/{$p->id}/payment", ['amount_paid_pkr' => '400.25', 'note' => 'bank ref 1'])->assertSessionHasNoErrors();
        $this->assertSame(['partial', '400.25', '599.75'], [$p->fresh()->payment_status, $p->fresh()->amount_paid_pkr, $p->fresh()->balance_due_pkr]);
        $this->actingAs($m)->post("/admin/purchases/{$p->id}/payment", ['amount_paid_pkr' => '1000.01'])->assertSessionHasErrors('amount_paid_pkr');
        $this->assertSame('400.25', $p->fresh()->amount_paid_pkr);
        $this->actingAs($m)->post("/admin/purchases/{$p->id}/payment", ['amount_paid_pkr' => '1000'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $p->fresh()->payment_status);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'purchase_payment']);
    }

    public function test_lot_status_moves_only_along_allowed_steps(): void
    {
        $s = $this->supplier(); $m = $this->user('manager');
        $this->actingAs($m)->post('/admin/purchases', $this->payload($s));
        $p = Purchase::firstOrFail();
        $this->actingAs($m)->from('/x')->post("/admin/purchases/{$p->id}/status", ['status' => 'closed'])->assertSessionHasErrors('status'); // not received yet
        $this->actingAs($m)->post("/admin/purchases/{$p->id}/status", ['status' => 'in_transit'])->assertSessionHasNoErrors();
        $this->assertSame('in_transit', $p->fresh()->status);
        $this->actingAs($m)->from('/x')->post("/admin/purchases/{$p->id}/status", ['status' => 'received'])->assertSessionHasErrors('status'); // only the receiving step does this
        $this->actingAs($m)->post("/admin/purchases/{$p->id}/status", ['status' => 'cancelled'])->assertSessionHasNoErrors();
        $this->actingAs($m)->from('/x')->post("/admin/purchases/{$p->id}/status", ['status' => 'in_transit'])->assertSessionHasErrors('status'); // cancelled is final
    }

    // ---------------- Bales ----------------
    public function test_bales_can_be_added_edited_and_deleted_until_received(): void
    {
        $s = $this->supplier(); $m = $this->user('manager');
        $this->actingAs($m)->post('/admin/purchases', $this->payload($s, ['bales_expected' => 1, 'pairs_expected' => 50]));
        $p = Purchase::firstOrFail();
        $this->actingAs($m)->post("/admin/purchases/{$p->id}/bales", ['pairs_expected' => 80, 'weight_kg' => '45.5'])->assertSessionHasNoErrors();
        $this->assertSame(2, $p->bales()->count());
        $this->assertSame(2, $p->fresh()->bales_expected);
        $second = $p->bales()->orderBy('id')->get()[1];
        $this->assertSame('L2612-01-B02', $second->code);
        $this->actingAs($m)->put("/admin/purchases/{$p->id}/bales/{$second->id}", ['pairs_expected' => 90, 'weight_kg' => '46'])->assertSessionHasNoErrors();
        $this->assertSame(90, $second->fresh()->pairs_expected);
        $this->actingAs($m)->delete("/admin/purchases/{$p->id}/bales/{$second->id}")->assertSessionHasNoErrors();
        $this->assertSame(1, $p->bales()->count());
        $first = $p->bales()->first(); $first->update(['pairs_received' => 48]);
        $this->actingAs($m)->delete("/admin/purchases/{$p->id}/bales/{$first->id}")->assertStatus(422); // already counted
        $this->assertSame(1, Bale::count());
        // a bale belonging to another purchase cannot be touched through this one
        $other = Purchase::create(['lot_number' => 'OTHER', 'supplier_id' => $s->id, 'purchase_date' => now(), 'currency' => 'PKR']);
        $this->actingAs($m)->put("/admin/purchases/{$other->id}/bales/{$first->id}", ['pairs_expected' => 1])->assertNotFound();
    }

    // ---------------- Documents ----------------
    public function test_supplier_documents_are_stored_privately_and_only_procurement_staff_can_fetch_them(): void
    {
        Storage::fake('local');
        $s = $this->supplier(); $m = $this->user('manager');
        $this->actingAs($m)->post('/admin/purchases', $this->payload($s));
        $p = Purchase::firstOrFail();
        $this->actingAs($m)->post("/admin/purchases/{$p->id}/documents", ['type' => 'invoice', 'file' => UploadedFile::fake()->create('invoice.pdf', 120, 'application/pdf')])->assertSessionHasNoErrors();
        $doc = $p->documents()->firstOrFail();
        Storage::disk('local')->assertExists($doc->path);
        $this->assertStringStartsWith('purchase-documents/'.$p->id.'/', $doc->path);
        $this->actingAs($m)->get("/admin/purchases/{$p->id}/documents/{$doc->id}")->assertOk()->assertDownload('invoice.pdf');
        $this->actingAs($this->user('staff'))->get("/admin/purchases/{$p->id}/documents/{$doc->id}")->assertForbidden();
        $this->actingAs(User::factory()->create())->get("/admin/purchases/{$p->id}/documents/{$doc->id}")->assertForbidden();
        // refused types and bad type names
        $this->actingAs($m)->post("/admin/purchases/{$p->id}/documents", ['type' => 'invoice', 'file' => UploadedFile::fake()->create('shell.php', 5, 'application/x-php')])->assertSessionHasErrors('file');
        $this->actingAs($m)->post("/admin/purchases/{$p->id}/documents", ['type' => 'nonsense', 'file' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')])->assertSessionHasErrors('type');
        $this->assertSame(1, $p->documents()->count());
        // a document id from another purchase does not leak through this purchase
        $other = Purchase::create(['lot_number' => 'OTHER', 'supplier_id' => $s->id, 'purchase_date' => now(), 'currency' => 'PKR']);
        $this->actingAs($m)->get("/admin/purchases/{$other->id}/documents/{$doc->id}")->assertNotFound();
        $this->actingAs($m)->delete("/admin/purchases/{$p->id}/documents/{$doc->id}")->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($doc->path);
    }

    // ---------------- Suppliers ----------------
    public function test_suppliers_are_managed_in_the_admin_and_one_with_purchases_cannot_be_deleted(): void
    {
        $m = $this->user('manager');
        $this->actingAs($m)->post('/admin/r/suppliers', ['name' => 'Karachi Bale House', 'country' => 'Pakistan', 'is_active' => 1])->assertSessionHasNoErrors();
        $s = Supplier::where('name', 'Karachi Bale House')->firstOrFail();
        $this->actingAs($m)->post('/admin/purchases', $this->payload($s));
        $this->actingAs($m)->delete('/admin/r/suppliers/'.$s->id)->assertSessionHasErrors('delete');
        $this->assertNotNull(Supplier::find($s->id));
        $empty = $this->supplier('Unused Supplier');
        $this->actingAs($m)->delete('/admin/r/suppliers/'.$empty->id)->assertSessionHasNoErrors();
        $this->assertNull(Supplier::find($empty->id));
    }

    public function test_inactive_suppliers_are_not_offered_for_new_purchases(): void
    {
        $this->supplier('Active One'); $this->supplier('Retired One', false);
        $this->actingAs($this->user('manager'))->get('/admin/purchases/create')->assertOk()->assertSee('Active One')->assertDontSee('Retired One');
    }

    // ---------------- Lists, filters, export ----------------
    public function test_purchase_list_filters_and_csv_export(): void
    {
        $a = $this->supplier('Alpha Bales'); $b = $this->supplier('Beta Bales'); $m = $this->user('manager');
        $this->actingAs($m)->post('/admin/purchases', $this->payload($a, ['lot_number' => 'LOT-A', 'purchase_date' => '2026-10-01', 'currency' => 'PKR', 'purchase_price' => '1000', 'transport_cost' => '0', 'customs_cost' => '0', 'other_cost' => '0', 'amount_paid_pkr' => '1000']));
        $this->actingAs($m)->post('/admin/purchases', $this->payload($b, ['lot_number' => 'LOT-B', 'purchase_date' => '2026-11-15', 'currency' => 'PKR', 'purchase_price' => '2000', 'transport_cost' => '0', 'customs_cost' => '0', 'other_cost' => '0']));
        $this->actingAs($m)->get('/admin/purchases')->assertOk()->assertSee('LOT-A')->assertSee('LOT-B');
        $this->actingAs($m)->get('/admin/purchases?supplier_id='.$a->id)->assertSee('LOT-A')->assertDontSee('LOT-B');
        $this->actingAs($m)->get('/admin/purchases?payment_status=paid')->assertSee('LOT-A')->assertDontSee('LOT-B');
        $this->actingAs($m)->get('/admin/purchases?q=Beta')->assertSee('LOT-B')->assertDontSee('LOT-A');
        $this->actingAs($m)->get('/admin/purchases?from=2026-11-01&to=2026-11-30')->assertSee('LOT-B')->assertDontSee('LOT-A');
        $csv = $this->actingAs($m)->get('/admin/purchases/export?q=LOT-A')->assertOk()->streamedContent();
        $this->assertStringContainsString('LOT-A', $csv);
        $this->assertStringNotContainsString('LOT-B', $csv);
        $this->assertStringContainsString('1000.00', $csv);
        $this->actingAs($m)->get('/admin/purchases/'.Purchase::first()->id)->assertOk()->assertSee('Landed cost');
    }

    // ---------------- Permissions ----------------
    public function test_only_procurement_roles_can_open_purchases_and_suppliers(): void
    {
        $s = $this->supplier(); $p = Purchase::create(['lot_number' => 'PERM', 'supplier_id' => $s->id, 'purchase_date' => now(), 'currency' => 'PKR']);
        $paths = ['/admin/purchases', '/admin/purchases/create', "/admin/purchases/{$p->id}", "/admin/purchases/{$p->id}/edit", '/admin/purchases/export', '/admin/r/suppliers'];
        foreach ($paths as $path) {
            $this->get($path)->assertRedirect(); // guest
            $this->actingAs(User::factory()->create())->get($path)->assertForbidden();
            $this->actingAs($this->user('staff'))->get($path)->assertForbidden();
            $this->actingAs($this->user('manager'))->get($path)->assertOk();
            $this->actingAs($this->user('admin'))->get($path)->assertOk();
            auth()->logout();
        }
        // write operations are protected too
        $this->actingAs($this->user('staff'))->post('/admin/purchases', $this->payload($s))->assertForbidden();
        $this->actingAs($this->user('staff'))->post("/admin/purchases/{$p->id}/payment", ['amount_paid_pkr' => '1'])->assertForbidden();
        $this->assertSame(1, Purchase::count());
    }

    public function test_lot_numbers_default_to_the_next_free_one_this_month(): void
    {
        $s = $this->supplier(); $m = $this->user('manager');
        $prefix = 'L'.now()->format('ym').'-';
        $this->actingAs($m)->get('/admin/purchases/create')->assertSee($prefix.'01');
        Purchase::create(['lot_number' => $prefix.'01', 'supplier_id' => $s->id, 'purchase_date' => now(), 'currency' => 'PKR']);
        $this->actingAs($m)->get('/admin/purchases/create')->assertSee($prefix.'02');
    }
}
