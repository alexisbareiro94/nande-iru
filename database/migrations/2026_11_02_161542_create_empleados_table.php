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
        Schema::create('empleados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nombre_completo', 150);
            $table->string('documento_ci', 30);
            $table->string('telefono', 30)->nullable();
            $table->string('cargo', 50);
            $table->string('modalidad_pago', 30)->default('mensual');
            $table->decimal('salario_base', 14, 2)->default(0);
            $table->decimal('porcentaje_comision', 5, 2)->default(0);
            $table->date('fecha_ingreso')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'documento_ci']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('empleados');
    }
};
