<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transport on tellimuse (ja pakkumise) eraldi summa, mitte detail.
 * Detailil on „detaile ühes tükis“: komplekt, mis prinditakse mitmest osast, on kliendile 1 tk.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('shipping_price', 10, 2)->nullable()->after('delivery_method');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('parts_per_unit')->default(1)->after('quantity');
        });

        Schema::table('quotes', function (Blueprint $table) {
            $table->decimal('shipping', 10, 2)->nullable()->after('total');
        });
    }

    public function down(): void
    {
        Schema::table('quotes', fn (Blueprint $table) => $table->dropColumn('shipping'));
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('parts_per_unit'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('shipping_price'));
    }
};
