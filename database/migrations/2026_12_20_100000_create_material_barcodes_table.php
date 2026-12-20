<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ühel tootel võib olla mitu triipkoodi (rulliga ja täitepakk, uus pakend, tootja oma kood).
 * Senine materials.ean läheb uude tabelisse.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_barcodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained()->cascadeOnDelete();
            // EAN või tootja oma kood (Code 128)
            $table->string('ean', 32)->unique();
            $table->timestamps();
        });

        $now = now();
        DB::table('materials')->whereNotNull('ean')->orderBy('id')->get(['id', 'ean'])
            ->each(fn ($row) => DB::table('material_barcodes')->insert([
                'material_id' => $row->id,
                'ean' => $row->ean,
                'created_at' => $now,
                'updated_at' => $now,
            ]));

        Schema::table('materials', function (Blueprint $table) {
            $table->dropUnique(['ean']);
            $table->dropColumn('ean');
        });
    }

    public function down(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            $table->string('ean', 14)->nullable()->unique()->after('color_hex');
        });

        DB::table('material_barcodes')->orderBy('id')->get(['material_id', 'ean'])
            ->unique('material_id')
            ->each(fn ($row) => DB::table('materials')->where('id', $row->material_id)->update(['ean' => $row->ean]));

        Schema::dropIfExists('material_barcodes');
    }
};
