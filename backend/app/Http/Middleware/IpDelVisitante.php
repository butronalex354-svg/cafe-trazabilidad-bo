<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * En Railway las peticiones llegan por su proxy, que pone la direccion
 * verdadera del visitante en X-Real-IP (el visitante no la puede cambiar).
 * X-Forwarded-For en cambio trae la del propio proxy: con ella todas las
 * personas parecian una sola, y los limites ("6 intentos por minuto") se
 * gastaban entre todos.
 */
class IpDelVisitante
{
    public function handle(Request $request, Closure $next)
    {
        if (config('app.en_railway')) {
            $ip = (string) $request->headers->get('X-Real-IP');
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                $request->headers->set('X-Forwarded-For', $ip);
            }
        }

        return $next($request);
    }
}
