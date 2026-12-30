<?php

namespace App\Http\Middleware;

use App\Support\CambiosDeDatos;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Después de cada pedido que guarda, edita o borra algo (POST, PUT, PATCH,
 * DELETE) y que salió bien, se renueva la marca de "algo cambió" para que
 * las pantallas abiertas de todos se pongan al día solas.
 *
 * No cuentan los pedidos que no cambian datos que otros vean: entrar y
 * salir, el tema o el idioma de la propia pantalla, la contraseña, la copia
 * de seguridad, ni el GPS del chofer (llega cada pocos segundos y el mapa
 * del envío ya se actualiza aparte).
 */
class AvisarCambios
{
    private const NO_CUENTAN = [
        'api/login',
        'api/logout',
        'api/me/preferencias',
        'api/me/password',
        'api/comprador/idioma',
        'api/administrador/respaldo',
        'api/chofer/*/posiciones',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);

        if (
            ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)
            && $respuesta->isSuccessful()
            && ! $request->is(...self::NO_CUENTAN)
        ) {
            CambiosDeDatos::marcar();
        }

        return $respuesta;
    }
}
