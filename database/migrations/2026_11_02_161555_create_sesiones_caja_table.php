<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('sesiones_caja', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('caja_id')->constrained('cajas')->restrictOnDelete();
            $table->foreignId('cajero_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('fecha_apertura');
            $table->timestampTz('fecha_cierre')->nullable();
            $table->decimal('monto_apertura_efectivo', 14, 2);
            $table->decimal('total_ingresos_efectivo', 14, 2)->default(0);
            $table->decimal('total_ingresos_otros', 14, 2)->default(0);
            $table->decimal('total_egresos_efectivo', 14, 2)->default(0);
            $table->decimal('saldo_esperado_efectivo', 14, 2)->default(0);
            $table->decimal('saldo_declarado_cierre', 14, 2)->nullable();
            $table->decimal('diferencia_arqueo', 14, 2)->nullable();
            $table->string('estado', 20)->default('abierta');
            $table->text('observaciones')->nullable();
            $table->timestampsTz();
        });

        // Partial unique index to guarantee only 1 open session per cashier in PostgreSQL
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("CREATE UNIQUE INDEX uq_sesion_caja_abierta_por_cajero ON sesiones_caja (tenant_id, cajero_user_id) WHERE estado = 'abierta'");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sesiones_caja');
    }
};
