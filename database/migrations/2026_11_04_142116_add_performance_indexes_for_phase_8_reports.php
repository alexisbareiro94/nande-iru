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
        Schema::table('ordenes', function (Blueprint $table) {
            $table->index(['tenant_id', 'fecha_emision', 'estado_operativo'], 'idx_ordenes_reporte_utilidad');
            $table->index(['tenant_id', 'estado_pago'], 'idx_ordenes_tenant_estado_pago');
        });

        Schema::table('gastos_operativos', function (Blueprint $table) {
            $table->index(['tenant_id', 'fecha_gasto', 'estado'], 'idx_gastos_reporte_fecha');
        });

        Schema::table('liquidaciones_salarios', function (Blueprint $table) {
            $table->index(['tenant_id', 'fecha_pago'], 'idx_liquidaciones_reporte_fecha');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('liquidaciones_salarios', function (Blueprint $table) {
            $table->dropIndex('idx_liquidaciones_reporte_fecha');
        });

        Schema::table('gastos_operativos', function (Blueprint $table) {
            $table->dropIndex('idx_gastos_reporte_fecha');
        });

        Schema::table('ordenes', function (Blueprint $table) {
            $table->dropIndex('idx_ordenes_tenant_estado_pago');
            $table->dropIndex('idx_ordenes_reporte_utilidad');
        });
    }
};
