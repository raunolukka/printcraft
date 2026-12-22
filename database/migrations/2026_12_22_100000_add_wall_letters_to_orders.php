<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Veebivormist tulnud seinatähtede päringu valikud (tekst, kiri, kõrgus, värv),
     * et generaatori saaks tellimuse lehelt nendega avada.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->json('wall_letters')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('wall_letters');
        });
    }
};
