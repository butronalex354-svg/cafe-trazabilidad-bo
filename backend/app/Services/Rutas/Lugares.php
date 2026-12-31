<?php

namespace App\Services\Rutas;

/**
 * Nombres de lugares sin llamar a ningun servicio de internet: la ciudad mas
 * cercana a un punto ("cerca de Oruro") y los pasos de frontera de Bolivia.
 * Las ciudades (resources/geo/ciudades.json) salen de GeoNames
 * (geonames.org, licencia CC BY 4.0): [nombre, pais, lat, lng].
 */
final class Lugares
{
    /** Mas lejos que esto ya no se dice "cerca de". */
    private const KM_CERCA = 200;

    /** Pasos de frontera por donde sale la carga: [nombre, lat, lng] */
    private const PASOS = [
        ['Tambo Quemado', -18.283, -69.033],
        ['Pisiga', -19.264, -68.599],
        ['Desaguadero', -16.568, -69.034],
        ['Kasani', -16.217, -69.100],
        ['Charaña', -17.593, -69.445],
        ['Villazón', -22.087, -65.594],
        ['Yacuiba', -22.045, -63.678],
        ['Bermejo', -22.732, -64.337],
        ['Puerto Suárez', -19.024, -57.711],
        ['San Matías', -16.360, -58.400],
        ['Cobija', -11.027, -68.769],
        ['Guayaramerín', -10.826, -65.358],
        ['Ibibobo', -21.542, -62.996],
        ['Ollagüe', -21.224, -68.253],
    ];

    private static ?array $ciudades = null;

    /** @return array{nombre: string, pais: string, lat: float, lng: float, km: float}|null */
    public static function cerca(float $lat, float $lng): ?array
    {
        self::$ciudades ??= json_decode(file_get_contents(resource_path('geo/ciudades.json')), true);

        $mejor = null;
        $menor = self::KM_CERCA;
        foreach (self::$ciudades as $c) {
            // Un grado de latitud son 111 km: descarta rapido las que estan lejos
            if (abs($c[2] - $lat) * 111 > $menor) {
                continue;
            }
            $km = Geo::km($lat, $lng, $c[2], $c[3]);
            if ($km < $menor) {
                $menor = $km;
                $mejor = $c;
            }
        }

        return $mejor ? ['nombre' => $mejor[0], 'pais' => $mejor[1], 'lat' => (float) $mejor[2], 'lng' => (float) $mejor[3], 'km' => round($menor, 1)] : null;
    }

    /** ¿El punto esta fuera de Bolivia? (segun la ciudad mas cercana) */
    public static function fueraDeBolivia(float $lat, float $lng): bool
    {
        $lugar = self::cerca($lat, $lng);

        return $lugar !== null && $lugar['pais'] !== 'Bolivia';
    }

    /**
     * Por que paso de frontera sale de Bolivia un camino por carretera: el
     * ultimo que toca. null si el camino no pasa por ninguno conocido.
     *
     * @return array{nombre: string, lat: float, lng: float, indice: int}|null
     */
    public static function frontera(array $geometria): ?array
    {
        $paso = null;
        foreach (self::PASOS as [$nombre, $lat, $lng]) {
            [$km, $indice] = Geo::cercaDeLinea([$lat, $lng], $geometria);
            if ($km <= 15 && ($paso === null || $indice > $paso['indice'])) {
                $paso = ['nombre' => $nombre, 'lat' => $lat, 'lng' => $lng, 'indice' => $indice];
            }
        }

        return $paso;
    }
}
