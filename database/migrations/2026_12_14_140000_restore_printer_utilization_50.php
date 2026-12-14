<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Hõivatus tagasi 50% peale, et tunnihind jääks samaks nagu Exceli arvutuses (töötav hinnastus).
     */
    public function up(): void
    {
        DB::table('printers')
            ->where('utilization_percent', 20)
            ->update(['utilization_percent' => 50, 'updated_at' => now()]);
    }

    public function down(): void
    {
        //
    }
};
