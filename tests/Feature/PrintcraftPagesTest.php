<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\PricingSetting;
use App\Models\Printer;
use App\Models\User;
use Database\Seeders\PrintcraftSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PrintcraftPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        foreach (['printers.index', 'materials.index', 'parameters.edit'] as $route) {
            $this->get(route($route))->assertRedirect(route('login'));
        }
    }

    public function test_pages_render_for_logged_in_user(): void
    {
        $this->seed(PrintcraftSeeder::class);
        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard'))->assertOk()->assertSee('Vajab tähelepanu');
        $this->get(route('printers.index'))->assertOk()->assertSee('Bambu Lab H2D');
        $this->get(route('materials.index'))->assertOk()->assertSee('PETG');
        $this->get(route('parameters.edit'))->assertOk()->assertSee('Hinnaparameetrid');
    }

    public function test_seeder_can_run_twice_without_duplicates(): void
    {
        $this->seed(PrintcraftSeeder::class);
        $this->seed(PrintcraftSeeder::class);

        $this->assertSame(8, Printer::count());
        $this->assertSame(10, Material::count());
        $this->assertSame(1, PricingSetting::count());
    }

    public function test_printer_can_be_added(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::printers.index')
            ->set('name', 'Test printer')
            ->set('purchase_price', '2000')
            ->set('annual_maintenance', '150')
            ->set('utilization_percent', '50')
            ->call('save')
            ->assertHasNoErrors();

        $printer = Printer::where('name', 'Test printer')->firstOrFail();
        $this->assertSame('2000.00', $printer->purchase_price);
        $this->assertSame(0.32, round($printer->hourlyRate(), 2));
    }

    public function test_material_name_must_be_unique(): void
    {
        $this->actingAs(User::factory()->create());
        Material::create(['name' => 'PLA', 'price_per_kg' => 25]);

        Livewire::test('pages::materials.index')
            ->set('name', 'PLA')
            ->call('save')
            ->assertHasErrors(['name' => 'unique']);
    }

    public function test_material_stock_can_be_toggled(): void
    {
        $this->actingAs(User::factory()->create());
        $material = Material::create(['name' => 'PETG', 'price_per_kg' => 25]);

        Livewire::test('pages::materials.index')
            ->call('toggleStock', $material->id)
            ->assertSee('Pole laos');

        $this->assertTrue($material->fresh()->out_of_stock);
    }

    public function test_parameters_can_be_saved(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::parameters.edit')
            ->set('labor_rate', '40')
            ->set('modeling_rate', '45')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('40.00', PricingSetting::current()->labor_rate);
        $this->assertSame('45.00', PricingSetting::current()->modeling_rate);
    }
}
