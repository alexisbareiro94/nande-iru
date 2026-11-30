<?php

namespace App\Models\Concerns;

use App\Models\ArchivoAdjunto;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait HasAttachments
{
    public function archivos(): MorphMany
    {
        return $this->morphMany(ArchivoAdjunto::class, 'adjuntable');
    }
}
