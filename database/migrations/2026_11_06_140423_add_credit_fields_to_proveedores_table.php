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
        Schema::table('proveedores', function (Blueprint $table) {
            $table->unsignedSmallInteger('dias_credito_habitual')->default(30)->after('direccion');
            $table->decimal('limite_credito', 14, 2)->default(0)->after('dias_credito_habitual');
            $table->decimal('saldo_pendiente_cache', 14, 2)->default(0)->after('limite_credito');
        });

        // Recalculate pending balance for existing suppliers based on credit purchases
        $saldos = DB::table('compras')
            ->where('condicion_compra', 'credito')
            ->where('estado', '!=', 'anulada')
            ->groupBy('proveedor_id')
            ->select('proveedor_id', DB::raw('SUM(saldo_pendiente) as total_saldo'))
            ->get();

        foreach ($saldos as $saldo) {
            DB::table('proveedores')
                ->where('id', $saldo->proveedor_id)
                ->update(['saldo_pendiente_cache' => $saldo->total_saldo]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('proveedores', function (Blueprint $table) {
            $table->dropColumn(['dias_credito_habitual', 'limite_credito', 'saldo_pendiente_cache']);
        });
    }
};
