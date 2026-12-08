<?php

namespace Tests\Feature\Procurement;

use App\Models\Bale;
use App\Models\Pair;
use App\Models\PairSale;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProcurementReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Stage 6: the reports, checked against figures worked out by hand.
 *
 * Supplier A, lot L1 (bought 10 Oct 2026): landed Rs 10,000 = 8,000 price + 1,500 transport + 400 customs + 100 other. 6 expected, 6 counted.
 *   P1 sold   cost 2,000 + 100 cleaning  = 2,100   sold for 5,000 (no coupon)      packaging 100, fee 50
 *   P2 sold   cost 2,000 + 300 repair    = 2,300   sold for 4,000 less 400 coupon  packaging 100, other 20
 *   P3 listed cost 2,000 +  50 cleaning  = 2,050   price 6,000    (an earlier sale of it was RETURNED: must not count)
 *   P4 unsellable                          2,000
 *   P5 awaiting inspection                 2,000   price 5,000 (not counted as ready stock)
 *   P6 rejected                            0       (not allocated)
 * Supplier B, lot L2 (bought 20 Oct): landed Rs 3,000, 4 expected, 3 counted. 3 pairs of 1,000: one sold for 2,000, two sellable at 2,500.
 * A cancelled lot (99,999) and a lot bought in January 2025 must stay out of the October figures.
 */
