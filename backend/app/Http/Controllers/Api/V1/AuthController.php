<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\ChangePasswordRequest;
use App\Http\Requests\V1\LoginRequest;
use App\Http\Resources\V1\AuthUserResource;
use App\Services\AuthenticationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(private readonly AuthenticationService $auth) {}

    /**
     * Web: responde 200 y establece cookie de sesión (requiere GET /sanctum/csrf-cookie previo).
     * Móvil: enviar device_name; responde con token Bearer.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->auth->login(
            $request,
            $request->validated('email'),
            $request->validated('password'),
            $request->validated('device_name'),
        );

        $user = $result['user']->load(['roles', 'institution', 'person']);

        return response()->json([
            'data' => [
                'user' => new AuthUserResource($user),
                'token' => $result['token'],
                'token_type' => $result['token'] ? 'Bearer' : null,
                'expires_in_minutes' => $result['token'] ? config('sanctum.expiration') : null,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->auth->logout($request);

        return response()->json(['data' => ['message' => 'Sesión cerrada.']]);
    }

    public function me(Request $request): AuthUserResource
    {
        return new AuthUserResource($request->user()->load(['roles', 'institution', 'person']));
    }

    /** Cambio de contraseña propio (también reemplaza la contraseña temporal que asigna el colegio). */
    public function changePassword(ChangePasswordRequest $request): AuthUserResource
    {
        $user = $this->auth->changePassword($request, $request->validated('password'));

        return new AuthUserResource($user->load(['roles', 'institution', 'person']));
    }

    /** Tokens móviles del usuario (gestión de dispositivos). */
    public function tokens(Request $request): JsonResponse
    {
        $current = $request->user()->currentAccessToken();

        return response()->json(['data' => $request->user()->tokens()->latest()->get()->map(fn ($t) => [
            'id' => $t->id,
            'name' => $t->name,
            'last_used_at' => $t->last_used_at?->toIso8601String(),
            'expires_at' => $t->expires_at?->toIso8601String(),
            'created_at' => $t->created_at?->toIso8601String(),
            'is_current' => $current && isset($current->id) && $current->id === $t->id,
        ])]);
    }

    public function revokeToken(Request $request, int $tokenId): JsonResponse
    {
        $deleted = $request->user()->tokens()->whereKey($tokenId)->delete();
        abort_if($deleted === 0, 404);

        return response()->json(['data' => ['message' => 'Dispositivo desconectado.']]);
    }
}
