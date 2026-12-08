<?php

namespace Tests\Feature\Procurement;

use App\Models\AllocationRun;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Pair;
use App\Models\PairCostEntry;
use App\Models\PairSale;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProcurementReportService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The whole business, start to finish, using only the screens and routes real people use:
 * bulk purchase in US dollars -> receiving with a shortfall -> pair records -> sorting and inspection -> cleaning/repair costs
 * -> weighted cost allocation -> prices and publishing -> customers buy (coupon, cancellation) -> deliveries -> a return and resale
 * -> selling expenses -> reports, which are then reconciled against the raw database figures.
 */
class Stage7EndToEndTest extends TestCase
{
    use RefreshDatabase;

    protected function user(string $role): User
    {
        $u = User::factory()->create(); $u->forceFill(['role' => $role, 'is_active' => true])->save();

        return $u;
    }

    protected function png(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
    }

    protected function form(): array
    {
        return ['customer_name' => 'Buyer', 'email' => 'buyer@example.com', 'phone' => '0300 1234567', 'ship_province' => 'Punjab', 'ship_city' => 'Lahore', 'ship_address' => 'House 1, Street 2, Gulberg', 'payment_method' => 'cod', 'terms' => '1'];
    }

    protected function buy(Pair $pair, ?string $coupon = null): Order
    {
        $u = User::factory()->create();
        $this->actingAs($u)->postJson('/cart/add', ['variant_id' => $pair->fresh()->product_variant_id, 'quantity' => 1])->assertOk();
        if ($coupon) $this->actingAs($u)->postJson('/cart/coupon', ['code' => $coupon])->assertOk();
        $this->actingAs($u)->post('/checkout', $this->form())->assertSessionHasNoErrors();

        return Order::latest('id')->first();
    }

    protected function adminOrder(Order $o, string $status): void
    {
        $this->actingAs($this->user('admin'))->put('/admin/orders/'.$o->id, ['status' => $status, 'courier' => 'TCS', 'tracking_number' => 'T-'.$o->id])->assertSessionHasNoErrors();
    }

    protected function deliver(Order $o): void
    {
        foreach (['confirmed', 'shipped', 'delivered'] as $s) $this->adminOrder($o, $s);
    }

