<?php

namespace App\Services\Rutas;

use Illuminate\Support\Str;

/**
 * A que paises se puede llegar solo en camion desde Bolivia. A los demas hay
 * mar de por medio: el lote va en camion hasta el puerto y de ahi en barco.
 */
final class PorTierra
{
    /** El pais puede venir con o sin tildes y en mayusculas o minusculas. */
    public static function llega(?string $pais): bool
    {
        $buscado = self::normalizar($pais);

        return $buscado !== '' && in_array($buscado, array_map(self::normalizar(...), config('rutas.paises_por_tierra')), true);
    }

    public static function esBolivia(?string $pais): bool
    {
        return self::normalizar($pais) === 'bolivia';
    }

    /** Un punto fuera de Sudamerica: desde Bolivia solo se llega cruzando el mar. */
    public static function alOtroLadoDelMar(float $lat, float $lng): bool
    {
        return $lat < -56 || $lat > 13 || $lng < -82 || $lng > -34;
    }

    private static function normalizar(?string $pais): string
    {
        return Str::lower(Str::ascii(trim((string) $pais)));
    }
}
