<?php

namespace App\Models\Concerns;

use App\Models\Auditoria;
use Illuminate\Database\Eloquent\Model;

trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model): void {
            self::recordAuditEvent($model, 'creacion', null, $model->getAttributes());
        });

        static::updated(function (Model $model): void {
            $changes = $model->getChanges();
            $original = array_intersect_key($model->getOriginal(), $changes);

            $event = 'actualizacion';

            $estadoOperativo = $model->getAttribute('estado_operativo');
            $estadoOperativoVal = is_object($estadoOperativo) && property_exists($estadoOperativo, 'value')
                ? $estadoOperativo->value
                : (string) $estadoOperativo;

            $estado = $model->getAttribute('estado');
            $estadoVal = is_object($estado) && property_exists($estado, 'value')
                ? $estado->value
                : (string) $estado;

            if ($model->wasChanged('estado_operativo') && $estadoOperativoVal === 'anulada') {
                $event = 'anulacion';
            } elseif ($model->wasChanged('estado') && in_array($estadoVal, ['anulada', 'anulado'], true)) {
                $event = 'anulacion';
            }

            self::recordAuditEvent($model, $event, $original, $changes);
        });

        static::deleted(function (Model $model): void {
            self::recordAuditEvent($model, 'eliminacion', $model->getOriginal(), null);
        });
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public static function recordAuditEvent(Model $model, string $event, ?array $oldValues, ?array $newValues, ?int $userId = null): ?Auditoria
    {
        $tenantId = $model->getAttribute('tenant_id') ?? (auth()->check() && auth()->user() !== null ? auth()->user()->getAttribute('tenant_id') : null);

        if (! $tenantId) {
            return null;
        }

        $resolvedUserId = $userId
            ?? auth()->id()
            ?? $model->getAttribute('anulado_by')
            ?? $model->getAttribute('created_by')
            ?? $model->getAttribute('user_id');

        return Auditoria::create([
            'tenant_id' => $tenantId,
            'user_id' => $resolvedUserId,
            'evento' => $event,
            'auditable_type' => $model->getMorphClass(),
            'auditable_id' => $model->getKey(),
            'valores_anteriores' => $oldValues,
            'valores_nuevos' => $newValues,
            'ip_address' => request()->ip() ?? '127.0.0.1',
            'user_agent' => request()->userAgent() ?? 'System',
            'created_at' => now(),
        ]);
    }
}
