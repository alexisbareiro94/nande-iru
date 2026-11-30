<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CategoriaGasto extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'categorias_gasto';

    protected $fillable = [
        'tenant_id',
        'nombre',
        'es_fijo',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'es_fijo' => 'boolean',
        ];
    }

    public function gastos(): HasMany
    {
        return $this->hasMany(GastoOperativo::class, 'categoria_gasto_id');
    }
}
