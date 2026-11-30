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
        Schema::create('presupuestos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('numero_presupuesto');
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->string('nombre_cliente')->nullable();
            $table->string('telefono_cliente')->nullable();
            $table->string('email_cliente')->nullable();
            $table->foreignId('vehiculo_id')->nullable()->constrained('vehiculos')->nullOnDelete();
            $table->string('vehiculo_info')->nullable();
            $table->foreignId('vendedor_id')->nullable()->constrained('empleados')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->date('fecha_emision');
            $table->integer('dias_validez')->default(15);
            $table->date('fecha_vencimiento');
            $table->string('estado')->default('emitido');
            $table->foreignId('orden_id')->nullable()->constrained('ordenes')->nullOnDelete();
            $table->decimal('subtotal_bruto', 14, 2)->default(0);
            $table->decimal('descuento_total', 14, 2)->default(0);
            $table->decimal('total_gravado_10', 14, 2)->default(0);
            $table->decimal('total_iva_10', 14, 2)->default(0);
            $table->decimal('total_gravado_5', 14, 2)->default(0);
            $table->decimal('total_iva_5', 14, 2)->default(0);
            $table->decimal('total_exento', 14, 2)->default(0);
            $table->decimal('total_neto_sin_iva', 14, 2)->default(0);
            $table->decimal('total_general', 14, 2)->default(0);
            $table->text('observaciones')->nullable();
            $table->timestampTz('converted_at')->nullable();
            $table->foreignId('converted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'numero_presupuesto']);
            $table->index(['tenant_id', 'estado']);
            $table->index(['tenant_id', 'fecha_emision']);
            $table->index(['tenant_id', 'cliente_id']);
        });

        Schema::create('presupuesto_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('presupuesto_id')->constrained('presupuestos')->cascadeOnDelete();
            $table->string('tipo_item');
            $table->foreignId('producto_id')->nullable()->constrained('productos')->nullOnDelete();
            $table->foreignId('catalogo_servicio_id')->nullable()->constrained('catalogo_servicios')->nullOnDelete();
            $table->string('descripcion');
            $table->decimal('cantidad', 10, 2)->default(1);
            $table->decimal('precio_unitario_con_iva', 14, 2)->default(0);
            $table->decimal('descuento_monto', 14, 2)->default(0);
            $table->decimal('precio_final_unitario', 14, 2)->default(0);
            $table->integer('tasa_iva')->default(10);
            $table->decimal('subtotal_bruto', 14, 2)->default(0);
            $table->decimal('subtotal_iva', 14, 2)->default(0);
            $table->decimal('subtotal_neto_sin_iva', 14, 2)->default(0);
            $table->timestampsTz();

            $table->index(['tenant_id', 'presupuesto_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('presupuesto_items');
        Schema::dropIfExists('presupuestos');
    }
};
