<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\PricingSetting;
use App\Models\Printer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransferDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_printers_and_pricing_move_but_materials_do_not(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'siire');

        PricingSetting::current()->update(['labor_rate' => 42, 'company_name' => 'Printcraft']);
        Printer::create(['name' => 'Creality K2 Plus', 'slicer_engine' => 'orca', 'slicer_profile' => 'Creality K2 Plus 0.4 nozzle', 'purchase_price' => 1500, 'lifetime_years' => 3, 'utilization_percent' => 50, 'power_watts' => 300]);
        Material::create(['name' => 'PETG', 'price_per_kg' => 25]);

        $this->artisan('printcraft:siire', ['suund' => 'eksport', 'fail' => $file])->assertSuccessful();

        // Teine andmebaas: olemasolev sama nimega printer uueneb, materjale ei tule
        Printer::query()->delete();
        Material::query()->delete();
        PricingSetting::current()->update(['labor_rate' => 10]);
        Printer::create(['name' => 'Creality K2 Plus', 'purchase_price' => 1, 'lifetime_years' => 1, 'utilization_percent' => 10, 'power_watts' => 1]);

        $this->artisan('printcraft:siire', ['suund' => 'import', 'fail' => $file])->assertSuccessful();

        $this->assertSame(1, Printer::count());
        $printer = Printer::first();
        $this->assertSame('1500.00', $printer->purchase_price);
        $this->assertSame('orca', $printer->slicer_engine);
        $this->assertSame('42.00', PricingSetting::current()->labor_rate);
        $this->assertSame('Printcraft', PricingSetting::current()->company_name);
        $this->assertSame(0, Material::count());

        unlink($file);
    }

    public function test_wrong_file_is_refused(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'siire');
        file_put_contents($file, '{"foo":1}');

        $this->artisan('printcraft:siire', ['suund' => 'import', 'fail' => $file])->assertFailed();

        unlink($file);
    }
}
