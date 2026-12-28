<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Una cuenta con contraseña temporal (creada por el colegio) solo puede consultar su perfil,
 * cambiar la contraseña o cerrar sesión hasta que defina una propia.
 */
class EnsurePasswordChanged
{
    private const ALLOWED = ['api.v1.auth.me', 'api.v1.auth.logout', 'api.v1.auth.password'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->must_change_password && ! in_array($request->route()?->getName(), self::ALLOWED, true)) {
            return response()->json([
                'message' => 'Debe cambiar la contraseña temporal antes de continuar.',
                'code' => 'password_change_required',
            ], 403);
        }

        return $next($request);
    }
}