class Stage6ReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function user(string $role = 'manager'): User
    {
        $u = User::factory()->create(); $u->forceFill(['role' => $role, 'is_active' => true])->save();

        return $u;
    }

    protected int $n = 0;

    protected function lot(Supplier $s, string $number, string $date, string $price, array $costs, string $paid, int $expected, ?int $counted, string $status = 'received'): Purchase
    {
        $landed = bcadd(bcadd(bcadd($price, $costs[0] ?? '0', 2), $costs[1] ?? '0', 2), $costs[2] ?? '0', 2);
        $p = Purchase::create(['lot_number' => $number, 'supplier_id' => $s->id, 'purchase_date' => $date, 'currency' => 'PKR', 'purchase_price' => $price, 'purchase_price_pkr' => $price, 'transport_cost' => $costs[0] ?? 0, 'customs_cost' => $costs[1] ?? 0, 'other_cost' => $costs[2] ?? 0, 'landed_cost_pkr' => $landed, 'amount_paid_pkr' => $paid, 'status' => $status, 'bales_expected' => 1, 'pairs_expected' => $expected]);
        Bale::create(['purchase_id' => $p->id, 'code' => $number.'-B01', 'pairs_expected' => $expected, 'pairs_received' => $counted, 'status' => 'received']);

        return $p;
    }

    protected function pair(Purchase $lot, string $status, string $alloc, string $proc = '0.00', ?int $price = null): Pair
    {
        return Pair::create(['sku' => 'ZP-'.$lot->lot_number.'-'.sprintf('%04d', ++$this->n), 'purchase_id' => $lot->id, 'bale_id' => $lot->bales()->value('id'), 'status' => $status, 'allocated_cost' => $alloc, 'processing_cost' => $proc, 'cost_basis' => bcadd($alloc, $proc, 2), 'selling_price' => $price]);
    }

    protected function sale(Pair $p, int $price, string $discount, string $cost, string $pack = '0', string $fee = '0', string $other = '0', ?string $reversed = null): PairSale
    {
        $net = bcsub((string) $price, $discount, 2);
        $gross = bcsub($net, $cost, 2);

        return PairSale::create(['pair_id' => $p->id, 'order_id' => null, 'order_item_id' => null, 'gross_price' => $price, 'discount_share' => $discount, 'net_revenue' => $net, 'cost_basis' => $cost, 'packaging_cost' => $pack, 'payment_fee' => $fee, 'other_expense' => $other,
            'gross_profit' => $gross, 'contribution_profit' => bcsub($gross, bcadd(bcadd($pack, $fee, 2), $other, 2), 2), 'sold_at' => '2026-10-25 12:00:00', 'reversed_at' => $reversed, 'reversed_reason' => $reversed ? 'returned' : null]);
    }

    /** @return array{a:Supplier,b:Supplier,l1:Purchase,l2:Purchase} */
    protected function scenario(): array
    {
        $a = Supplier::create(['name' => 'Alpha Bales', 'is_active' => true]); $b = Supplier::create(['name' => 'Beta Bales', 'is_active' => true]);
        $l1 = $this->lot($a, 'L1', '2026-10-10', '8000.00', ['1500.00', '400.00', '100.00'], '4000.00', 6, 6);
        $p1 = $this->pair($l1, 'sold', '2000.00', '100.00'); $p2 = $this->pair($l1, 'sold', '2000.00', '300.00');
        $p3 = $this->pair($l1, 'listed', '2000.00', '50.00', 6000); $this->pair($l1, 'unsellable', '2000.00'); $this->pair($l1, 'awaiting_inspection', '2000.00', '0.00', 5000); $this->pair($l1, 'rejected', '0.00');
        $this->sale($p1, 5000, '0.00', '2100.00', '100', '50');
        $this->sale($p2, 4000, '400.00', '2300.00', '100', '0', '20');
        $this->sale($p3, 6000, '0.00', '2050.00', '0', '0', '0', '2026-10-27 10:00:00'); // returned: reversed
        $l2 = $this->lot($b, 'L2', '2026-10-20', '3000.00', [], '3000.00', 4, 3);
        $q1 = $this->pair($l2, 'sold', '1000.00'); $this->pair($l2, 'sellable', '1000.00', '0.00', 2500); $this->pair($l2, 'sellable', '1000.00', '0.00', 2500);
        $this->sale($q1, 2000, '0.00', '1000.00');
        $this->lot($a, 'L3-CANCELLED', '2026-10-15', '99999.00', [], '0', 10, null, 'cancelled');
        $old = $this->lot($b, 'L4-OLD', '2025-01-05', '5000.00', [], '5000.00', 2, 2);
        $this->sale($this->pair($old, 'sold', '2500.00'), 4000, '0.00', '2500.00');

        return compact('a', 'b', 'l1', 'l2');
    }

    protected function svc(): ProcurementReportService
    {
        return app(ProcurementReportService::class);
    }

    protected function range(): array
    {
        return $this->svc()->range('2026-10-01', '2026-10-31');
    }

    // ---------------- Overview ----------------
    public function test_the_overview_matches_the_hand_calculated_figures(): void
    {
        $this->scenario();
        $o = $this->svc()->overview(...$this->range());
        $this->assertSame(2, $o['lots']);                                                                                // the cancelled lot and the January 2025 lot are out
        $this->assertSame(['13000.00', '11000.00', '1500.00', '400.00', '100.00', '7000.00', '6000.00'], [$o['spend']['landed'], $o['spend']['price'], $o['spend']['transport'], $o['spend']['customs'], $o['spend']['other'], $o['spend']['paid'], $o['spend']['outstanding']]);
        $this->assertSame([10, 9, -1, 9], [$o['pairs']['expected'], $o['pairs']['received'], $o['pairs']['difference'], $o['pairs']['registered']]);
        $this->assertSame(['sellable' => 3, 'unsellable' => 1, 'rejected' => 1, 'in_process' => 1, 'listed' => 1, 'reserved' => 0, 'sold' => 3], $o['quantities']);
        $this->assertSame([4, '6050.00', '4050.00', '2000.00', '2000.00', '11000.00'], [$o['inventory']['pairs'], $o['inventory']['cost_value'], $o['inventory']['ready_cost'], $o['inventory']['in_process_cost'], $o['inventory']['written_off_cost'], $o['inventory']['potential_revenue']]);
        $this->assertSame([3, '10600.00', '5400.00', '5200.00', '4930.00', '270.00'], [$o['sales']['pairs'], $o['sales']['revenue'], $o['sales']['cost'], $o['sales']['gross_profit'], $o['sales']['contribution_profit'], $o['sales']['expenses']]);
        // the arithmetic itself: revenue - cost = gross profit; gross - expenses = contribution
        $this->assertSame($o['sales']['gross_profit'], bcsub($o['sales']['revenue'], $o['sales']['cost'], 2));
        $this->assertSame($o['sales']['contribution_profit'], bcsub($o['sales']['gross_profit'], $o['sales']['expenses'], 2));
    }

    public function test_sales_in_a_period_are_counted_by_sale_date_and_exclude_returns(): void
    {
        $this->scenario();
        $s = $this->svc()->salesInPeriod(...$this->range());                       // October: the L1 and L2 sales (the January 2025 lot's sale is dated October too)
        $this->assertSame(4, $s['pairs']);                                          // 3 + the old lot's pair sold in October
        $this->assertSame('14600.00', $s['revenue']);                               // 5,000 + 3,600 + 2,000 + 4,000; the returned sale is excluded
        $none = $this->svc()->salesInPeriod(...$this->svc()->range('2026-11-01', '2026-11-30'));
        $this->assertSame([0, '0.00'], [$none['pairs'], $none['revenue']]);
    }

    // ---------------- Lot profitability ----------------
    public function test_lot_profitability_for_each_lot(): void
    {
        $this->scenario();
        $rows = collect($this->svc()->lots(...$this->range()))->keyBy('lot');
        $l1 = $rows['L1'];
        $this->assertSame(['10000.00', '450.00', '10450.00'], [$l1['landed'], $l1['processing'], $l1['investment']]);
        $this->assertSame([6, 6, 6, 5, 2, 1, 1, 1], [$l1['expected'], $l1['received'], $l1['registered'], $l1['accepted'], $l1['sold'], $l1['unsellable'], $l1['rejected'], $l1['in_process']]);
        $this->assertSame(['8600.00', '4400.00', '4200.00', '270.00', '3930.00'], [$l1['revenue'], $l1['cost_of_sold'], $l1['gross_profit'], $l1['selling_expenses'], $l1['contribution_profit']]);
        $this->assertSame(['4050.00', '2000.00', '6000.00'], [$l1['unsold_cost'], $l1['written_off'], $l1['potential_revenue']]);
        $this->assertSame(['82.3', '48.8', '40.0', '-2120.00'], [$l1['recovered_pct'], $l1['margin_pct'], $l1['sell_through_pct'], $l1['net_position']]);   // 8,600 / 10,450 = 82.2966 % rounds up

        $l2 = $rows['L2'];
        $this->assertSame(['3000.00', '3000.00', 3, 1], [$l2['landed'], $l2['investment'], $l2['accepted'], $l2['sold']]);
        $this->assertSame(['2000.00', '1000.00', '2000.00', '5000.00'], [$l2['revenue'], $l2['gross_profit'], $l2['unsold_cost'], $l2['potential_revenue']]);
        $this->assertSame(['66.7', '50.0', '33.3', '-1000.00'], [$l2['recovered_pct'], $l2['margin_pct'], $l2['sell_through_pct'], $l2['net_position']]);
        $this->assertArrayNotHasKey('L3-CANCELLED', $rows->all());
        $this->assertArrayNotHasKey('L4-OLD', $rows->all());
    }

    public function test_every_rupee_of_a_lots_cost_is_accounted_for(): void
    {
        $this->scenario();
        $l1 = collect($this->svc()->lots(...$this->range()))->firstWhere('lot', 'L1');
        // acquisition cost allocated = 5 pairs x 2,000 = landed cost; sold + unsold + written-off processing adds the rest
        $this->assertSame($l1['landed'], $l1['allocated']);
        $this->assertSame('10450.00', bcadd($l1['allocated'], $l1['processing'], 2));
        // cost of sold (frozen) 4,400 + unsold 4,050 + written off 2,000 = 10,450 = total investment
        $this->assertSame($l1['investment'], bcadd(bcadd($l1['cost_of_sold'], $l1['unsold_cost'], 2), $l1['written_off'], 2));
    }

    public function test_a_lot_with_no_sales_or_no_cost_does_not_divide_by_zero(): void
    {
        $s = Supplier::create(['name' => 'Gamma', 'is_active' => true]);
        $lot = $this->lot($s, 'L-EMPTY', '2026-10-05', '0.00', [], '0', 0, 0);
        $row = collect($this->svc()->lots(...$this->range()))->firstWhere('lot', 'L-EMPTY');
        $this->assertSame([null, null, null, '0.00', '0.00'], [$row['recovered_pct'], $row['margin_pct'], $row['sell_through_pct'], $row['revenue'], $row['net_position']]);
        $this->assertNull($this->svc()->pct(5, 0));
        $this->assertSame('33.3', $this->svc()->pct(1, 3));
        $this->assertSame('66.7', $this->svc()->pct(2, 3));
        $this->assertSame('0.1', $this->svc()->pct('0.05', 100)); // 0.05 % rounds up to 0.1
    }

    // ---------------- Suppliers ----------------
    public function test_supplier_performance(): void
    {
        $this->scenario();
        $rows = collect($this->svc()->suppliers(...$this->range()))->keyBy('supplier');
        $this->assertSame(['Beta Bales', 'Alpha Bales'], collect($this->svc()->suppliers(...$this->range()))->pluck('supplier')->all()); // best net position first
        $a = $rows['Alpha Bales'];
        $this->assertSame([1, '10000.00', '100.0', '2000.00'], [$a['lots'], $a['landed'], $a['fill_pct'], $a['cost_per_pair']]);
        $this->assertSame(['50.0', '16.7', '16.7', 2, '40.0'], [$a['sellable_pct'], $a['unsellable_pct'], $a['rejected_pct'], $a['sold'], $a['sell_through_pct']]); // (1 on sale + 2 sold) / 6 registered
        $this->assertSame(['8600.00', '4200.00', '3930.00', '48.8', '-2120.00'], [$a['revenue'], $a['gross_profit'], $a['contribution_profit'], $a['margin_pct'], $a['net_position']]);
        $b = $rows['Beta Bales'];
        $this->assertSame(['75.0', '1000.00', '100.0', '0.0', '0.0', '33.3'], [$b['fill_pct'], $b['cost_per_pair'], $b['sellable_pct'], $b['unsellable_pct'], $b['rejected_pct'], $b['sell_through_pct']]);
        $this->assertSame(['2000.00', '-1000.00'], [$b['revenue'], $b['net_position']]);
    }

    // ---------------- Inventory ----------------
    public function test_pair_inventory_by_status_and_value(): void
    {
        $s = $this->scenario();
        $inv = $this->svc()->inventory();
        $this->assertSame([3, '4050.00', '11000.00'], [$inv['stock']['pairs'], $inv['stock']['cost'], $inv['stock']['selling_value']]);
        $this->assertSame([1, '2000.00'], [$inv['in_process']['pairs'], $inv['in_process']['cost']]);
        $this->assertSame([4, '6050.00'], [$inv['remaining']['pairs'], $inv['remaining']['cost']]);
        $this->assertSame([1, '2000.00', 4], [$inv['written_off']['pairs'], $inv['written_off']['cost'], $inv['sold']['pairs']]);   // 4 sold in total including the January 2025 lot
        $this->assertSame(['pairs' => 1, 'acquisition' => '2000.00', 'processing' => '50.00', 'cost' => '2050.00', 'selling_value' => '6000.00'], $inv['by_status']['listed']);
        $only = $this->svc()->inventory($s['l2']->id);
        $this->assertSame([2, '2000.00'], [$only['stock']['pairs'], $only['stock']['cost']]);
    }

    // ---------------- Screens ----------------
    public function test_the_report_screens_render_with_the_right_numbers(): void
    {
        $s = $this->scenario(); $m = $this->user();
        $this->actingAs($m)->get('/admin/procurement-reports?from=2026-10-01&to=2026-10-31')->assertOk()
            ->assertSee('Rs. 13,000.00')->assertSee('Rs. 10,600.00')->assertSee('Rs. 4,930.00')->assertSee('Rs. 6,050.00')->assertSee('Alpha Bales')->assertSee('Beta Bales')->assertSee('Supplier performance');
        $this->actingAs($m)->get('/admin/lot-profitability?from=2026-10-01&to=2026-10-31')->assertOk()->assertSee('L1')->assertSee('L2')->assertSee('82.3%')->assertDontSee('L3-CANCELLED')->assertDontSee('L4-OLD');
        $this->actingAs($m)->get('/admin/lot-profitability?from=2026-10-01&to=2026-10-31&supplier_id='.$s['b']->id)->assertSee('L2')->assertDontSee('>L1<', false);
        $this->actingAs($m)->get('/admin/lot-profitability?from=2026-10-01&to=2026-10-31&q=alpha')->assertSee('L1')->assertDontSee('>L2<', false);
        $this->actingAs($m)->get('/admin/lot-profitability/'.$s['l1']->id)->assertOk()->assertSee('Rs. 10,450.00')->assertSee('Rs. 3,930.00')->assertSee('-2,120.00')->assertSee('Every pair in this lot');
        $this->actingAs($m)->get('/admin/pair-inventory')->assertOk()->assertSee('Rs. 6,050.00')->assertSee('Remaining stock by lot');
        $this->actingAs($m)->get('/admin/pair-inventory?purchase_id='.$s['l2']->id)->assertOk()->assertSee('Rs. 2,000.00');
    }

    public function test_the_reports_open_with_no_data_at_all(): void
    {
        $m = $this->user();
        foreach (['/admin/procurement-reports', '/admin/lot-profitability', '/admin/pair-inventory', '/admin/bales'] as $url) $this->actingAs($m)->get($url)->assertOk();
        $this->actingAs($m)->get('/admin/procurement-reports?from=2026-12-31&to=2026-01-01')->assertOk(); // a reversed range is repaired, not an error
    }

    // ---------------- Exports ----------------
    public function test_csv_exports_carry_the_same_figures(): void
    {
        $this->scenario(); $m = $this->user(); $q = 'from=2026-10-01&to=2026-10-31';
        $lots = $this->actingAs($m)->get("/admin/procurement-reports/lots/export?$q")->assertOk()->streamedContent();
        $this->assertStringContainsString('L1,"Alpha Bales",2026-10-10,10000.00,450.00,6,6,6,2,1,1,8600.00,4400.00,4200.00,270.00,3930.00,4050.00,2000.00,6000.00,82.3,-2120.00', $lots);
        $this->assertStringNotContainsString('L3-CANCELLED', $lots);
        $sup = $this->actingAs($m)->get("/admin/procurement-reports/suppliers/export?$q")->assertOk()->streamedContent();
        $this->assertStringContainsString('"Alpha Bales",1,10000.00,6,6,100.0', $sup);
        $sales = $this->actingAs($m)->get("/admin/procurement-reports/sales/export?$q")->assertOk()->streamedContent();
        $this->assertStringContainsString('5000.00', $sales);
        $this->assertSame(1, substr_count($sales, 'reversed'));                 // the returned sale is listed and marked
        $this->assertSame(4, substr_count($sales, ',sold'));                    // the four live sales
        $inv = $this->actingAs($m)->get('/admin/procurement-reports/inventory/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('"Listed for sale",1,2000.00,50.00,2050.00,6000', $inv);
        $this->actingAs($m)->get('/admin/procurement-reports/nonsense/export')->assertNotFound();
    }

    // ---------------- Bales ----------------
    public function test_the_bales_screen_shows_counts_and_differences_and_filters(): void
    {
        $this->scenario();
        $staff = $this->user('staff');
        $page = $this->actingAs($staff)->get('/admin/bales')->assertOk();
        $page->assertSee('L1-B01')->assertSee('L2-B01')->assertDontSee('Rs. ');                                   // quantities only: no money for floor staff
        $this->actingAs($staff)->get('/admin/bales?differences=1')->assertSee('L2-B01')->assertSee('-1')->assertDontSee('L1-B01');
        $this->actingAs($staff)->get('/admin/bales?q=L1')->assertSee('L1-B01')->assertDontSee('L2-B01');
        $this->actingAs($staff)->get('/admin/bales?status=expected')->assertOk();
    }

    // ---------------- Permissions ----------------
    public function test_money_reports_are_closed_to_floor_staff_customers_and_guests(): void
    {
        $s = $this->scenario();
        $urls = ['/admin/procurement-reports', '/admin/procurement-reports/lots/export', '/admin/lot-profitability', '/admin/lot-profitability/'.$s['l1']->id, '/admin/pair-inventory'];
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect();
            $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
            $this->actingAs($this->user('staff'))->get($url)->assertForbidden();
            $this->actingAs($this->user('manager'))->get($url)->assertOk();
            $this->actingAs($this->user('admin'))->get($url)->assertOk();
            auth()->logout();
        }
        $this->get('/admin/bales')->assertRedirect();
        $this->actingAs(User::factory()->create())->get('/admin/bales')->assertForbidden();
    }
}
