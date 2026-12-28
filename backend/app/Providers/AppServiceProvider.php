<?php

namespace App\Providers;

use App\Models\Enrollment;
use App\Models\StudentObservation;
use App\Models\User;
use App\Policies\StudentPolicy;
use App\Services\Ai\AiClient;
use App\Services\Ai\AnthropicAiClient;
use App\Services\Ai\FakeAiClient;
use App\Services\Ai\OpenAiAiClient;
use App\Services\AuthenticationService;
use App\Services\Finance\ChargeGenerator;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Motor de IA: Claude (SDK oficial de Anthropic) u OpenAI. El proveedor simulado solo existe para pruebas.
        $this->app->singleton(AiClient::class, function () {
            if (config('ai.driver') === 'fake') {
                if ($this->app->environment('production')) {
                    throw new \RuntimeException('AI_DRIVER=fake no está permitido en producción.');
                }

                return new FakeAiClient;
            }

            if (config('ai.driver') === 'openai') {
                return new OpenAiAiClient(config('ai.openai.api_key'), (string) config('ai.openai.model'), (string) config('ai.openai.base_url'), (int) config('ai.timeout'));
            }

            return new AnthropicAiClient(config('ai.api_key'), (string) config('ai.model'), (string) config('ai.effort'), (int) config('ai.timeout'));
        });
    }

    public function boot(): void
    {
        // Finanzas: al matricular a un estudiante se generan sus cuotas del año (si el año ya tiene tarifas).
        Enrollment::created(function (Enrollment $e) {
            try {
                app(ChargeGenerator::class)->forEnrollment($e, auth()->id());
            } catch (\Throwable $ex) {
                report($ex);
            }
        });

        // Las anotaciones del observador se autorizan con las reglas de la ficha del estudiante.
        Gate::policy(StudentObservation::class, StudentPolicy::class);

        // Detecta N+1 y asignaciones masivas silenciosas durante el desarrollo.
        Model::shouldBeStrict(! $this->app->isProduction());

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->letters()->mixedCase()->numbers()->symbols()->uncompromised()
            : Password::min(10)->letters()->mixedCase()->numbers());

        // Login: 5 intentos FALLIDOS/minuto por correo+IP y 20 peticiones/minuto por IP. Los bloqueos quedan registrados.
        RateLimiter::for('login', function (Request $request) {
            $email = mb_strtolower((string) $request->input('email'));
            $onLimit = function (Request $request) use ($email) {
                app(AuthenticationService::class)->recordAttempt(
                    $request, $email, User::where('email', $email)->first(), false, 'throttled',
                    $request->filled('device_name') ? 'mobile' : 'web',
                );
            };

            return [
                Limit::perMinute(5)->by('login:'.$email.'|'.$request->ip())->after(fn ($response) => $response->getStatusCode() !== 200)->response(function (Request $request, array $headers) use ($onLimit) {
                    $onLimit($request);

                    return response()->json(['message' => 'Demasiados intentos de inicio de sesión. Intente en un minuto.', 'code' => 'too_many_requests'], 429, $headers);
                }),
                Limit::perMinute(20)->by('login-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));
        // Pre-matrícula pública: límites separados para consultar, inscribirse y cargar documentos.
        RateLimiter::for('admissions-read', fn (Request $request) => Limit::perMinute(60)->by('adm-read|'.$request->ip()));
        RateLimiter::for('admissions-submit', fn (Request $request) => Limit::perMinutes(10, 10)->by('adm-submit|'.$request->ip()));
        // Motor de IA: cada generación cuesta; se limita por usuario.
        RateLimiter::for('ai', fn (Request $request) => Limit::perMinute(10)->by('ai|'.($request->user()?->id ?: $request->ip())));
        RateLimiter::for('admissions-upload', fn (Request $request) => Limit::perMinutes(10, 40)->by('adm-upload|'.$request->ip()));
    }
}
