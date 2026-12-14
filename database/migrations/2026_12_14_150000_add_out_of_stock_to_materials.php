<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            $table->boolean('out_of_stock')->default(false)->after('price_per_kg');
        });

        // Exceli "Filamendid laos" järgi: ASA kogus 0, PA6-CF ja PPS-CF puuduvad nimekirjast
        DB::table('materials')
            ->whereIn('name', ['ASA', 'PA6-CF', 'PPS-CF'])
            ->update(['out_of_stock' => true]);
    }

    public function down(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            $table->dropColumn('out_of_stock');
        });
    }
};
