<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('printers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('model')->nullable();
            $table->decimal('purchase_price', 10, 2)->nullable();
            $table->decimal('extra_costs', 10, 2)->default(0);
            $table->decimal('annual_maintenance', 10, 2)->default(0);
            $table->decimal('lifetime_years', 4, 1)->default(3.0);
            $table->decimal('utilization_percent', 5, 2)->default(50.00);
            $table->unsignedInteger('power_watts')->default(200);
            $table->unsignedInteger('build_x')->nullable();
            $table->unsignedInteger('build_y')->nullable();
            $table->unsignedInteger('build_z')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('printers');
    }
};
