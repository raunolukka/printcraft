<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\User;
use App\Support\Stock\StockListImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StockListImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_is_read_and_matched_with_stock(): void
    {
        $existing = Material::create(['brand' => 'Creality', 'type' => 'CR-TPU', 'color_name' => 'Black']);

        $rows = StockListImport::parse(implode("\n", [
            '# karbid riiulil',
            'Tootja; Materjal; Värv; Rulle; Kaal',
            'Creality; Hyper PC; Transparent; 3; 1.0kg',
            "Creality\tCR-TPU\tmust\t2\t1 kg",
            'Bambu Lab | PLA Basic | Jade White | 1 | 1000 | 6975337037330 | 15,90',
            'Creality; ; Black; 1',
            'eSun; PLA+; White; 1; 750 g; 1234567890123',
        ]));

        $this->assertCount(5, $rows);

        $this->assertSame('Creality Hyper PC Transparent', $rows[0]['name']);
        $this->assertSame(3, $rows[0]['rolls']);
        $this->assertSame(1000, $rows[0]['grams']);
        $this->assertNull($rows[0]['match_id']);

        // „must“ = „Black“: läheb olemasolevale tootele
        $this->assertSame($existing->id, $rows[1]['match_id']);
        $this->assertSame(2, $rows[1]['rolls']);

        $this->assertSame('6975337037330', $rows[2]['ean']);
        $this->assertSame(15.9, $rows[2]['price']);
        $this->assertSame('#ffffff', $rows[2]['hex']);

        $this->assertSame('Tootja või materjal puudub.', $rows[3]['error']);
        $this->assertSame(750, $rows[4]['grams']);
        $this->assertStringContainsString('ei ole korrektne triipkood', $rows[4]['error']);
    }

    public function test_confirmed_list_goes_to_stock(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $existing = Material::create(['brand' => 'Creality', 'type' => 'CR-TPU', 'color_name' => 'Black']);
        $existing->adjustStock(1);

        Livewire::test('pages::materials.index')
            ->call('openImport')
            ->set('importText', "Creality; Hyper PC; Transparent; 3; 1 kg\nCreality; CR-TPU; must; 2\nCreality; Hyper PC; Transparent; 1\nCreality; Hyper PLA; Red; 4")
            ->call('previewImport')
            ->assertSee('uus toode')
            ->assertSee('olemas:')
            ->assertSee('sama uus toode, mis rida 1')
            // Punane jääb välja
            ->set('importSkip.4', true)
            ->call('confirmImport')
            ->assertSet('importRows', []);

        $this->assertSame(3, $existing->fresh()->stock_rolls);

        // Sama uus toode nimekirjas kaks korda: üks toode, rullid kokku
        $pc = Material::where('name', 'Creality Hyper PC Transparent')->sole();
        $this->assertSame(4, $pc->stock_rolls);
        $this->assertNull(Material::where('type', 'Hyper PLA')->first());
        $this->assertSame('Nimekirjast', $pc->movements()->first()->note);
    }

    public function test_empty_list_is_refused(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::materials.index')
            ->call('openImport')
            ->set('importText', "# ainult kommentaar\n")
            ->call('previewImport')
            ->assertHasErrors('importText');
    }

    public function test_inventory_sets_counted_stock_and_can_zero_the_rest(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $black = Material::create(['brand' => 'Bambu Lab', 'type' => 'PETG Basic', 'color_name' => 'Black']);
        $black->adjustStock(14);
        $orange = Material::create(['brand' => 'Bambu Lab', 'type' => 'PETG Basic', 'color_name' => 'Orange']);
        $orange->adjustStock(3);

        Livewire::test('pages::materials.index')
            ->call('openImport')
            ->set('importInventory', true)
            ->set('importText', "Bambu Lab; PETG Basic; Black; 5\nBambu Lab; PETG Basic; Black; 3\nCreality; CR-TPU; White; 1")
            ->call('previewImport')
            ->assertSee('laos 14')
            ->assertSee('loetakse kokku reaga 1')
            ->assertSee('Nulli tooted, mida nimekirjas pole (1 toodet, 3 rulli)')
            ->set('importZeroOthers', true)
            ->call('confirmImport');

        $this->assertSame(8, $black->fresh()->stock_rolls);
        $this->assertSame(0, $orange->fresh()->stock_rolls);
        $this->assertSame(1, Material::where('name', 'Creality CR-TPU White')->sole()->stock_rolls);
        $this->assertSame('Inventuur', $black->movements()->first()->note);
        $this->assertSame(-6, $black->movements()->first()->change);
    }
}
