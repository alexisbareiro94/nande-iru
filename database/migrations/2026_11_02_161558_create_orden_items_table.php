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
        Schema::create('orden_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('orden_id')->constrained('ordenes')->cascadeOnDelete();
            $table->string('tipo_item', 20); // 'producto' | 'servicio'
            $table->foreignId('producto_id')->nullable()->constrained('productos')->restrictOnDelete();
            $table->foreignId('catalogo_servicio_id')->nullable()->constrained('catalogo_servicios')->restrictOnDelete();
            $table->foreignId('tecnico_ejecutor_id')->nullable()->constrained('empleados')->nullOnDelete();
            $table->string('descripcion_historica', 200);
            $table->decimal('cantidad', 12, 2);
            $table->decimal('precio_unitario_con_iva', 14, 2);
            $table->decimal('descuento_monto', 14, 2)->default(0);
            $table->decimal('precio_final_unitario', 14, 2);
            $table->decimal('costo_unitario_historico', 14, 2)->default(0);
            $table->smallInteger('tasa_iva')->default(10);
            $table->decimal('subtotal_bruto', 14, 2);
            $table->decimal('subtotal_iva', 14, 2);
            $table->decimal('subtotal_neto_sin_iva', 14, 2);
            $table->decimal('costo_total_historico', 14, 2);
            $table->decimal('utilidad_bruta_con_iva', 14, 2);
            $table->decimal('utilidad_bruta_sin_iva', 14, 2);
            $table->timestampsTz();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE orden_items ADD CONSTRAINT chk_orden_items_origen CHECK (
                (tipo_item = 'producto' AND producto_id IS NOT NULL AND catalogo_servicio_id IS NULL) OR
                (tipo_item = 'servicio' AND catalogo_servicio_id IS NOT NULL AND producto_id IS NULL)
            )");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orden_items');
    }
};
