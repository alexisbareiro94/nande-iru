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
        Schema::table('ordenes_trabajo', function (Blueprint $table) {
            $table->dropForeign(['vehiculo_id']);
            $table->foreignId('vehiculo_id')->nullable()->change();
            $table->foreign('vehiculo_id')->references('id')->on('vehiculos')->nullOnDelete();

            $table->boolean('requiere_completar_ficha')->default(false)->after('checklist_recepcion');
            $table->index(['tenant_id', 'requiere_completar_ficha'], 'idx_ordenes_trabajo_tenant_completar_ficha');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ordenes_trabajo', function (Blueprint $table) {
            $table->dropIndex('idx_ordenes_trabajo_tenant_completar_ficha');
            $table->dropColumn('requiere_completar_ficha');

            $table->dropForeign(['vehiculo_id']);
            $table->foreignId('vehiculo_id')->nullable(false)->change();
            $table->foreign('vehiculo_id')->references('id')->on('vehiculos')->restrictOnDelete();
        });
    }
};
