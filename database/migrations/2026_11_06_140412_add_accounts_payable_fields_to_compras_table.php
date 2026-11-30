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
        Schema::table('compras', function (Blueprint $table) {
            $table->date('fecha_vencimiento')->nullable()->after('fecha_compra');
            $table->string('estado_pago', 20)->default('pagado')->after('condicion_compra');
            $table->decimal('monto_pagado', 14, 2)->default(0)->after('total');
            $table->decimal('saldo_pendiente', 14, 2)->default(0)->after('monto_pagado');
        });

        // Backfill existing purchases
        DB::table('compras')->where('condicion_compra', 'credito')->update([
            'estado_pago' => 'pendiente',
            'saldo_pendiente' => DB::raw('total'),
            'monto_pagado' => 0,
            'fecha_vencimiento' => DB::raw("fecha_compra + INTERVAL '30 days'"),
        ]);

        DB::table('compras')->where('condicion_compra', 'contado')->update([
            'estado_pago' => 'pagado',
            'saldo_pendiente' => 0,
            'monto_pagado' => DB::raw('total'),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('compras', function (Blueprint $table) {
            $table->dropColumn(['fecha_vencimiento', 'estado_pago', 'monto_pagado', 'saldo_pendiente']);
        });
    }
};
