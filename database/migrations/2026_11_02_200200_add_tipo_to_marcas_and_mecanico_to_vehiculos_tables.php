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
        Schema::table('marcas', function (Blueprint $table) {
            $table->string('tipo', 30)->default('producto')->after('nombre');
            $table->index(['tenant_id', 'tipo']);
        });

        Schema::table('clientes', function (Blueprint $table) {
            $table->string('tipo_cliente', 30)->default('particular')->after('nombre_razon_social');
            $table->index(['tenant_id', 'tipo_cliente']);
        });

        Schema::table('vehiculos', function (Blueprint $table) {
            $table->foreignId('mecanico_id')->nullable()->after('cliente_id')->constrained('clientes')->nullOnDelete();
            $table->string('mecanico_nombre', 150)->nullable()->after('mecanico_id');
            $table->string('mecanico_telefono', 30)->nullable()->after('mecanico_nombre');
            $table->index(['tenant_id', 'mecanico_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vehiculos', function (Blueprint $table) {
            $table->dropForeign(['mecanico_id']);
            $table->dropIndex(['tenant_id', 'mecanico_id']);
            $table->dropColumn(['mecanico_id', 'mecanico_nombre', 'mecanico_telefono']);
        });

        Schema::table('clientes', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'tipo_cliente']);
            $table->dropColumn('tipo_cliente');
        });

        Schema::table('marcas', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'tipo']);
            $table->dropColumn('tipo');
        });
    }
};
