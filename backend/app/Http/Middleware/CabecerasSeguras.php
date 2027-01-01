<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Indicaciones de seguridad para el navegador, en todas las respuestas. */
class CabecerasSeguras
{
    public function handle(Request $request, Closure $next)
    {
        $respuesta = $next($request);

        // Que no "adivine" el tipo de un archivo subido ni muestre el sistema dentro de otra pagina
        $respuesta->headers->set('X-Content-Type-Options', 'nosniff');
        $respuesta->headers->set('X-Frame-Options', 'DENY');
        $respuesta->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        if ($request->isSecure()) {
            $respuesta->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $respuesta;
    }
}
