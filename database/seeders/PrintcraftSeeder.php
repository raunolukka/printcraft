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
    /** Materjal => Bambu Studio filamendiprofiil */
    private const FILAMENTS = [
        'PLA' => 'Bambu PLA Basic',
        'PETG' => 'Bambu PETG Basic',
        'ABS' => 'Bambu ABS',
        'ASA' => 'Bambu ASA',
        'TPU' => 'Bambu TPU for AMS',
        'PC' => 'Bambu PC',
        'PA6-CF' => 'Bambu PA6-CF',
        'PLA-CF' => 'Bambu PLA-CF',
        'PPS-CF' => 'Bambu PPS-CF',
        'PVA' => 'Bambu PVA',
    ];

    public function run(): void
    {
        PricingSetting::current();

        // Tööala (mm) tootja andmetel. H2D: kahe düüsi kogu tööala.
        // Võimsus: keskmine PLA printimisel. Bambu (v.a P3C) tootja mõõtmised, P3C, K2 Plus ja SV08 Max hinnang.
        $printers = [
            ['name' => 'Bambu Lab H2D', 'model' => 'H2D', 'build' => [350, 320, 325], 'watts' => 200],
            ['name' => 'Bambu Lab H2S #1', 'model' => 'H2S', 'build' => [340, 320, 340], 'watts' => 200],
            ['name' => 'Bambu Lab H2S #2', 'model' => 'H2S', 'build' => [340, 320, 340], 'watts' => 200],
            ['name' => 'Bambu Lab P1S', 'model' => 'P1S', 'build' => [256, 256, 256], 'watts' => 105],
            ['name' => 'Bambu Lab P2S', 'model' => 'P2S', 'build' => [256, 256, 256], 'watts' => 200],
            ['name' => 'Bambu Lab P3C', 'model' => 'P3C', 'build' => [256, 256, 260], 'watts' => 200],
            ['name' => 'Creality K2 Plus', 'model' => 'K2 Plus', 'build' => [350, 350, 350], 'watts' => 300],
            ['name' => 'Sovol SV08 Max', 'model' => 'SV08 Max', 'build' => [500, 500, 500], 'watts' => 400],
        ];

        foreach ($printers as $printer) {
            Printer::firstOrCreate(
                ['name' => $printer['name']],
                [
                    'model' => $printer['model'],
                    'slicer_engine' => in_array($printer['model'], ['K2 Plus', 'SV08 Max'], true) ? 'orca' : 'bambu',
                    'slicer_profile' => match ($printer['model']) {
                        'K2 Plus' => 'Creality K2 Plus 0.4 nozzle',
                        'SV08 Max' => 'Sovol SV08 MAX 0.4 nozzle',
                        default => "Bambu Lab {$printer['model']} 0.4 nozzle",
                    },
                    'build_x' => $printer['build'][0],
                    'build_y' => $printer['build'][1],
                    'build_z' => $printer['build'][2],
                    'power_watts' => $printer['watts'],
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
                [
                    'type' => $name,
                    'description' => $description,
                    'slicer_filament' => self::FILAMENTS[$name] ?? null,
                    'price_per_kg' => $price,
                    'stock_rolls' => in_array($name, ['ASA', 'PA6-CF', 'PPS-CF'], true) ? 0 : 1,
                ],
            );
        }
    }
}
