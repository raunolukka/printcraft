<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Material;
use App\Models\Order;
use App\Models\Printer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WallLettersTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_offers_fonts_printers_and_materials(): void
    {
        $this->actingAs(User::factory()->create());
        Printer::create(['name' => 'Bambu Lab H2D', 'build_x' => 325, 'build_y' => 320]);
        Material::create(['name' => 'Bambu Lab PETG Basic Black', 'type' => 'PETG', 'price_per_kg' => 8]);
        Material::create(['brand' => 'Bambu Lab', 'type' => 'Support for PLA/PETG', 'color_name' => 'Nature', 'price_per_kg' => 8]);
        Material::create(['brand' => 'Bambu Lab', 'type' => 'TPU 95A HF', 'color_name' => 'Black', 'price_per_kg' => 24]);

        $this->get(route('wall-letters.index'))
            ->assertOk()
            ->assertSee('Seinatähed')
            ->assertSee('DMSerifDisplay-Regular.ttf')
            ->assertSee('Lobster')
            ->assertSee('Paigaldusšabloon (PDF)')
            ->assertSee('Bambu Lab H2D (325×320)')
            ->assertDontSee('Support for PLA/PETG')
            ->assertDontSee('TPU 95A HF');

        foreach (config('printcraft.wall_letters.fonts') as $font) {
            $this->assertFileExists(public_path('fonts/wall-letters/'.$font['file']));
        }
    }

    public function test_letters_are_added_to_an_order_as_one_set(): void
    {
        $this->actingAs(User::factory()->create());
        $material = Material::create(['name' => 'Bambu Lab PETG Basic Black', 'type' => 'PETG', 'price_per_kg' => 8]);
        $order = Order::createWithNumber(['customer_id' => Customer::create(['name' => 'Mari'])->id, 'title' => 'Seinakiri', 'received_at' => now()]);

        Livewire::test('pages::wall-letters.index')
            ->set('order_id', $order->id)
            ->call('addToOrder', [
                'text' => 'Kodu', 'font' => 'serif', 'height' => 150, 'thickness' => 10, 'recess' => true,
                'letters' => 4, 'pieces' => 4, 'grams' => 160, 'material_id' => $material->id,
                'material_cost' => 1.28, 'price_per_letter' => 4.8, 'width' => 420,
            ])
            ->assertHasNoErrors()
            ->assertRedirect(route('orders.show', $order));

        $item = $order->items()->first();
        $this->assertSame('Seinatähed „Kodu“', $item->name);
        $this->assertSame(1, $item->quantity);
        $this->assertSame(4, $item->parts_per_unit);
        $this->assertSame('19.20', $item->total_price);
        $this->assertFalse($item->isManual());
        $this->assertStringContainsString('15 cm', $item->materials);
    }

    public function test_unknown_font_is_refused(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::createWithNumber(['customer_id' => Customer::create(['name' => 'Mari'])->id, 'title' => 'Seinakiri', 'received_at' => now()]);

        Livewire::test('pages::wall-letters.index')
            ->set('order_id', $order->id)
            ->call('addToOrder', ['text' => 'X', 'font' => 'comic', 'height' => 150, 'thickness' => 10, 'letters' => 1, 'pieces' => 1, 'grams' => 1, 'price_per_letter' => 1])
            ->assertHasErrors('font');

        $this->assertSame(0, $order->items()->count());
    }
}
