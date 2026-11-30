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
        Schema::create('vehiculos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->restrictOnDelete();
            $table->foreignId('marca_id')->nullable()->constrained('marcas')->nullOnDelete();
            $table->string('patente', 15);
            $table->string('modelo', 100);
            $table->smallInteger('anio')->nullable();
            $table->string('color', 40)->nullable();
            $table->string('medida_cubierta_habitual', 30)->nullable();
            $table->integer('kilometraje_actual')->nullable();
            $table->text('observaciones')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'patente']);
            $table->index(['tenant_id', 'cliente_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vehiculos');
    }
};
