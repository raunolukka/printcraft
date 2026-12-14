<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('source', 20)->default('email');
            $table->string('status', 20)->default('paring');
            $table->date('due_date')->nullable();
            $table->string('delivery_method', 20)->nullable();
            $table->dateTime('received_at');
            $table->dateTime('answered_at')->nullable();
            $table->string('invoice_number', 50)->nullable();
            $table->date('invoice_date')->nullable();
            $table->string('payment_status', 20)->default('ootab');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'due_date']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('quantity')->default(1);
            $table->foreignId('printer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('materials')->nullable();
            $table->decimal('cost', 10, 2)->default(0);
            $table->decimal('total_price', 10, 2)->default(0);
            $table->unsignedInteger('print_minutes')->default(0);
            $table->unsignedInteger('plates')->default(0);
            $table->decimal('grams', 10, 2)->default(0);
            $table->json('calculation');
            $table->unsignedInteger('actual_labor_minutes')->nullable();
            $table->unsignedInteger('failed_attempts')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30)->unique();
            $table->unsignedInteger('version')->default(1);
            $table->date('issued_at');
            $table->unsignedSmallInteger('valid_days');
            $table->date('valid_until');
            $table->string('language', 2)->default('et');
            $table->string('lead_time')->nullable();
            $table->string('delivery_method', 20)->nullable();
            $table->text('note')->nullable();
            $table->decimal('total', 10, 2);
            $table->json('lines');
            $table->string('pdf_path')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotes');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
