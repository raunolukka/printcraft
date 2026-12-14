<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Keskmine võimsus PLA printimisel (230 V).
     * Bambu Lab: tootja wiki mõõtmised. P3C, K2 Plus ja SV08 Max: hinnang, tootja keskmist ei avalda.
     * Muudetakse ainult printereid, millel on veel vaikeväärtus 200 W.
     */
    public function up(): void
    {
        $watts = [
            'Bambu Lab H2D' => 200,
            'Bambu Lab H2S #1' => 200,
            'Bambu Lab H2S #2' => 200,
            'Bambu Lab P1S' => 105,
            'Bambu Lab P2S' => 200,
            'Bambu Lab P3C' => 200,
            'Creality K2 Plus' => 300,
            'Sovol SV08 Max' => 400,
        ];

        foreach ($watts as $name => $value) {
            DB::table('printers')
                ->where('name', $name)
                ->where('power_watts', 200)
                ->update(['power_watts' => $value, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        //
    }
};
