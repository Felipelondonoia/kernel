<?php

namespace App\Services;

use App\Models\LoginAttempt;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\TransientToken;

/**
 * Autenticación dual:
 *  - SPA web (sin device_name): sesión por cookie HttpOnly + protección CSRF de Sanctum.
 *  - Cliente móvil (con device_name): token personal Bearer, uno por dispositivo, con expiración.
 */
class AuthenticationService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{user: User, token: ?string} */
    public function login(Request $request, string $email, string $password, ?string $deviceName): array
    {
        $client = $deviceName ? 'mobile' : 'web';
        $user = User::where('email', $email)->first();

        // Mismo mensaje para usuario inexistente o contraseña errónea: evita enumeración de cuentas.
        if (! $user || ! Hash::check($password, $user->password)) {
            $this->recordAttempt($request, $email, $user, false, 'invalid_credentials', $client);
            throw ValidationException::withMessages(['email' => 'Las credenciales no son válidas.']);
        }

        if (! $user->is_active) {
            $this->recordAttempt($request, $email, $user, false, 'inactive', $client);
            throw ValidationException::withMessages(['email' => 'La cuenta está inactiva. Contacte a la administración.']);
        }

        if (! $deviceName && ! $request->hasSession()) {
            throw ValidationException::withMessages([
                'device_name' => 'Los clientes sin sesión de navegador deben enviar device_name para obtener un token.',
            ]);
        }

        return DB::transaction(function () use ($request, $email, $user, $deviceName, $client) {
            $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();
            $this->recordAttempt($request, $email, $user, true, null, $client);
            $this->audit->log('auth.login', $user, [], ['client' => $client], $user);

            if ($deviceName) {
                $token = $user->createToken(Str::limit($deviceName, 100, ''), ['*'], $this->tokenExpiry())->plainTextToken;

                return ['user' => $user, 'token' => $token];
            }

            Auth::guard('web')->login($user);
            $request->session()->regenerate();

            return ['user' => $user, 'token' => null];
        });
    }

    public function logout(Request $request): void
    {
        /** @var User $user */
        $user = $request->user();
        $token = $user->currentAccessToken();

        if ($token && method_exists($token, 'delete') && ! $token instanceof TransientToken) {
            $token->delete();
        } else {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

        $this->audit->log('auth.logout', $user, [], [], $user);
    }

    /**
     * Cambia la contraseña del propio usuario: quita la marca de contraseña temporal y cierra
     * las demás sesiones y dispositivos; la sesión actual sigue abierta.
     */
    public function changePassword(Request $request, string $password): User
    {
        /** @var User $user */
        $user = $request->user();
        $user->forceFill(['password' => Hash::make($password), 'must_change_password' => false])->save();

        $token = $user->currentAccessToken();
        $currentTokenId = $token && ! $token instanceof TransientToken ? $token->getKey() : null;
        $user->tokens()->when($currentTokenId, fn ($q) => $q->whereKeyNot($currentTokenId))->delete();
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)
                ->when($request->hasSession(), fn ($q) => $q->where('id', '!=', $request->session()->getId()))->delete();
        }
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }
        $this->audit->log('auth.password_changed', $user, [], [], $user);

        return $user;
    }

    public function recordAttempt(Request $request, string $email, ?User $user, bool $successful, ?string $reason, string $client = 'web'): void
    {
        LoginAttempt::create([
            'email' => Str::limit(mb_strtolower($email), 150, ''),
            'user_id' => $user?->id,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            'successful' => $successful,
            'failure_reason' => $reason,
            'client' => $client,
        ]);
    }

    private function tokenExpiry(): ?\DateTimeInterface
    {
        $minutes = config('sanctum.expiration');

        return $minutes ? now()->addMinutes((int) $minutes) : null;
    }
}
