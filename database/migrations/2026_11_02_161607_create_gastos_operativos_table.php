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
        Schema::create('gastos_operativos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('categoria_gasto_id')->constrained('categorias_gasto')->restrictOnDelete();
            $table->foreignId('proveedor_id')->nullable()->constrained('proveedores')->nullOnDelete();
            $table->foreignId('sesion_caja_id')->nullable()->constrained('sesiones_caja')->restrictOnDelete();
            $table->date('fecha_gasto');
            $table->string('nro_comprobante', 50)->nullable();
            $table->string('descripcion', 255);
            $table->smallInteger('tasa_iva')->default(10);
            $table->decimal('monto_total', 14, 2);
            $table->decimal('monto_iva_credito', 14, 2)->default(0);
            $table->decimal('monto_neto_sin_iva', 14, 2);
            $table->string('metodo_pago', 30);
            $table->string('estado', 20)->default('registrado');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('gastos_operativos');
    }
};
