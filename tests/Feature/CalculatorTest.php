<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Material;
use App\Models\Order;
use App\Models\PricingSetting;
use App\Models\Printer;
use App\Models\User;
use App\Support\Pricing\PriceCalculator;
use App\Support\ThreeMf\SliceInfo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class CalculatorTest extends TestCase
{
    use RefreshDatabase;

    private function sliceInfo(): string
    {
        return file_get_contents(base_path('tests/Fixtures/bambu_slice_info.config'));
    }

    public function test_price_matches_excel_example(): void
    {
        $rate = ((2000 + 150 * 3) / (8760 * 0.5 * 3) + 200 / 1000 * 0.30) * 1.3;

        $r = PriceCalculator::calculate(
            filaments: [['grams' => 300, 'price_per_kg' => 20]],
            printHours: 7,
            printerRate: $rate,
            plates: 1,
            setupMinutesPerPlate: 5,
            postMinutes: 0,
            laborRate: 35,
            modelingHours: 0,
            modelingRate: 0,
            wasteFactor: 1.1,
            extras: 0,
            packaging: 0,
            shipping: 0,
            quantity: 1,
        );

        $this->assertSame(6.60, round($r['material'], 2));
        $this->assertSame(2.24, round($r['machine'], 2));
        $this->assertSame(2.92, round($r['labor'], 2));
        $this->assertSame(11.76, round($r['total_cost'], 2));
        $this->assertSame(23.52, round($r['prices'][50]['price'], 2));
        $this->assertSame(39.20, round($r['prices'][70]['price'], 2));
    }

    public function test_bambu_slice_info_is_parsed(): void
    {
        $slice = SliceInfo::parse($this->sliceInfo());

        $this->assertSame(5, $slice->plateCount());
        $this->assertSame(292556, $slice->totalSeconds());
        $this->assertSame(1095.81, $slice->totalGrams());
        $this->assertSame(75, $slice->totalObjects());
        $this->assertSame('PETG', $slice->filamentTotals()[0]['type']);
    }

    public function test_invalid_slice_info_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SliceInfo::parse('<!DOCTYPE config [<!ENTITY x "y">]><config>&x;</config>');
    }

    public function test_guest_is_redirected(): void
    {
        $this->get(route('calculator.index'))->assertRedirect(route('login'));
    }

    public function test_page_renders(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('calculator.index'))->assertOk()->assertSee('Kalkulaator');
    }

    public function test_3mf_import_fills_the_form(): void
    {
        $this->actingAs(User::factory()->create());
        $petg = Material::create(['name' => 'PETG', 'price_per_kg' => 25]);
        Material::create(['name' => 'PLA', 'price_per_kg' => 25]);
        Printer::create(['name' => 'Bambu Lab P1S', 'model' => 'P1S', 'purchase_price' => 800]);
        $h2s = Printer::create(['name' => 'Bambu Lab H2S #1', 'model' => 'H2S', 'purchase_price' => 2000]);

        Livewire::test('pages::calculator.index')
            ->call('importSlice', $this->sliceInfo(), 'Bambu Lab H2S', 'detailid.3mf')
            ->assertHasNoErrors()
            ->assertSet('plates', '5')
            ->assertSet('print_hours', '81')
            ->assertSet('print_minutes', '16')
            ->assertSet('quantity', '75')
            ->assertSet('parts_per_unit', '1')
            ->assertSet('printer_id', $h2s->id)
            ->assertSet('lines.0.material_id', $petg->id)
            ->assertSet('lines.0.grams', '1095.81')
            ->assertSee('detailid.3mf');
    }

    public function test_broken_import_shows_error(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::calculator.index')
            ->call('importSlice', '<config></config>', null, 'tühi.3mf')
            ->assertHasErrors('import');
    }

    public function test_manual_calculation_and_margin_choice(): void
    {
        $this->actingAs(User::factory()->create());
        PricingSetting::current()->update(['labor_rate' => 35, 'setup_minutes' => 5]);
        $material = Material::create(['name' => 'PLA', 'price_per_kg' => 20]);
        $printer = Printer::create([
            'name' => 'Test', 'purchase_price' => 2000, 'annual_maintenance' => 150,
            'lifetime_years' => 3, 'utilization_percent' => 50, 'power_watts' => 200,
        ]);

        $component = Livewire::test('pages::calculator.index')
            ->set('printer_id', $printer->id)
            ->set('lines.0.material_id', $material->id)
            ->set('lines.0.grams', '300')
            ->set('print_hours', '7')
            ->set('print_minutes', '0')
            ->set('plates', '1');

        $this->assertSame(23.52, round($component->instance()->result['final_price'], 2));

        $component->call('selectMargin', 70);
        $this->assertSame(39.20, round($component->instance()->result['final_price'], 2));

        $component->set('custom_price', '30');
        $this->assertSame(30.0, $component->instance()->result['final_price']);
    }

    public function test_missing_material_price_is_estimated_from_similar_products(): void
    {
        $this->actingAs(User::factory()->create());
        Material::create(['name' => 'Bambu Lab PLA Basic Black', 'brand' => 'Bambu Lab', 'type' => 'PLA', 'price_per_kg' => 8]);
        Material::create(['name' => 'Bambu Lab PLA Pure White', 'brand' => 'Bambu Lab', 'type' => 'PLA Pure', 'price_per_kg' => 9]);
        Material::create(['name' => 'Sovol PLA Black', 'brand' => 'Sovol', 'type' => 'PLA', 'price_per_kg' => 20]);
        $matte = Material::create(['name' => 'Bambu Lab Matte PLA Dark Green', 'brand' => 'Bambu Lab', 'type' => 'Matte PLA']);
        $charcoal = Material::create(['name' => 'Bambu Lab PLA Matte Charcoal', 'brand' => 'Bambu Lab', 'type' => 'PLA Matte', 'price_per_kg' => 10]);

        // sama tootja ja sama tüüp („Matte PLA“ = „PLA Matte“)
        $this->assertSame(10.0, $matte->estimatedPricePerKg()['price']);

        $charcoal->update(['price_per_kg' => null]);
        // siis sama tootja PLA keskmine: (8 + 9) / 2, mitte Sovol
        $this->assertSame(8.5, $matte->fresh()->estimatedPricePerKg()['price']);

        $component = Livewire::test('pages::calculator.index')
            ->set('lines.0.material_id', $matte->id)
            ->set('lines.0.grams', '1000');

        $this->assertGreaterThan(0, $component->instance()->result['material']);
        $component->assertSee('kilohind puudub, arvestatud 8,50 €/kg');
    }

    public function test_parts_on_separate_plates_are_one_set_for_the_customer(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::createWithNumber(['customer_id' => Customer::create(['name' => 'Klient'])->id, 'title' => 'Hoidja', 'received_at' => now()]);

        $component = Livewire::test('pages::calculator.index')
            ->call('importSlice', $this->sliceInfo(), null, 'detailid.3mf')
            ->call('importAs', 'set')
            ->assertSet('quantity', '1')
            ->assertSet('parts_per_unit', '75')
            ->call('importAs', 'pieces')
            ->assertSet('quantity', '75')
            ->assertSet('parts_per_unit', '1')
            ->call('importAs', 'set')
            ->set('order_id', $order->id)
            ->set('item_name', 'Tahvelarvuti hoidja')
            ->call('saveToOrder');

        $item = $order->items()->first();
        $this->assertSame(1, $item->quantity);
        $this->assertSame(75, $item->parts_per_unit);
        $this->assertSame(75, $item->partsTotal());
    }
}
