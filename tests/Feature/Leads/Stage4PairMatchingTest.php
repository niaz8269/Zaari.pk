<?php

namespace Tests\Feature\Leads;

use App\Models\Bale;
use App\Models\Lead;
use App\Models\Pair;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Services\AllocationService;
use App\Services\LeadMatchingService;
use App\Services\LeadService;
use App\Services\PairListingService;
use App\Services\PairService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Published pairs become one-of-one products: they must match leads by their own size, brand and shoe type. */
class Stage4PairMatchingTest extends TestCase
{
    use RefreshDatabase;

    protected int $n = 0;

    protected function publish(array $over): \App\Models\Product
    {
        Storage::fake('public');
        $s = Supplier::firstOrCreate(['name' => 'Bale Brothers'], ['is_active' => true]);
        $lot = Purchase::create(['lot_number' => 'L4-'.random_int(1000, 99999), 'supplier_id' => $s->id, 'purchase_date' => now(), 'currency' => 'PKR', 'purchase_price' => '3000.00', 'purchase_price_pkr' => '3000.00', 'landed_cost_pkr' => '3000.00', 'amount_paid_pkr' => '3000.00', 'payment_status' => 'paid', 'status' => 'received', 'bales_expected' => 1, 'pairs_expected' => 0]);
        Bale::create(['purchase_id' => $lot->id, 'code' => $lot->lot_number.'-B01', 'pairs_expected' => 0, 'pairs_received' => 0, 'status' => 'received']);
        $pair = Pair::create(array_merge(['sku' => 'ZP-'.$lot->lot_number.'-'.sprintf('%04d', ++$this->n), 'purchase_id' => $lot->id, 'bale_id' => $lot->bales()->value('id'), 'status' => 'sellable',
            'brand' => 'Nike', 'model' => 'Air Max', 'shoe_type' => 'sneaker', 'size' => '42', 'size_system' => 'EU', 'colour' => 'White', 'grade' => 'B', 'defects' => 'light creasing', 'selling_price' => 7500], $over));
        app(PairService::class)->addPhotos($pair, [UploadedFile::fake()->createWithContent('p.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='))], null);
        $lot->bales()->update(['pairs_received' => 1, 'pairs_expected' => 1]);
        app(AllocationService::class)->apply($lot->fresh(), 'equal', ['confirm_partial' => true], null);

        return app(PairListingService::class)->publish($pair->fresh(), null)->product;
    }

    protected function lead(string $name, array $o): Lead
    {
        static $n = 0; $n++;
        [$l] = app(LeadService::class)->capture(array_merge(['name' => $name, 'phone_e164' => '+92303444'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'country' => 'PK', 'marketing_consent' => true], $o));

        return $l;
    }

    public function test_a_published_pair_matches_by_its_size_brand_and_shoe_type(): void
    {
        $this->lead('Eight', ['size_uk' => '8', 'brands' => ['nike'], 'categories' => ['sneakers'], 'budget_band' => '5000_8000']);
        $this->lead('EightAdidas', ['size_uk' => '8', 'brands' => ['adidas']]);
        $this->lead('EightFormal', ['size_uk' => '8', 'categories' => ['formal']]);
        $this->lead('Nine', ['size_uk' => '9']);
        $svc = app(LeadMatchingService::class);

        $eu42 = $this->publish([]);                                                      // EU 42 = UK 8, Nike sneaker, Rs. 7,500
        $this->assertSame(['8'], $svc->profile($eu42)['sizes_uk']);
        $this->assertSame(['sneakers'], $svc->profile($eu42)['categories']);
        $this->assertSame(['Eight'], $svc->query($eu42)->pluck('name')->all());

        $uk9 = $this->publish(['size' => '9', 'size_system' => 'UK', 'brand' => null, 'shoe_type' => 'formal', 'selling_price' => 3000]);   // sized in UK, unknown brand, formal
        $this->assertSame(['9'], $svc->profile($uk9)['sizes_uk']);
        $this->assertSame(['Nine'], $svc->query($uk9)->pluck('name')->all());

        $us = $this->publish(['size' => '9', 'size_system' => 'US']);                    // US sizes are never guessed
        $this->assertSame([], $svc->profile($us)['sizes_uk']);
        $this->assertSame(0, $svc->counts($us)['total']);
    }

    public function test_a_sold_pair_no_longer_matches_anyone(): void
    {
        $this->lead('Eight', ['size_uk' => '8']);
        $p = $this->publish([]);
        $this->assertSame(1, app(LeadMatchingService::class)->counts($p)['total']);
        $p->variants()->update(['stock' => 0]);
        $this->assertSame(0, app(LeadMatchingService::class)->counts($p->fresh())['total']);
    }
}
