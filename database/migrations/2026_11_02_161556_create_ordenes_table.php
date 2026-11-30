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
        Schema::create('ordenes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('numero_orden', 30);
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->restrictOnDelete();
            $table->foreignId('vehiculo_id')->nullable()->constrained('vehiculos')->nullOnDelete();
            $table->foreignId('vendedor_id')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('origen', 30)->default('mostrador');
            $table->timestampTz('fecha_emision')->useCurrent();
            $table->string('estado_operativo', 30)->default('completada');
            $table->string('estado_pago', 30)->default('pendiente');
            $table->string('estado_facturacion', 30)->default('no_facturado');
            $table->decimal('subtotal_bruto', 14, 2)->default(0);
            $table->decimal('descuento_total', 14, 2)->default(0);
            $table->decimal('total_gravado_10', 14, 2)->default(0);
            $table->decimal('total_iva_10', 14, 2)->default(0);
            $table->decimal('total_gravado_5', 14, 2)->default(0);
            $table->decimal('total_iva_5', 14, 2)->default(0);
            $table->decimal('total_exento', 14, 2)->default(0);
            $table->decimal('total_neto_sin_iva', 14, 2)->default(0);
            $table->decimal('total_general', 14, 2)->default(0);
            $table->decimal('costo_total_historico', 14, 2)->default(0);
            $table->decimal('monto_pagado', 14, 2)->default(0);
            $table->decimal('saldo_pendiente', 14, 2)->default(0);
            $table->text('observaciones')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->text('anulacion_motivo')->nullable();
            $table->foreignId('anulado_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('anulado_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'numero_orden']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ordenes');
    }
};
