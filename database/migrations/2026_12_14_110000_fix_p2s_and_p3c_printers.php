<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * P2S tööala ja P3S → P3C (õige mudel) koos tööalaga, juhul kui algandmed on juba sisestatud.
     */
    public function up(): void
    {
        DB::table('printers')
            ->where('name', 'Bambu Lab P2S')
            ->whereNull('build_x')
            ->update(['build_x' => 256, 'build_y' => 256, 'build_z' => 256, 'updated_at' => now()]);

        DB::table('printers')
            ->where('name', 'Bambu Lab P3S')
            ->update([
                'name' => 'Bambu Lab P3C',
                'model' => 'P3C',
                'build_x' => 256,
                'build_y' => 256,
                'build_z' => 260,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        //
    }
};
