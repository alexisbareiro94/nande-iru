<?php

namespace App\Http\Middleware;

use App\Enums\RolUsuario;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(401, 'No autenticado.');
        }

        $userRole = $user->rol instanceof RolUsuario ? $user->rol->value : (string) $user->rol;

        // El rol Admin tiene acceso universal a todas las secciones
        if ($userRole === RolUsuario::Admin->value) {
            return $next($request);
        }

        if (! in_array($userRole, $roles, true)) {
            abort(403, 'No tiene permisos suficientes para acceder a este módulo.');
        }

        return $next($request);
    }
}
