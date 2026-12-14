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
        Schema::table('cobros', function (Blueprint $table): void {
            $table->string('metodo_devolucion', 30)->nullable()->after('estado');
            $table->string('referencia_devolucion', 100)->nullable()->after('metodo_devolucion');
            $table->text('anulacion_motivo')->nullable()->after('referencia_devolucion');
            $table->foreignId('anulado_by')->nullable()->after('anulacion_motivo')->constrained('users')->nullOnDelete();
            $table->timestampTz('anulado_at')->nullable()->after('anulado_by');
        });

        Schema::table('sesiones_caja', function (Blueprint $table): void {
            $table->decimal('total_egresos_otros', 14, 2)->default(0)->after('total_egresos_efectivo');
        });

        Schema::table('movimientos_caja', function (Blueprint $table): void {
            $table->index(['tenant_id', 'origen_type', 'origen_id'], 'idx_movimientos_caja_tenant_origen');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('movimientos_caja', function (Blueprint $table): void {
            $table->dropIndex('idx_movimientos_caja_tenant_origen');
        });

        Schema::table('sesiones_caja', function (Blueprint $table): void {
            $table->dropColumn('total_egresos_otros');
        });

        Schema::table('cobros', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('anulado_by');
            $table->dropColumn([
                'metodo_devolucion',
                'referencia_devolucion',
                'anulacion_motivo',
                'anulado_at',
            ]);
        });
    }
};
