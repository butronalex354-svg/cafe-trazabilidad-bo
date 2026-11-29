<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mientras la cuenta tenga una contraseña temporal (puesta por el
 * Administrador), solo puede ver sus datos, cambiar la contraseña o salir:
 * todo lo demas responde 403 hasta que la persona cree la suya.
 */
class ExigirCambioPassword
{
    private const PERMITIDAS = ['api/me', 'api/me/password', 'api/logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario && $usuario->debe_cambiar_password && ! in_array($request->path(), self::PERMITIDAS, true)) {
            return response()->json([
                'message' => 'Debes crear tu propia contraseña antes de continuar.',
                'debe_cambiar_password' => true,
            ], 403);
        }

        return $next($request);
    }
}
