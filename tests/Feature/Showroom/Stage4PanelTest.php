<?php

namespace Tests\Feature\Showroom;

use App\Models\OptionType;
use App\Models\OptionValue;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\ShowroomService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Stage4PanelTest extends TestCase
{
    use RefreshDatabase, MakesProducts;

    public function test_the_product_panel_is_real_html_with_accessible_controls(): void
    {
        $this->stockedProduct();
        $r = $this->get('/virtual-store')->assertOk();
        foreach (['id="sr-panel"', 'aria-labelledby="sr-p-name"', 'Close product', 'Previous photo', 'Next photo', 'Available sizes', 'View product page', 'id="sr-p-sizes"', 'id="sr-p-colours"', 'aria-label="Sizes"', 'aria-label="Colours"'] as $s) $r->assertSee($s, false);
        $r->assertSee('target="_blank" rel="noopener"', false);                        // the product page opens in a new tab so the visit is not lost
    }

    public function test_sizes_and_colours_come_from_the_variants_with_real_stock(): void
    {
        $p = $this->stockedProduct(['name' => 'Two colours']);
        $p->variants()->delete();
        $size = OptionType::firstOrCreate(['slug' => 'size'], ['name' => 'Size', 'display' => 'button']);
        $colour = OptionType::firstOrCreate(['slug' => 'color'], ['name' => 'Colour', 'display' => 'swatch']);
        $white = OptionValue::create(['option_type_id' => $colour->id, 'value' => 'White', 'slug' => 'white', 'hex' => '#F5F5F5']);
        $black = OptionValue::create(['option_type_id' => $colour->id, 'value' => 'Black', 'slug' => 'black', 'hex' => '#171717']);
        foreach ([['40', $white, 3], ['41', $white, 0], ['40', $black, 1]] as $i => [$s, $c, $stock]) {
            $v = ProductVariant::create(['product_id' => $p->id, 'sku' => "TC-$i", 'stock' => $stock, 'is_active' => true]);
            $v->optionValues()->sync([OptionValue::firstOrCreate(['option_type_id' => $size->id, 'slug' => $s], ['value' => $s, 'position' => (int) $s])->id, $c->id]);
        }
        $d = app(ShowroomService::class)->describe($p->fresh()->load('images', 'variants.optionValues.type'));
        $rows = collect($d['sizes'])->map(fn ($v) => [$v['size'], $v['color'], $v['color_hex'], $v['stock']])->all();
        $this->assertEqualsCanonicalizing([['40', 'White', '#F5F5F5', 3], ['41', 'White', '#F5F5F5', 0], ['40', 'Black', '#171717', 1]], $rows);
        $this->assertSame(4, $d['units']);
        $this->assertCount(3, collect($d['sizes'])->pluck('variant')->unique());                  // each variant keeps its own id, ready for the cart
        $live = $this->getJson('/virtual-store/availability?ids='.$p->id)->assertOk()->json('items.0');
        $this->assertSame([true, 4], [$live['available'], $live['units']]);
        $this->assertSame('Black', collect($live['sizes'])->firstWhere('stock', 1)['color']);
    }

    public function test_the_scene_code_uses_only_server_data_and_releases_what_it_loads(): void
    {
        $displays = file_get_contents(resource_path('js/showroom/displays.js'));
        $this->assertStringContainsString('departments[bi]?.products', $displays);            // products come from the fetched departments
        $this->assertStringContainsString('dispose()', $displays);
        $this->assertStringContainsString('ensurePhotos', $displays);                          // photos only for the current department and neighbours
        $this->assertStringContainsString('it.tex.dispose()', $displays);
        $this->assertStringNotContainsString("name: '", $displays);                            // no hard-coded product names
        $this->assertStringContainsString('photo cards', strtolower($displays));               // honestly described: photographs, not 3D models
        $panel = file_get_contents(resource_path('js/showroom/panel.js'));
        $this->assertStringContainsString('fetchAvailability', $panel);                        // live check on open and every 30 s
        $this->assertStringContainsString('setInterval(refresh, 30000)', $panel);
        $this->assertStringNotContainsString('innerHTML = p.', $panel);                        // product text is written with textContent, never as HTML
    }
}
