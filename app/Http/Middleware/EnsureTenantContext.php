<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantContext
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user !== null) {
            /** @var Tenant|null $tenant */
            $tenant = $user->tenant;
            if ($tenant === null || ! $tenant->activo) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors([
                    'email' => 'Su cuenta no pertenece a una empresa activa.',
                ]);
            }

            app()->instance('current_tenant_id', $user->tenant_id);
        }

        return $next($request);
    }
}
