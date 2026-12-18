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
            // bambu = Bambu Studio, orca = OrcaSlicer
            $table->string('slicer_engine', 10)->nullable()->after('model');
        });

        DB::table('printers')->whereNotNull('slicer_profile')->update(['slicer_engine' => 'bambu']);

        $orca = [
            'K2 Plus' => 'Creality K2 Plus 0.4 nozzle',
            'SV08 Max' => 'Sovol SV08 MAX 0.4 nozzle',
        ];
        foreach ($orca as $model => $profile) {
            DB::table('printers')->where('model', $model)->whereNull('slicer_profile')
                ->update(['slicer_engine' => 'orca', 'slicer_profile' => $profile]);
        }
    }

    public function down(): void
    {
        Schema::table('printers', fn (Blueprint $table) => $table->dropColumn('slicer_engine'));
    }
};
