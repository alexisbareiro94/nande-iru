<?php

namespace App\Models\Concerns;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

trait BelongsToTenant
{
    protected static bool $resolvingTenantContext = false;

    public static function bootBelongsToTenant(): void
    {
        static::creating(function (Model $model): void {
            if ($model->getAttribute('tenant_id') === null) {
                $tenantId = static::resolveCurrentTenantId();
                if ($tenantId !== null) {
                    $model->setAttribute('tenant_id', $tenantId);
                }
            }
        });

        static::addGlobalScope('tenant', function (Builder $builder): void {
            $tenantId = static::resolveCurrentTenantId();
            if ($tenantId !== null) {
                $builder->where($builder->getModel()->qualifyColumn('tenant_id'), $tenantId);
            }
        });
    }

    public static function resolveCurrentTenantId(): ?int
    {
        if (static::$resolvingTenantContext) {
            return null;
        }

        static::$resolvingTenantContext = true;

        try {
            if (Auth::hasUser()) {
                /** @var User|null $user */
                $user = Auth::user();
                $tenantId = $user?->getAttribute('tenant_id');

                if ($tenantId !== null) {
                    return (int) $tenantId;
                }
            }

            if (app()->bound('current_tenant_id')) {
                return (int) app('current_tenant_id');
            }

            return null;
        } finally {
            static::$resolvingTenantContext = false;
        }
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
