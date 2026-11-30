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
        Schema::create('facturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->string('timbrado', 20);
            $table->string('establecimiento', 3);
            $table->string('punto_expedicion', 3);
            $table->string('numero_factura', 7);
            $table->date('fecha_emision');
            $table->string('condicion_venta', 20)->default('contado');
            $table->string('razon_social_impresa', 180);
            $table->string('ruc_ci_impreso', 30);
            $table->decimal('total_gravado_10', 14, 2)->default(0);
            $table->decimal('total_iva_10', 14, 2)->default(0);
            $table->decimal('total_gravado_5', 14, 2)->default(0);
            $table->decimal('total_iva_5', 14, 2)->default(0);
            $table->decimal('total_exento', 14, 2)->default(0);
            $table->decimal('total_iva', 14, 2)->default(0);
            $table->decimal('total_factura', 14, 2);
            $table->string('estado', 20)->default('emitida');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(
                ['tenant_id', 'timbrado', 'establecimiento', 'punto_expedicion', 'numero_factura'],
                'uq_factura_timbrado_numero'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('facturas');
    }
};
