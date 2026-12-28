<?php

use App\Exceptions\BusinessRuleException;
use App\Exceptions\ScheduleConflictException;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum: peticiones desde dominios SPA declarados usan sesión + CSRF.
        $middleware->statefulApi();
        $middleware->alias(['active' => EnsureUserIsActive::class, 'password.changed' => EnsurePasswordChanged::class]);
        $middleware->trustProxies(at: env('TRUSTED_PROXIES') ? explode(',', env('TRUSTED_PROXIES')) : null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isApi = fn (Request $request) => $request->is('api/*') || $request->expectsJson();
        $exceptions->shouldRenderJsonWhen($isApi);

        // Formato de error estandarizado: { message, code, errors? }
        $json = fn (string $message, string $code, int $status, array $extra = []) => response()->json(
            array_merge(['message' => $message, 'code' => $code], $extra),
            $status,
        );

        $exceptions->render(function (ValidationException $e, Request $request) use ($isApi, $json) {
            if ($isApi($request)) {
                return $json('Los datos enviados no son válidos.', 'validation_error', 422, ['errors' => $e->errors()]);
            }
        });
        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isApi, $json) {
            if ($isApi($request)) {
                return $json('No autenticado.', 'unauthenticated', 401);
            }
        });
        $exceptions->render(function (ScheduleConflictException $e, Request $request) use ($json) {
            return $json($e->getMessage(), 'schedule_conflict', 409, ['conflicts' => $e->conflicts]);
        });
        $exceptions->render(function (BusinessRuleException $e, Request $request) use ($json) {
            return $json($e->getMessage(), $e->errorCode, $e->status, $e->details ? ['details' => $e->details] : []);
        });
        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) use ($isApi, $json) {
            if ($isApi($request)) {
                $message = $e->getMessage() && $e->getMessage() !== 'This action is unauthorized.'
                    ? $e->getMessage() : 'No tiene permiso para realizar esta acción.';

                return $json($message, 'forbidden', 403);
            }
        });
        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) use ($isApi, $json) {
            if ($isApi($request)) {
                return $json('El recurso solicitado no existe.', 'not_found', 404);
            }
        });
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return response()->json(['message' => 'Demasiadas solicitudes. Intente más tarde.', 'code' => 'too_many_requests'], 429, $e->getHeaders());
            }
        });
        $exceptions->render(function (TokenMismatchException $e, Request $request) use ($isApi, $json) {
            if ($isApi($request)) {
                return $json('La sesión expiró (CSRF). Recargue la página.', 'csrf_mismatch', 419);
            }
        });
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($isApi, $json) {
            if ($isApi($request)) {
                $status = $e->getStatusCode();

                return $json($status === 419 ? 'La sesión expiró (CSRF). Recargue la página.' : ($e->getMessage() ?: 'Error en la solicitud.'), $status === 419 ? 'csrf_mismatch' : 'http_error', $status);
            }
        });
        $exceptions->render(function (Throwable $e, Request $request) use ($isApi, $json) {
            if ($isApi($request) && ! config('app.debug')) {
                return $json('Ocurrió un error inesperado.', 'server_error', 500);
            }
        });
    })->create();
