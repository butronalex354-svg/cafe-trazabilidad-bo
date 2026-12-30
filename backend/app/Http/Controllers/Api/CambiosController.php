<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\CambiosDeDatos;
use OpenApi\Attributes as OA;

/**
 * Las pantallas abiertas preguntan cada pocos segundos si hubo algo nuevo
 * (ver App\Support\CambiosDeDatos). Es público porque la página del lote y
 * el catálogo también se ven sin cuenta, y no revela nada: solo una marca.
 */
class CambiosController extends Controller
{
    #[OA\Get(
        path: '/cambios',
        summary: '¿Hubo cambios? Marca que se renueva cada vez que alguien guarda algo',
        tags: ['Autenticación'],
        responses: [new OA\Response(response: 200, description: '{ version }')]
    )]
    public function version()
    {
        return response()->json(['version' => CambiosDeDatos::version()])
            ->header('Cache-Control', 'no-store');
    }
}