    public function test_the_whole_business_workflow_from_bulk_purchase_to_lot_profit(): void
    {
        Storage::fake('public'); Storage::fake('local');
        $manager = $this->user('manager'); $staff = $this->user('staff');

        // ============ 1. Supplier and bulk purchase (US dollars) ============
        $this->actingAs($manager)->post('/admin/r/suppliers', ['name' => 'Bale Brothers UK', 'country' => 'United Kingdom', 'is_active' => 1])->assertSessionHasNoErrors();
        $supplier = Supplier::firstOrFail();
        $this->actingAs($manager)->post('/admin/purchases', [
            'lot_number' => 'L2612-01', 'supplier_id' => $supplier->id, 'purchase_date' => now()->subDays(10)->toDateString(), 'currency' => 'USD', 'exchange_rate' => '280.50', 'purchase_price' => '1000.00',
            'transport_cost' => '12000', 'customs_cost' => '7500.25', 'other_cost' => '1000', 'bales_expected' => 3, 'pairs_expected' => 12, 'amount_paid_pkr' => '280500.00',
        ])->assertSessionHasNoErrors();
        $lot = Purchase::firstOrFail();
        $this->assertSame(['280500.00', '301000.25', 'partial', '3'], [$lot->purchase_price_pkr, $lot->landed_cost_pkr, $lot->payment_status, (string) $lot->bales()->count()]); // 280,500 + 12,000 + 7,500.25 + 1,000
        $this->actingAs($manager)->post("/admin/purchases/{$lot->id}/documents", ['type' => 'invoice', 'file' => UploadedFile::fake()->create('supplier-invoice.pdf', 80, 'application/pdf')])->assertSessionHasNoErrors();
        $this->actingAs($manager)->post("/admin/purchases/{$lot->id}/payment", ['amount_paid_pkr' => '301000.25', 'note' => 'balance paid'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $lot->fresh()->payment_status);

        // ============ 2. Receiving with a shortfall, then pair records ============
        [$b1, $b2, $b3] = $lot->bales()->get()->all();
        $this->actingAs($staff)->post("/admin/receiving/{$lot->id}", ['received_at' => now()->subDays(5)->toDateString(), 'rows' => [$b1->id => ['received' => 4], $b2->id => ['received' => 4], $b3->id => ['received' => 3]]])->assertSessionHasErrors("rows.{$b3->id}.note");
        $this->actingAs($staff)->post("/admin/receiving/{$lot->id}", ['received_at' => now()->subDays(5)->toDateString(), 'rows' => [$b1->id => ['received' => 4], $b2->id => ['received' => 4], $b3->id => ['received' => 3, 'note' => 'one pair missing, bale torn open at customs']]])->assertSessionHasNoErrors();
        $this->assertSame('received', $lot->fresh()->status);
        $this->assertSame(-1, $b3->fresh()->discrepancy);
        foreach ([[$b1, 4], [$b2, 4], [$b3, 3]] as [$b, $n]) $this->actingAs($staff)->post("/admin/receiving/{$lot->id}/bales/{$b->id}/pairs", ['count' => $n])->assertSessionHasNoErrors();
        $pairs = Pair::where('purchase_id', $lot->id)->orderBy('id')->get();
        $this->assertCount(11, $pairs);
        $this->assertCount(11, array_unique($pairs->pluck('sku')->all()));

        // ============ 3. Sorting and inspection by floor staff ============
        $this->actingAs($staff)->post('/admin/pairs/bulk-status', ['ids' => $pairs->pluck('id')->all(), 'to' => 'awaiting_sorting'])->assertSessionHasNoErrors();
        $this->actingAs($staff)->post('/admin/pairs/bulk-status', ['ids' => $pairs->pluck('id')->all(), 'to' => 'awaiting_inspection'])->assertSessionHasNoErrors();
        $types = ['sneaker', 'loafer', 'formal', 'boot', 'sandal', 'sports', 'sneaker', 'sneaker', 'loafer', 'formal', 'boot'];
        foreach ($pairs as $i => $p) {
            $desc = ['shoe_type' => $types[$i], 'size' => (string) (39 + $i % 6), 'size_system' => 'EU', 'colour' => ['black', 'brown', 'white', 'tan'][$i % 4], 'grade' => ['A', 'B', 'B', 'C'][$i % 4], 'defects' => $i % 3 === 0 ? 'light creasing' : null];
            if ($i % 2 === 0) $desc += ['brand' => ['Nike', 'Clarks', 'Bata', 'Adidas'][$i % 4], 'model' => 'Model '.($i + 1)]; // the others stay unidentified
            $this->actingAs($staff)->put("/admin/pairs/{$p->id}", $desc)->assertSessionHasNoErrors();
        }
        foreach ($pairs->take(9) as $p) $this->actingAs($staff)->post("/admin/pairs/{$p->id}/photos", ['photos' => [$this->png('a.png'), $this->png('b.png')]])->assertSessionHasNoErrors();
        foreach ($pairs->take(7) as $p) $this->actingAs($staff)->post("/admin/pairs/{$p->id}/inspect", ['outcome' => 'sellable', 'grade' => $p->fresh()->grade, 'inspection_notes' => 'checked, clean'])->assertSessionHasNoErrors();
        $this->actingAs($staff)->post("/admin/pairs/{$pairs[7]->id}/inspect", ['outcome' => 'requires_cleaning', 'grade' => 'C', 'inspection_notes' => 'mud and odour'])->assertSessionHasNoErrors();
        $this->actingAs($staff)->post("/admin/pairs/{$pairs[8]->id}/inspect", ['outcome' => 'requires_repair', 'grade' => 'B', 'inspection_notes' => 'loose sole'])->assertSessionHasNoErrors();
        $this->actingAs($staff)->post("/admin/pairs/{$pairs[9]->id}/inspect", ['outcome' => 'unsellable', 'inspection_notes' => 'sole disintegrating, not repairable'])->assertSessionHasNoErrors();
        $this->actingAs($staff)->post("/admin/pairs/{$pairs[10]->id}/status", ['to' => 'rejected', 'note' => 'wrong item, not from the order'])->assertSessionHasNoErrors();
        $counts = Pair::where('purchase_id', $lot->id)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status')->all(); ksort($counts);
        $this->assertEquals(['rejected' => 1, 'requires_cleaning' => 1, 'requires_repair' => 1, 'sellable' => 7, 'unsellable' => 1], $counts);

        // floor staff can do all of that, and never see money
        foreach (['/admin/bales', '/admin/receiving', "/admin/receiving/{$lot->id}", '/admin/sorting', '/admin/inspection', '/admin/pairs', "/admin/pairs/{$pairs[0]->id}"] as $url) {
            $this->actingAs($staff)->get($url)->assertOk()->assertDontSee('301,000')->assertDontSee('Cost basis')->assertDontSee('Selling price');
        }
        $this->actingAs($staff)->post("/admin/pairs/{$pairs[7]->id}/costs", ['kind' => 'cleaning', 'amount' => '400'])->assertForbidden();

        // ============ 4. Cleaning and repair costs, then back to sellable ============
        $this->actingAs($manager)->post("/admin/pairs/{$pairs[7]->id}/costs", ['kind' => 'cleaning', 'amount' => '400.00', 'reason' => 'professional clean'])->assertSessionHasNoErrors();
        $this->actingAs($manager)->post("/admin/pairs/{$pairs[8]->id}/costs", ['kind' => 'repair', 'amount' => '1,200.50', 'reason' => 'resoled'])->assertSessionHasNoErrors();
        foreach ([7, 8] as $i) $this->actingAs($staff)->post("/admin/pairs/{$pairs[$i]->id}/status", ['to' => 'sellable', 'note' => 'done'])->assertSessionHasNoErrors();

        // ============ 5. Weighted allocation, previewed first ============
        $values = ['5000', '5000', '6000', '6000', '7000', '8000', '9000', '4000', '3000', '2000'];
        foreach ($values as $i => $v) $this->actingAs($manager)->put("/admin/pairs/{$pairs[$i]->id}", ['estimated_value' => $v])->assertSessionHasNoErrors();
        $this->actingAs($manager)->post("/admin/allocation/{$lot->id}/preview", ['method' => 'weighted'])->assertOk()->assertSee('not saved yet')->assertSee('adds up exactly');
        $this->assertSame(0, AllocationRun::count());
        $this->actingAs($manager)->post("/admin/allocation/{$lot->id}", ['method' => 'weighted'])->assertSessionHasNoErrors();
        $pairs = Pair::where('purchase_id', $lot->id)->orderBy('id')->get();
        $alloc = $pairs->take(10)->pluck('allocated_cost')->all();
        $this->assertSame('301000.25', Money::add(...$alloc));                                   // every paisa of the landed cost is on a pair
        $this->assertSame('0.00', $pairs[10]->allocated_cost);                                   // the rejected pair carries nothing
        foreach ($alloc as $i => $a) $this->assertLessThanOrEqual(0.0100001, abs((float) $a - 301000.25 * $values[$i] / 55000), "pair $i share is proportional to its value");
        $this->assertSame($pairs[9]->allocated_cost, $pairs[9]->cost_basis);                    // the unsellable pair keeps its own share (visible write-off)
        $this->assertSame(Money::add($pairs[7]->allocated_cost, '400.00'), $pairs[7]->cost_basis);
        $this->assertSame(Money::add($pairs[8]->allocated_cost, '1200.50'), $pairs[8]->cost_basis);

        // ============ 6. Prices and publishing ============
        $ids = $pairs->take(9)->pluck('id')->all();
        foreach ($ids as $k => $id) $this->actingAs($manager)->put("/admin/pairs/{$id}", ['selling_price' => 9000 + 500 * $k])->assertSessionHasNoErrors();
        $this->actingAs($manager)->post('/admin/pairs/bulk-listing', ['ids' => array_merge($ids, [$pairs[9]->id]), 'action' => 'publish'])->assertSessionHas('status', fn ($s) => str_contains($s, '9 pair(s) published') && str_contains($s, '1 could not be done'));
        $this->assertSame(9, Pair::where('status', 'listed')->count());
        $this->assertSame('unsellable', $pairs[9]->fresh()->status);                              // never published
        $this->assertSame(9, Product::count());
        auth()->logout();
        $this->get('/shop')->assertOk()->assertSee('Pre-owned');

        // ============ 7. Customers: a coupon order, a cancellation, a pending order ============
        Coupon::create(['code' => 'THRIFT500', 'type' => 'fixed', 'value' => 500, 'is_active' => true]);
        $p0 = $pairs[0]->fresh(); $p1 = $pairs[1]->fresh(); $p2 = $pairs[2]->fresh(); $p3 = $pairs[3]->fresh();
        $o0 = $this->buy($p0);                                    // delivered, plain
        $o1 = $this->buy($p1, 'THRIFT500');                       // delivered, with a Rs 500 coupon
        $o2 = $this->buy($p2);                                    // cancelled by the customer
        $o3 = $this->buy($p3);                                    // stays pending: the pair is held
        $this->assertSame(['reserved', 'reserved', 'reserved', 'reserved'], [$p0->fresh()->status, $p1->fresh()->status, $p2->fresh()->status, $p3->fresh()->status]);
        $this->actingAs($o2->user)->post('/account/orders/'.$o2->number.'/cancel', ['reason' => 'changed my mind'])->assertSessionHas('status');
        $this->assertSame('listed', $p2->fresh()->status);
        $this->assertSame(1, $p2->fresh()->variant->stock);
        $this->deliver($o0); $this->deliver($o1);
        $this->assertSame(['sold', 'sold', 'reserved'], [$p0->fresh()->status, $p1->fresh()->status, $p3->fresh()->status]);

        // ============ 8. A return, re-inspection and resale ============
        $this->adminOrder($o0->fresh(), 'returned');
        $this->assertSame('awaiting_inspection', $p0->fresh()->status);
        $this->assertSame(0, $p0->fresh()->variant->stock);                                       // not back on sale by itself
        $this->actingAs($staff)->post("/admin/pairs/{$p0->id}/inspect", ['outcome' => 'sellable', 'grade' => 'B', 'inspection_notes' => 'returned, inspected again, fine'])->assertSessionHasNoErrors();
        $this->actingAs($manager)->post("/admin/pairs/{$p0->id}/publish")->assertSessionHasNoErrors();
        $o4 = $this->buy($p0->fresh());
        $this->deliver($o4);
        $this->assertSame('sold', $p0->fresh()->status);

        // ============ 9. Selling expenses on the sales ============
        $sale0 = PairSale::where('pair_id', $p0->id)->whereNull('reversed_at')->firstOrFail();
        $sale1 = PairSale::where('pair_id', $p1->id)->firstOrFail();
        $this->actingAs($manager)->post("/admin/pairs/{$p0->id}/sales/{$sale0->id}/expenses", ['packaging_cost' => '150', 'payment_fee' => '0', 'other_expense' => '0'])->assertSessionHasNoErrors();
        $this->actingAs($manager)->post("/admin/pairs/{$p1->id}/sales/{$sale1->id}/expenses", ['packaging_cost' => '150', 'payment_fee' => '45.50', 'other_expense' => '25'])->assertSessionHasNoErrors();

        // ============ 10. Reports, reconciled against the raw database ============
        $svc = app(ProcurementReportService::class);
        $row = collect($svc->lots($svc->range('2000-01-01', null)[0], now()->addDay()))->firstWhere('lot', 'L2612-01');
        // independent maths straight from the tables
        $liveSales = PairSale::whereNull('reversed_at')->get();
        $this->assertCount(2, $liveSales);                                                       // p0 (resold) and p1; the first sale of p0 was reversed by the return
        $this->assertSame(3, PairSale::count());
        $expectedRevenue = Money::add(bcsub((string) $p0->fresh()->selling_price, '0', 2), bcsub((string) $p1->fresh()->selling_price, '500', 2)); // 9,000 + (9,500 - 500)
        $this->assertSame('18000.00', $expectedRevenue);
        $expectedCostOfSold = Money::add($p0->fresh()->cost_basis, $p1->fresh()->cost_basis);
        $this->assertSame([2, $expectedRevenue, $expectedCostOfSold, Money::sub($expectedRevenue, $expectedCostOfSold)], [$row['sold'], $row['revenue'], $row['cost_of_sold'], $row['gross_profit']]);
        $this->assertSame('370.50', Money::add('150', '150', '45.50', '25'));
        $this->assertSame(Money::sub(Money::sub($expectedRevenue, $expectedCostOfSold), '370.50'), $row['contribution_profit']);
        // where the money went: investment = sold cost + unsold stock + write-off (rejected pair carries none)
        $this->assertSame(Money::add('301000.25', '400.00', '1200.50'), $row['investment']);
        $this->assertSame($row['investment'], Money::add($row['cost_of_sold'], $row['unsold_cost'], $row['written_off']));
        $this->assertSame($pairs[9]->fresh()->cost_basis, $row['written_off']);
        $this->assertSame(Money::sub(Money::sub($row['revenue'], $row['investment']), '370.50'), $row['net_position']);
        $this->assertSame([11, 10, 2, 1, 1], [$row['registered'], $row['accepted'], $row['sold'], $row['unsellable'], $row['rejected']]);
        $this->assertSame([12, 11], [$row['expected'], $row['received']] === [12, 11] ? [12, 11] : [$row['expected'], $row['received']]);

        $o = $svc->overview($svc->range(now()->subMonth()->toDateString(), now()->toDateString())[0], now()->endOfDay());
        $this->assertSame(['301000.25', '0.00'], [$o['spend']['landed'], $o['spend']['outstanding']]);
        $this->assertSame(2, $o['quantities']['sold']);

        // ============ 11. Final invariants ============
        $this->assertSame('301000.25', Money::round(PairCostEntry::where('kind', 'acquisition')->whereNull('voided_at')->sum('amount')));
        $this->assertSame(0, ProductVariant::where('stock', '<', 0)->count());
        foreach (Pair::where('status', 'sold')->get() as $sold) $this->assertSame(0, $sold->variant->stock);
        foreach (Pair::where('status', 'listed')->get() as $listed) $this->assertSame(1, $listed->variant->stock);
        $this->assertSame(1, Order::where('status', 'cancelled')->count());
        foreach (Pair::all() as $p) {
            $this->assertSame($lot->id, $p->purchase_id);                                        // every pair traces back to its lot
            $this->assertNotNull($p->histories()->first());                                      // and has a status history
            $this->assertSame(1, Pair::where('sku', $p->sku)->count());
        }
        foreach (['purchase_created', 'purchase_payment', 'purchase_document', 'purchase_received', 'pairs_registered', 'pair_cost', 'allocation_run', 'pair_price', 'pair_published', 'pair_sold', 'pair_returned', 'pair_sale_expenses'] as $action) {
            $this->assertTrue(DB::table('admin_activity_logs')->where('action', $action)->exists(), "audit log has $action");
        }
        $this->assertSame(1, AllocationRun::count());
        // the customer never sees cost: the pair pages on the shop carry no cost or profit wording
        $this->app['auth']->forgetGuards(); $this->flushSession();
        $slug = $p2->fresh()->product->slug;
        $this->get('/product/'.$slug)->assertOk()->assertDontSee('Cost basis')->assertDontSee('allocated')->assertDontSee('profit');
        // and the money screens show the same figures the test just calculated
        $this->actingAs($manager)->get('/admin/lot-profitability')->assertOk()->assertSee('L2612-01')->assertSee('Rs. 18,000.00');
    }
}
