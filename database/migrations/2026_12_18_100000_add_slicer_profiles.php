<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('printers', function (Blueprint $table) {
            $table->string('slicer_profile')->nullable()->after('model');
        });

        Schema::table('materials', function (Blueprint $table) {
            $table->string('slicer_filament')->nullable()->after('description');
        });

        // Bambu printerid: süsteemiprofiil mudeli järgi (0,4 mm düüs)
        foreach (['H2D', 'H2S', 'P1S', 'P2S', 'P3C'] as $model) {
            DB::table('printers')->where('model', $model)->whereNull('slicer_profile')
                ->update(['slicer_profile' => "Bambu Lab {$model} 0.4 nozzle"]);
        }

        $filaments = [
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

        foreach ($filaments as $name => $filament) {
            DB::table('materials')->where('name', $name)->whereNull('slicer_filament')
                ->update(['slicer_filament' => $filament]);
        }
    }

    public function down(): void
    {
        Schema::table('printers', fn (Blueprint $table) => $table->dropColumn('slicer_profile'));
        Schema::table('materials', fn (Blueprint $table) => $table->dropColumn('slicer_filament'));
    }
};
