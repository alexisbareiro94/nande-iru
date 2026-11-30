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
        Schema::create('timbrados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('numero_timbrado', 20);
            $table->string('establecimiento', 3)->default('001');
            $table->string('punto_expedicion', 3)->default('001');
            $table->string('tipo_documento', 30)->default('factura');
            $table->date('vigencia_desde');
            $table->date('vigencia_hasta');
            $table->integer('rango_inicial')->default(1);
            $table->integer('rango_final')->default(1000);
            $table->integer('numero_actual')->default(0);
            $table->boolean('activo')->default(true);
            $table->boolean('es_predeterminado')->default(true);
            $table->text('observaciones')->nullable();
            $table->timestampsTz();

            $table->unique(
                ['tenant_id', 'numero_timbrado', 'establecimiento', 'punto_expedicion', 'tipo_documento'],
                'uq_timbrado_talonario'
            );
        });

        Schema::table('facturas', function (Blueprint $table) {
            $table->foreignId('timbrado_id')
                ->nullable()
                ->after('cliente_id')
                ->constrained('timbrados')
                ->nullOnDelete();
        });

        Schema::table('cajas', function (Blueprint $table) {
            $table->string('codigo', 20)->nullable()->after('nombre');
            $table->string('punto_expedicion_defecto', 3)->default('001')->after('codigo');
            $table->string('descripcion', 255)->nullable()->after('punto_expedicion_defecto');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cajas', function (Blueprint $table) {
            $table->dropColumn(['codigo', 'punto_expedicion_defecto', 'descripcion']);
        });

        Schema::table('facturas', function (Blueprint $table) {
            $table->dropForeign(['timbrado_id']);
            $table->dropColumn('timbrado_id');
        });

        Schema::dropIfExists('timbrados');
    }
};
