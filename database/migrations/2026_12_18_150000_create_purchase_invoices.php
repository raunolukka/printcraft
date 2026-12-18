<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Filamendi ostuarved (Bambu Lab): hinnad ja kogused arvelt, kogu tellimuse vastuvõtt korraga.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('supplier', 60);
            $table->string('invoice_number', 40)->unique();
            $table->string('order_number', 40)->nullable();
            $table->date('invoice_date')->nullable();
            $table->decimal('total', 10, 2)->nullable();
            $table->string('file_name', 150)->nullable();
            $table->timestamp('prices_applied_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('purchase_invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('material_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product', 60);
            $table->string('sku', 30);
            $table->string('color', 60);
            $table->string('color_code', 10)->nullable();
            $table->string('packaging', 10);
            $table->unsignedSmallInteger('grams');
            $table->unsignedSmallInteger('quantity');
            $table->decimal('unit_cost', 10, 4);
            $table->decimal('subtotal', 10, 2);
            $table->boolean('gift')->default(false);
            $table->timestamps();
        });

        Schema::table('materials', function (Blueprint $table) {
            $table->string('supplier_sku', 30)->nullable()->index()->after('ean');
            $table->date('price_date')->nullable()->after('price_per_kg');
            $table->string('price_source', 40)->nullable()->after('price_date');
        });
    }

    public function down(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            $table->dropIndex(['supplier_sku']);
            $table->dropColumn(['supplier_sku', 'price_date', 'price_source']);
        });
        Schema::dropIfExists('purchase_invoice_lines');
        Schema::dropIfExists('purchase_invoices');
    }
};
