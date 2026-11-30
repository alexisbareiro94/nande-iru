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
            $table->foreignId('anulado_by')->nullable()->after('estado')->constrained('users')->nullOnDelete();
            $table->timestampTz('anulado_at')->nullable()->after('anulado_by');
            $table->text('anulacion_motivo')->nullable()->after('anulado_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('compras', function (Blueprint $table) {
            $table->dropConstrainedForeignId('anulado_by');
            $table->dropColumn(['anulado_at', 'anulacion_motivo']);
        });
    }
};
