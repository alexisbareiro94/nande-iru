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
            $table->foreignId('cliente_facturacion_id')
                ->nullable()
                ->after('cliente_id')
                ->constrained('clientes')
                ->restrictOnDelete();
            $table->timestampTz('acumulado_facturacion_at')
                ->nullable()
                ->after('estado_facturacion');

            $table->index(['tenant_id', 'cliente_facturacion_id', 'estado_facturacion'], 'ordenes_tenant_billing_client_status_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ordenes', function (Blueprint $table) {
            $table->dropIndex('ordenes_tenant_billing_client_status_idx');
            $table->dropConstrainedForeignId('cliente_facturacion_id');
            $table->dropColumn('acumulado_facturacion_at');
        });
    }
};
