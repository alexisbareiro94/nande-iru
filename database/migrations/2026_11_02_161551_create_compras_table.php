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
        Schema::create('compras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $table->string('nro_factura_compra', 50);
            $table->date('fecha_compra');
            $table->string('condicion_compra', 20)->default('contado');
            $table->decimal('subtotal_neto', 14, 2)->default(0);
            $table->decimal('monto_iva', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->string('estado', 20)->default('registrada');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('compras');
    }
};
