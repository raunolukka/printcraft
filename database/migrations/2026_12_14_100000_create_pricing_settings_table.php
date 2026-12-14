<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Üks rida: hinnaparameetrid ja ettevõtte andmed pakkumise jaoks
        Schema::create('pricing_settings', function (Blueprint $table) {
            $table->id();
            $table->decimal('waste_factor', 5, 2)->default(1.10);
            $table->decimal('labor_rate', 8, 2)->default(35.00);
            $table->decimal('modeling_rate', 8, 2)->nullable();
            $table->decimal('electricity_price', 6, 3)->default(0.300);
            $table->decimal('buffer_factor', 5, 2)->default(1.30);
            $table->decimal('setup_minutes', 6, 1)->default(5.0);
            $table->unsignedSmallInteger('quote_validity_days')->default(14);
            $table->string('company_name')->nullable();
            $table->string('company_reg_code')->nullable();
            $table->string('company_address')->nullable();
            $table->string('company_email')->nullable();
            $table->string('company_phone')->nullable();
            $table->string('company_bank_account')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pricing_settings');
    }
};
