<?php

namespace Tests\Feature;

use App\Enums\OrderSource;
use App\Models\Customer;
use App\Models\Material;
use App\Models\MaterialBarcode;
use App\Models\Order;
use App\Models\PurchaseInvoice;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Stock\InvoiceImporter;
use App\Support\Stock\ProductKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MaterialBarcodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_key_ignores_spelling_differences(): void
    {
        $key = ProductKey::of('Bambu Lab', 'PLA Pure', 'Absolute Black', 1000);

        $this->assertSame($key, ProductKey::of('Bambu', 'PLA pure', 'absolute black', 1000));
        $this->assertSame(
            ProductKey::of('Bambu Lab', 'PLA Matte', 'Grass Green', 1000),
            ProductKey::of('Bambu', 'Matte PLA', 'Grass green', 1000),
        );
        $this->assertSame(ProductKey::of('Bambu Lab', 'PETG Basic', 'Black', 1000), ProductKey::of('Bambu', 'PETG', 'must', 1000));
        $this->assertSame(ProductKey::of('Bambu Lab', 'PLA Pure', 'Pure White', 1000), ProductKey::of('Bambu Lab', 'PLA Pure', 'White', 1000));
        $this->assertSame(ProductKey::of('Bambu Lab', 'PETG-HF', 'Gray', 1000), ProductKey::of('Bambu Lab', 'PETG HF', 'hall', 1000));

        // Teine materjal, värv või rulli suurus on teine toode
        $this->assertNotSame($key, ProductKey::of('Bambu Lab', 'PLA Basic', 'Black', 1000));
        $this->assertNotSame($key, ProductKey::of('Bambu Lab', 'PLA Pure', 'White', 1000));
        $this->assertNotSame($key, ProductKey::of('Bambu Lab', 'PLA Pure', 'Absolute Black', 250));
        $this->assertNull(ProductKey::of(null, 'PLA', 'must', 1000));
    }

    public function test_product_can_have_several_codes(): void
    {
        $material = Material::create(['brand' => 'Bambu Lab', 'type' => 'PLA Pure', 'color_name' => 'White', 'ean' => '6937285512529']);
        $material->addBarcode('6937285512536');

        $this->assertSame(2, $material->barcodes()->count());
        $this->assertTrue($material->is(Material::findByEan('6937285512529')));
        $this->assertTrue($material->is(Material::findByEan('6937285512536')));
        $this->assertSame('6937285512529, 6937285512536', $material->fresh()->codesLabel());

        $other = Material::create(['brand' => 'Bambu Lab', 'type' => 'PLA Basic', 'color_name' => 'Black']);
        $this->expectExceptionMessage('on juba tootel Bambu Lab PLA Pure White');
        $other->addBarcode('6937285512536');
    }

    public function test_unknown_code_can_be_added_to_existing_product(): void
    {
        $this->actingAs(User::factory()->create());
        $material = Material::create(['brand' => 'Bambu Lab', 'type' => 'PLA Pure', 'color_name' => 'White', 'ean' => '6937285512529']);

        Livewire::test('pages::materials.index')
            ->call('lookup', '6937285512536')
            ->assertSet('scannedId', null)
            ->assertSee('Kas see on laos oleva toote teine kood?')
            ->set('attachTo', (string) $material->id)
            ->call('attachCode')
            ->assertHasNoErrors()
            ->assertSet('scannedId', $material->id)
            // Järgmisel skannimisel tunneb ära
            ->call('lookup', '6937285512536')
            ->assertSet('scannedId', $material->id);

        $this->assertSame(1, Material::count());
    }

    public function test_same_product_is_not_created_twice(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $material = Material::create(['brand' => 'Bambu Lab', 'type' => 'PLA Pure', 'color_name' => 'White', 'ean' => '6937285512529']);
        $material->adjustStock(2);

        $component = Livewire::test('pages::materials.index')
            ->call('lookup', '6937285512536')
            ->set('brand', 'Bambu')
            ->set('type', 'PLA pure')
            ->set('color_name', 'Pure White')
            ->set('initial_rolls', '4')
            ->call('save')
            ->assertHasErrors('duplicate')
            ->assertSet('duplicateId', $material->id)
            ->assertSee('Sama toode on juba laos');

        $this->assertSame(1, Material::count());

        $component->call('useDuplicate')->assertSet('scannedId', $material->id);

        $material->refresh();
        $this->assertSame(6, $material->stock_rolls);
        $this->assertSame(1, Material::count());
        $this->assertTrue($material->is(Material::findByEan('6937285512536')));
    }

    public function test_duplicates_are_merged_into_one(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // Vana olukord: sama toode kahe reana (teine sai nime lõppu „1000 g“)
        $keep = Material::create(['brand' => 'Bambu Lab', 'type' => 'PLA Pure', 'color_name' => 'White', 'ean' => '6937285512529']);
        $copy = Material::create(['brand' => 'Bambu Lab', 'type' => 'PLA Pure', 'color_name' => 'White', 'ean' => '6937285512536']);
        $this->assertSame('Bambu Lab PLA Pure White 1000 g', $copy->name);
        $keep->adjustStock(2);
        $copy->adjustStock(4, $user, 'Lattu', 30.0);

        $customer = Customer::create(['name' => 'Klient', 'is_company' => false, 'language' => 'et']);
        $order = Order::createWithNumber(['customer_id' => $customer->id, 'title' => 'Detailid', 'source' => OrderSource::Email, 'received_at' => now()]);
        $item = $order->items()->create([
            'name' => 'Detail', 'quantity' => 1, 'materials' => 'PLA', 'cost' => 1, 'total_price' => 2,
            'print_minutes' => 10, 'plates' => 1, 'grams' => 10,
            'calculation' => ['lines' => [['material_id' => $keep->id, 'grams' => '10']]],
        ]);

        $component = Livewire::test('pages::materials.index')
            ->assertSee('Topelttooted (1)')
            ->call('mergeDuplicates', $copy->id);

        $this->assertModelMissing($keep);
        $copy->refresh();
        $this->assertSame('Bambu Lab PLA Pure White', $copy->name);
        $this->assertSame(6, $copy->stock_rolls);
        $this->assertSame(2, $copy->barcodes()->count());
        $this->assertSame('30.00', $copy->price_per_kg);
        $this->assertSame(0, StockMovement::where('material_id', $keep->id)->count());
        $this->assertSame($copy->id, $item->fresh()->calculation['lines'][0]['material_id']);

        $component->assertDontSee('Topelttooted (');
    }

    public function test_editing_into_an_existing_product_offers_merge(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $black = Material::create(['brand' => 'Bambu Lab', 'type' => 'PETG Basic', 'color_name' => 'Black', 'ean' => '6975337037330']);
        $other = Material::create(['brand' => 'Bambu Lab', 'type' => 'PETG Basic', 'color_name' => 'must', 'description' => 'autodele']);
        $other->adjustStock(3);

        Livewire::test('pages::materials.index')
            ->call('edit', $other->id)
            ->call('save')
            ->assertHasErrors('duplicate')
            ->assertSet('duplicateId', $black->id)
            ->call('useDuplicate');

        $this->assertModelMissing($other);
        $this->assertSame(3, $black->fresh()->stock_rolls);
        $this->assertSame('autodele', $black->fresh()->description);
    }

    public function test_code_can_be_added_and_removed_in_edit_form(): void
    {
        $this->actingAs(User::factory()->create());
        $material = Material::create(['brand' => 'Bambu Lab', 'type' => 'ASA', 'color_name' => 'White', 'ean' => '6937285512529']);

        $component = Livewire::test('pages::materials.index')
            ->call('edit', $material->id)
            ->assertSet('ean', '')
            ->set('ean', '6937285512536')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(2, $material->barcodes()->count());

        $first = MaterialBarcode::where('ean', '6937285512529')->firstOrFail();
        $component->call('edit', $material->id)->call('removeCode', $first->id);

        $this->assertSame(['6937285512536'], $material->barcodes()->pluck('ean')->all());
    }

    public function test_invoice_line_finds_product_with_other_spelling(): void
    {
        $scanned = Material::create(['brand' => 'Bambu', 'type' => 'PLA', 'color_name' => 'must']);

        $this->assertTrue($scanned->is(InvoiceImporter::match('A00-K0', 'PLA Basic', 'Black', 1000)));
        $this->assertNull(InvoiceImporter::match('A00-K0', 'PLA Basic', 'Black', 250));
        $this->assertSame(0, PurchaseInvoice::count());
    }

    public function test_new_product_can_start_from_similar_one(): void
    {
        $this->actingAs(User::factory()->create());
        $template = Material::create([
            'brand' => 'Bambu Lab', 'type' => 'PETG HF', 'color_name' => 'Black', 'roll_grams' => 1000,
            'price_per_kg' => 14.5, 'description' => 'autodele', 'ean' => '6937285512529',
        ]);

        Livewire::test('pages::materials.index')
            ->call('lookup', '6937285512536')
            ->assertSee('Sarnane toode laos')
            ->assertSee('<option value="Black">', false)
            ->assertSee('<option value="autodele">', false)
            ->call('useTemplate', $template->id)
            ->assertSet('brand', 'Bambu Lab')
            ->assertSet('type', 'PETG HF')
            ->assertSet('roll_price', '14.50')
            ->assertSet('description', 'autodele')
            ->assertSet('color_name', '')
            ->assertSet('ean', '6937285512536')
            ->set('color_name', 'Red')
            ->set('initial_rolls', '2')
            ->call('save')
            ->assertHasNoErrors();

        $red = Material::findByEan('6937285512536');
        $this->assertSame('Bambu Lab PETG HF Red', $red->name);
        $this->assertSame('autodele', $red->description);
        $this->assertSame(2, $red->stock_rolls);
        $this->assertSame('14.50', $red->price_per_kg);
    }

    public function test_stock_list_can_be_searched(): void
    {
        $this->actingAs(User::factory()->create());
        Material::create(['brand' => 'Creality', 'type' => 'CR-TPU', 'color_name' => 'Black', 'price_per_kg' => 20]);
        Material::create(['brand' => 'Creality', 'type' => 'Hyper PC', 'color_name' => 'Transparent', 'price_per_kg' => 30]);
        Material::create(['brand' => 'Bambu Lab', 'type' => 'TPU 95A', 'color_name' => 'White', 'price_per_kg' => 35]);

        Livewire::test('pages::materials.index')
            ->set('filter', 'tpu must')
            ->assertSee('Creality CR-TPU Black')
            ->assertDontSee('Bambu Lab TPU 95A White')
            ->assertDontSee('Creality Hyper PC Transparent')
            ->set('filter', 'hyper pc')
            ->assertSee('Creality Hyper PC Transparent')
            ->assertDontSee('Creality CR-TPU Black')
            ->set('filter', 'nailon')
            ->assertSee('ei leitud');
    }

    public function test_manufacturer_code_128_is_accepted(): void
    {
        $this->assertSame('011303005031703', \App\Support\Stock\Ean::normalize('011303005031703'));
        $this->assertSame('BA625500276', \App\Support\Stock\Ean::normalize('ba625500276'));
        $this->assertNull(\App\Support\Stock\Ean::normalize('123456789'));
        $this->assertNull(\App\Support\Stock\Ean::normalize('abcdefgh'));

        $this->actingAs(User::factory()->create());
        $asa = Material::create(['brand' => 'Inslogic', 'type' => 'ASA', 'color_name' => 'White', 'ean' => '011303005031703', 'price_per_kg' => 20]);

        Livewire::test('pages::materials.index')
            ->call('lookup', '011303005031703')
            ->assertHasNoErrors()
            ->assertSet('scannedId', $asa->id);
    }
}
