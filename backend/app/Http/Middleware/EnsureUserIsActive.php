<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\TransientToken;
use Symfony\Component\HttpFoundation\Response;

/** Corta el acceso inmediatamente cuando una cuenta autenticada es desactivada. */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            $token = $user->currentAccessToken();
            if ($token && ! $token instanceof TransientToken) {
                $token->delete();
            } else {
                Auth::guard('web')->logout();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                }
            }

            return response()->json([
                'message' => 'La cuenta está inactiva.',
                'code' => 'account_inactive',
            ], 401);
        }

        return $next($request);
    }
}
