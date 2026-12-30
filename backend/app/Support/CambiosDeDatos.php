<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "Algo cambió": una marca que se renueva cada vez que alguien guarda,
 * edita o borra algo en el sistema. Las pantallas abiertas la consultan
 * cada pocos segundos (GET /api/cambios) y, si es distinta a la que
 * tenían, vuelven a pedir sus datos solas, sin que nadie tenga que
 * actualizar la página.
 *
 * La marca no dice qué cambió ni quién lo hizo: solo que hay algo nuevo.
 */
class CambiosDeDatos
{
    private const CLAVE = 'cambios_de_datos';

    public static function marcar(): void
    {
        Cache::forever(self::CLAVE, (string) Str::ulid());
    }

    public static function version(): string
    {
        return (string) Cache::get(self::CLAVE, '0');
    }
}
