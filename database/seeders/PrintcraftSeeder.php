<?php

namespace Database\Seeders;

use App\Models\Material;
use App\Models\PricingSetting;
use App\Models\Printer;
use Illuminate\Database\Seeder;

/**
 * Printcrafti algandmed. Käivitamine uuesti ei tekita topelt ridu.
 * Ostuhinnad on tühjad, need sisestatakse rakenduses.
 */
class PrintcraftSeeder extends Seeder
{
    public function run(): void
    {
        PricingSetting::current();

        // Tööala (mm) on täidetud ainult mudelitel, mille mõõdud on teada. Ülejäänud kontrolli ja täida.
        $printers = [
            ['name' => 'Bambu Lab H2D', 'model' => 'H2D', 'build' => [350, 320, 325]],
            ['name' => 'Bambu Lab H2S #1', 'model' => 'H2S', 'build' => [340, 320, 340]],
            ['name' => 'Bambu Lab H2S #2', 'model' => 'H2S', 'build' => [340, 320, 340]],
            ['name' => 'Bambu Lab P1S', 'model' => 'P1S', 'build' => [256, 256, 256]],
            ['name' => 'Bambu Lab P2S', 'model' => 'P2S', 'build' => [null, null, null]],
            ['name' => 'Bambu Lab P3S', 'model' => 'P3S', 'build' => [null, null, null]],
            ['name' => 'Creality K2 Plus', 'model' => 'K2 Plus', 'build' => [350, 350, 350]],
            ['name' => 'Sovol SV08 Max', 'model' => 'SV08 Max', 'build' => [500, 500, 500]],
        ];

        foreach ($printers as $printer) {
            Printer::firstOrCreate(
                ['name' => $printer['name']],
                [
                    'model' => $printer['model'],
                    'build_x' => $printer['build'][0],
                    'build_y' => $printer['build'][1],
                    'build_z' => $printer['build'][2],
                ],
            );
        }

        // Hinnad Exceli arvutuse lehelt; tühjad hinnad tuleb sisestada
        $materials = [
            ['PLA', 'Prototüübid, dekoratiivsed detailid', 25.00],
            ['PETG', 'Igapäevane koormus, niiskuskindel', 25.00],
            ['ABS', 'Kuumakindel, tehnilised detailid', 25.00],
            ['ASA', 'Välistingimused, autod, UV-kindel', null],
            ['TPU', 'Painduvad detailid', 36.00],
            ['PA6-CF', 'Jäigad ja kerged tehnilised detailid', 50.00],
            ['PETG-CF', 'Jäigad detailid, matt pind', null],
            ['PLA-CF', 'Jäigad prototüübid, matt pind', null],
            ['PPS-CF', 'Kõrge temperatuuri ja keemiakindlusega detailid', null],
            ['PVA', 'Vees lahustuv tugimaterjal', null],
        ];

        foreach ($materials as [$name, $description, $price]) {
            Material::firstOrCreate(
                ['name' => $name],
                ['description' => $description, 'price_per_kg' => $price],
            );
        }
    }
}
