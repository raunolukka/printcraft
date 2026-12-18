<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Stock\Ean;
use App\Support\Stock\FilamentCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class StockTest extends TestCase
{
    use RefreshDatabase;

    public function test_ean_codes_are_checked_and_normalized(): void
    {
        $this->assertSame('4006381333931', Ean::normalize('4006381333931'));
        $this->assertSame('4006381333931', Ean::normalize(' 4 006381 333931 '));
        $this->assertNull(Ean::normalize('4006381333932'));
        $this->assertSame('0012345678905', Ean::normalize('012345678905'));
        $this->assertSame('96385074', Ean::normalize('96385074'));
        $this->assertNull(Ean::normalize('12345'));
        $this->assertNull(Ean::normalize(null));
    }

    public function test_stock_page_renders_for_logged_in_user(): void
    {
        $this->get(route('materials.index'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create());
        $this->get('/ladu')->assertOk()->assertSee('Skanni');
        $this->get('/materjalid')->assertRedirect('/ladu');
    }

    public function test_unknown_code_opens_form_and_saving_adds_rolls(): void
    {
        $user = User::factory()->create(['name' => 'Rauno']);
        $this->actingAs($user);

        Livewire::test('pages::materials.index')
            ->call('lookup', '6971234567895')
            ->assertSet('scannedId', null)
            ->assertSet('ean', '6971234567895')
            ->set('brand', 'Bambu')
            ->set('type', 'PETG')
            ->set('color_name', 'must')
            ->set('color_hex', '#1A1A1A')
            ->set('roll_grams', '1000')
            ->set('roll_price', '24.90')
            ->set('initial_rolls', '3')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Bambu PETG must');

        $material = Material::where('ean', '6971234567895')->firstOrFail();
        $this->assertSame('Bambu PETG must', $material->name);
        $this->assertSame('24.90', $material->price_per_kg);
        $this->assertSame('#1a1a1a', $material->color_hex);
        $this->assertSame(3, $material->stock_rolls);
        $this->assertFalse($material->out_of_stock);

        $movement = StockMovement::firstOrFail();
        $this->assertSame(3, $movement->change);
        $this->assertSame($user->id, $movement->user_id);
    }

    public function test_price_per_kg_comes_from_roll_price_and_weight(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::materials.index')
            ->call('create')
            ->set('brand', 'eSun')
            ->set('type', 'PLA')
            ->set('color_name', 'valge')
            ->set('roll_grams', '750')
            ->set('roll_price', '15')
            ->set('initial_rolls', '0')
            ->call('save')
            ->assertHasNoErrors();

        $material = Material::where('name', 'eSun PLA valge')->firstOrFail();
        $this->assertSame('20.00', $material->price_per_kg);
        $this->assertSame(15.0, $material->rollPrice());
        $this->assertTrue($material->out_of_stock);
        $this->assertNull($material->ean);
    }

    public function test_known_code_shows_product_and_buttons_change_stock(): void
    {
        $this->actingAs(User::factory()->create());
        $material = Material::create(['brand' => 'Bambu', 'type' => 'ASA', 'color_name' => 'hall', 'ean' => '4006381333931', 'price_per_kg' => 30]);
        $material->adjustStock(1);

        $component = Livewire::test('pages::materials.index')
            ->call('lookup', '4006381333931')
            ->assertSet('scannedId', $material->id)
            ->assertSee('Bambu ASA hall')
            ->call('adjust', $material->id, 1);

        $this->assertSame(2, $material->fresh()->stock_rolls);

        $component->call('adjust', $material->id, -1)->call('adjust', $material->id, -1);
        $this->assertSame(0, $material->fresh()->stock_rolls);
        $this->assertTrue($material->fresh()->out_of_stock);

        // Tühjast laost ei saa võtta
        $component->call('adjust', $material->id, -1);
        $this->assertSame(0, $material->fresh()->stock_rolls);

        // Ainult ±1
        $component->call('adjust', $material->id, 50);
        $this->assertSame(0, $material->fresh()->stock_rolls);
        $this->assertSame(4, StockMovement::count());
    }

    public function test_catalog_finds_manufacturer_color_from_estonian_name(): void
    {
        $dark = FilamentCatalog::search('Bambu', 'PETG HF', 'tumehall');
        $this->assertSame('Dark Gray', $dark[0]['color']);
        $this->assertSame('#515151', $dark[0]['hex']);
        $this->assertSame('Bambu Lab', $dark[0]['brand']);

        $this->assertSame([], FilamentCatalog::search('', 'PLA', 'must'));
        $this->assertNotEmpty(FilamentCatalog::search('esun', 'PLA+', 'valge'));
    }

    public function test_picking_manufacturer_color_fills_the_product(): void
    {
        $this->actingAs(User::factory()->create());

        // „PETG Basic“: Bambu nimekirjas on põhisari lihtsalt PETG
        Livewire::test('pages::materials.index')
            ->call('create')
            ->set('brand', 'Bambu')
            ->set('type', 'PETG Basic')
            ->set('color_name', 'Black')
            ->call('pickColor', 0)
            ->assertSet('brand', 'Bambu Lab')
            ->assertSet('type', 'PETG Basic')
            ->assertSet('color_name', 'Black')
            ->assertSet('color_hex', '#000000');

        $component = Livewire::test('pages::materials.index')
            ->call('create', '6975337037330')
            ->set('brand', 'Bambu')
            ->set('type', 'PETG HF')
            ->set('color_name', 'must')
            ->assertSee('Black');

        $component->call('pickColor', 0)
            ->assertSet('brand', 'Bambu Lab')
            ->assertSet('type', 'PETG HF')
            ->assertSet('color_name', 'Black')
            ->assertSet('color_hex', '#000000')
            ->set('roll_price', '25')
            ->call('save')
            ->assertHasNoErrors();

        $material = Material::where('ean', '6975337037330')->firstOrFail();
        $this->assertSame('Bambu Lab PETG HF Black', $material->name);
        $this->assertSame('#000000', $material->color_hex);
        $this->assertSame(['Generic PETG'], array_values(array_diff($material->slicerFilaments(), [null])));
    }

    public function test_bad_and_duplicate_codes_are_refused(): void
    {
        $this->actingAs(User::factory()->create());
        Material::create(['brand' => 'Bambu', 'type' => 'PLA', 'color_name' => 'must', 'ean' => '96385074']);

        Livewire::test('pages::materials.index')
            ->call('lookup', '4006381333932')
            ->assertHasErrors('code')
            ->call('create')
            ->set('brand', 'Bambu')
            ->set('type', 'PLA')
            ->set('color_name', 'punane')
            ->set('ean', '96385074')
            ->call('save')
            ->assertHasErrors(['ean' => 'unique']);
    }

    public function test_same_product_in_another_roll_size_gets_its_own_name(): void
    {
        $small = Material::create(['brand' => 'Bambu', 'type' => 'PLA', 'color_name' => 'must', 'roll_grams' => 1000]);
        $big = Material::create(['brand' => 'Bambu', 'type' => 'PLA', 'color_name' => 'must', 'roll_grams' => 2000]);

        $this->assertSame('Bambu PLA must', $small->name);
        $this->assertSame('Bambu PLA must 2000 g', $big->name);
    }

    public function test_price_is_average_of_priced_receipts(): void
    {
        $this->actingAs(User::factory()->create());
        $material = Material::create(['brand' => 'eSun', 'type' => 'PETG', 'color_name' => 'Black', 'price_per_kg' => 30]);

        // Hinnata vastuvõtt hinda ei muuda
        $material->adjustStock(1);
        $this->assertSame('30.00', $material->fresh()->price_per_kg);

        $material->adjustStock(2, null, 'Vastuvõtt', 20);
        $material->adjustStock(1, null, 'Vastuvõtt', 26);
        $material->adjustStock(-1);

        // (2 × 20 + 1 × 26) / 3 = 22
        $material->refresh();
        $this->assertSame('22.00', $material->price_per_kg);
        $this->assertTrue($material->hasPurchasePrice());

        // Vormist hinda üle ei kirjutata
        Livewire::test('pages::materials.index')
            ->call('edit', $material->id)
            ->assertSet('roll_price', '22.00')
            ->set('roll_price', '99')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('22.00', $material->fresh()->price_per_kg);
    }

    public function test_adjust_stock_refuses_negative(): void
    {
        $material = Material::create(['name' => 'PETG', 'type' => 'PETG']);

        $this->expectException(RuntimeException::class);
        $material->adjustStock(-1);
    }

    public function test_3mf_import_picks_product_by_type_and_color(): void
    {
        $this->actingAs(User::factory()->create());
        $white = Material::create(['brand' => 'Bambu', 'type' => 'PETG', 'color_name' => 'valge', 'color_hex' => '#ffffff', 'price_per_kg' => 25]);
        $black = Material::create(['brand' => 'Bambu', 'type' => 'PETG', 'color_name' => 'must', 'color_hex' => '#000000', 'price_per_kg' => 25]);
        $white->adjustStock(1);
        $black->adjustStock(1);

        $xml = '<?xml version="1.0" encoding="UTF-8"?><config><plate>'
            .'<metadata key="index" value="1"/><metadata key="prediction" value="3600"/><metadata key="weight" value="50"/>'
            .'<object identify_id="1" name="a" skipped="false"/>'
            .'<filament id="1" type="PETG" color="#000000FF" used_m="10" used_g="50"/>'
            .'</plate></config>';

        Livewire::test('pages::calculator.index')
            ->call('importSlice', $xml, null, 'detail.3mf')
            ->assertHasNoErrors()
            ->assertSet('lines.0.material_id', $black->id);
    }
}
