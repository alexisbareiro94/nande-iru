<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('factura_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('factura_id')->constrained('facturas')->cascadeOnDelete();
            $table->foreignId('orden_item_id')->nullable()->constrained('orden_items')->nullOnDelete();
            $table->string('descripcion', 200);
            $table->decimal('cantidad', 12, 2);
            $table->decimal('precio_unitario', 14, 2);
            $table->smallInteger('tasa_iva');
            $table->decimal('monto_exento', 14, 2)->default(0);
            $table->decimal('monto_gravado_5', 14, 2)->default(0);
            $table->decimal('monto_gravado_10', 14, 2)->default(0);
            $table->decimal('subtotal', 14, 2);
            $table->timestampsTz();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('factura_items');
    }
};
