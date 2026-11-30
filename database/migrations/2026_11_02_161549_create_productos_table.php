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
        Schema::create('productos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('categoria_id')->nullable()->constrained('categorias')->nullOnDelete();
            $table->foreignId('marca_id')->nullable()->constrained('marcas')->nullOnDelete();
            $table->foreignId('proveedor_habitual_id')->nullable()->constrained('proveedores')->nullOnDelete();
            $table->string('codigo_sku', 60)->nullable();
            $table->string('nombre', 180);
            $table->string('medida_cubierta', 40)->nullable()->index();
            $table->jsonb('especificaciones')->nullable();
            $table->decimal('costo_unitario_actual', 14, 2)->default(0);
            $table->decimal('precio_venta_sugerido', 14, 2);
            $table->smallInteger('tasa_iva')->default(10);
            $table->decimal('stock_actual', 12, 2)->default(0);
            $table->decimal('stock_minimo', 12, 2)->default(0);
            $table->boolean('activo')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->unique(['tenant_id', 'codigo_sku']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('productos');
    }
};
