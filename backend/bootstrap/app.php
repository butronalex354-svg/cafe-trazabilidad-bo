<?php

use App\Http\Middleware\AvisarCambios;
use App\Http\Middleware\CabecerasSeguras;
use App\Http\Middleware\CuentaActiva;
use App\Http\Middleware\ExigirCambioPassword;
use App\Http\Middleware\IpDelVisitante;
use App\Http\Middleware\LimpiarTexto;
use App\Http\Middleware\VerificarRol;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // En todas las peticiones: primero la direccion verdadera del visitante
        // y el texto limpio; al final, las cabeceras de seguridad.
        $middleware->prepend([IpDelVisitante::class, LimpiarTexto::class, CabecerasSeguras::class]);

        $middleware->api(prepend: [
            HandleCors::class,
        ], append: [
            // Cada cambio guardado avisa a las pantallas abiertas (GET /api/cambios)
            AvisarCambios::class,
        ]);

        $middleware->alias([
            'rol' => VerificarRol::class,
            'cuenta.activa' => CuentaActiva::class,
            'password.propia' => ExigirCambioPassword::class,
        ]);

        // En la nube (Railway) las peticiones llegan por un proxy con HTTPS:
        // asi Laravel sabe que la direccion real es https.
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Errores de la API con mensajes claros en español (Laravel los da en
        // inglés: "Too Many Attempts.", "Unauthenticated.", "No query results
        // for model [App\Models\...]", que ademas muestra nombres internos).
        $esApi = fn (Request $request) => $request->is('api/*') || $request->expectsJson();

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($esApi) {
            if ($esApi($request)) {
                return response()->json([
                    'message' => 'Hiciste demasiados intentos seguidos. Espera un minuto y vuelve a intentar.',
                ], 429, $e->getHeaders());
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($esApi) {
            if ($esApi($request)) {
                return response()->json(['message' => 'Tu sesión terminó o no iniciaste sesión. Vuelve a entrar.'], 401);
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($esApi) {
            if ($esApi($request)) {
                // abort(404, 'mensaje propio') conserva su mensaje
                $propio = $e->getPrevious() instanceof ModelNotFoundException ? '' : $e->getMessage();
                return response()->json(['message' => $propio ?: 'No se encontró lo que buscas.'], 404);
            }
        });

        // Dos altas iguales en el mismo instante (dos toques al boton): la base de
        // datos deja pasar una sola, y a la otra se le explica en vez de un error
        $exceptions->render(function (UniqueConstraintViolationException $e, Request $request) use ($esApi) {
            if ($esApi($request)) {
                return str_contains($e->getMessage(), 'email')
                    ? response()->json(['message' => 'Ese correo ya está registrado.', 'errors' => ['email' => ['Ese correo ya está registrado.']]], 422)
                    : response()->json(['message' => 'Eso ya estaba registrado.'], 409);
            }
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) use ($esApi) {
            if ($esApi($request)) {
                return response()->json(['message' => 'Esa acción no está permitida en esta dirección.'], 405);
            }
        });
    })->create();
