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
        Schema::create('archivos_adjuntos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('adjuntable_type', 60);
            $table->unsignedBigInteger('adjuntable_id');
            $table->string('categoria_archivo', 40)->default('general');
            $table->string('ruta_storage', 255);
            $table->string('nombre_original', 255);
            $table->string('mime_type', 50);
            $table->unsignedBigInteger('peso_bytes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(
                ['tenant_id', 'adjuntable_type', 'adjuntable_id', 'categoria_archivo'],
                'idx_adjuntos_polimorfico'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('archivos_adjuntos');
    }
};
