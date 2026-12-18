<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Materjal = filamendi toode (tootja, materjal, värv, EAN) oma kilohinna ja laoseisuga.
 * Laoseis on täisrullides. Iga muutus jääb ajalukku (stock_movements).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            $table->string('brand', 60)->nullable()->after('name');
            $table->string('type', 30)->nullable()->after('brand');
            $table->string('color_name', 40)->nullable()->after('type');
            $table->string('color_hex', 7)->nullable()->after('color_name');
            $table->string('ean', 14)->nullable()->unique()->after('color_hex');
            $table->unsignedSmallInteger('roll_grams')->default(1000)->after('price_per_kg');
            $table->unsignedInteger('stock_rolls')->default(0)->after('roll_grams');
        });

        // Senised materjalid on materjali tüübid (PLA, PETG, …). Kogust polnud, oli ainult „pole laos“.
        DB::table('materials')->update(['type' => DB::raw('name')]);
        DB::table('materials')->where('out_of_stock', false)->update(['stock_rolls' => 1]);

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->smallInteger('change');
            $table->unsignedInteger('stock_after');
            $table->string('note', 100)->nullable();
            $table->timestamps();

            $table->index(['material_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');

        Schema::table('materials', function (Blueprint $table) {
            $table->dropUnique(['ean']);
            $table->dropColumn(['brand', 'type', 'color_name', 'color_hex', 'ean', 'roll_grams', 'stock_rolls']);
        });
    }
};
