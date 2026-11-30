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
        Schema::create('ordenes_trabajo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('orden_id')->unique()->constrained('ordenes')->cascadeOnDelete();
            $table->foreignId('vehiculo_id')->constrained('vehiculos')->restrictOnDelete();
            $table->foreignId('tecnico_principal_id')->nullable()->constrained('empleados')->nullOnDelete();
            $table->integer('kilometraje_ingreso')->nullable();
            $table->integer('proximo_servicio_km')->nullable();
            $table->date('proximo_servicio_fecha')->nullable();
            $table->text('diagnostico_ingreso')->nullable();
            $table->text('trabajo_realizado')->nullable();
            $table->jsonb('valores_alineacion')->nullable();
            $table->timestampTz('fecha_ingreso');
            $table->timestampTz('fecha_finalizacion')->nullable();
            $table->timestampsTz();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ordenes_trabajo');
    }
};
