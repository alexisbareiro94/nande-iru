<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;

class ArchivoAdjunto extends Model
{
    use BelongsToTenant, HasFactory;

    public $timestamps = false;

    protected $table = 'archivos_adjuntos';

    protected $fillable = [
        'tenant_id',
        'adjuntable_type',
        'adjuntable_id',
        'categoria_archivo',
        'ruta_storage',
        'nombre_original',
        'mime_type',
        'peso_bytes',
        'created_by',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'peso_bytes' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected $appends = [
        'url',
    ];

    public function getUrlAttribute(): string
    {
        return Storage::disk('public')->url($this->ruta_storage);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function adjuntable(): MorphTo
    {
        return $this->morphTo();
    }
}
