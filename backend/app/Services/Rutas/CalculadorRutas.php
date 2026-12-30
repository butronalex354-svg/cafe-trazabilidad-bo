<?php

namespace App\Services\Rutas;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * El camino de un tramo del envio, como en Google Maps:
 * - camion: por carretera (OpenRouteService con perfil de camion pesado si
 *   hay clave ORS_API_KEY; si no, OSRM), con sus km y horas de manejo;
 * - barco: por la red de rutas maritimas (RedMaritima), con sus km y horas
 *   de navegacion.
 * Si el servicio de carreteras no responde (o su camino no llega de verdad a
 * los dos puntos), se usa una linea recta con un tiempo aproximado (fuente
 * "aproximada"), para no dejar el mapa vacio.
 *
 * Cada tramo devuelve: geometria [[lat, lng], ...], km, horas y fuente.
 */
class CalculadorRutas
{
    /** La carretera mas cercana puede estar lejos de una parcela, pero no tanto. */
    private const KM_HASTA_LA_CARRETERA = 60;

    public function tramo(string $medio, array $desde, array $hasta): array
    {
        return $medio === 'barco' ? $this->porMar($desde, $hasta) : $this->porCarretera($desde, $hasta);
    }

    public function porCarretera(array $desde, array $hasta): array
    {
        $clave = 'ruta:camion:' . self::clave($desde, $hasta);
        if ($guardada = Cache::get($clave)) {
            return $guardada;
        }

        $ruta = null;
        if (config('rutas.servicios_externos')) {
            $ruta = $this->openRouteService($desde, $hasta) ?? $this->osrm($desde, $hasta);
        }

        if ($ruta) {
            // Un camino real no cambia: se guarda un mes
            Cache::put($clave, $ruta, now()->addDays(30));

            return $ruta;
        }

        // Sin servicio: linea recta. Se recuerda poco, para volver a probar pronto.
        $km = Geo::km($desde[0], $desde[1], $hasta[0], $hasta[1]) * 1.3; // las carreteras dan vueltas
        $aproximada = [
            'geometria' => Geo::simplificar([$desde, $hasta]),
            'km' => round($km, 1),
            'horas' => round($km / max(1, config('rutas.velocidad_camion_kmh')), 1),
            'fuente' => 'aproximada',
        ];
        Cache::put($clave, $aproximada, now()->addMinutes(10));

        return $aproximada;
    }

    public function porMar(array $desde, array $hasta): array
    {
        $clave = 'ruta:barco:' . self::clave($desde, $hasta);

        return Cache::remember($clave, now()->addDays(30), function () use ($desde, $hasta) {
            $resultado = RedMaritima::ruta($desde[0], $desde[1], $hasta[0], $hasta[1]);
            [$puntos, $km, $fuente] = $resultado
                ? [$resultado[0], $resultado[1], 'maritima']
                : [[$desde, $hasta], Geo::km($desde[0], $desde[1], $hasta[0], $hasta[1]), 'aproximada'];

            return [
                'geometria' => Geo::simplificar($puntos),
                'km' => round($km, 1),
                'horas' => round($km / max(1, config('rutas.velocidad_barco_kmh')), 1),
                'fuente' => $fuente,
            ];
        });
    }

    /** Camion pesado (perfil driving-hgv): sabe de pesos, alturas y caminos prohibidos para camiones. */
    private function openRouteService(array $desde, array $hasta): ?array
    {
        $clave = config('rutas.ors_api_key');
        if (! $clave) {
            return null;
        }
        try {
            $r = Http::timeout(15)
                ->withHeaders(['Authorization' => $clave, 'User-Agent' => config('rutas.user_agent')])
                ->post('https://api.openrouteservice.org/v2/directions/driving-hgv/geojson', [
                    'coordinates' => [[$desde[1], $desde[0]], [$hasta[1], $hasta[0]]],
                ]);
            $f = $r->successful() ? ($r->json('features.0') ?? null) : null;
            if (! $f || empty($f['geometry']['coordinates'])) {
                return null;
            }
            $puntos = array_map(fn ($c) => [$c[1], $c[0]], $f['geometry']['coordinates']);

            return $this->armar($desde, $hasta, $puntos, $f['properties']['summary']['distance'] ?? 0, $f['properties']['summary']['duration'] ?? 0, 1.0, 'openrouteservice');
        } catch (\Throwable $e) {
            Log::warning('OpenRouteService no respondio: ' . $e->getMessage());

            return null;
        }
    }

    /** OSRM calcula para un auto: las horas se corrigen con factor_camion. */
    private function osrm(array $desde, array $hasta): ?array
    {
        try {
            $url = rtrim(config('rutas.osrm_url'), '/') . sprintf(
                '/route/v1/driving/%F,%F;%F,%F',
                $desde[1], $desde[0], $hasta[1], $hasta[0]
            );
            $r = Http::timeout(15)
                ->withHeaders(['User-Agent' => config('rutas.user_agent')])
                ->get($url, ['overview' => 'full', 'geometries' => 'geojson']);
            if (! $r->successful() || $r->json('code') !== 'Ok' || ! $r->json('routes.0.geometry.coordinates')) {
                return null;
            }
            $puntos = array_map(fn ($c) => [$c[1], $c[0]], $r->json('routes.0.geometry.coordinates'));

            return $this->armar($desde, $hasta, $puntos, $r->json('routes.0.distance'), $r->json('routes.0.duration'), (float) config('rutas.factor_camion'), 'osrm');
        } catch (\Throwable $e) {
            Log::warning('OSRM no respondio: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * El servicio empieza y termina en la carretera mas cercana: se le
     * agregan los puntos reales (la parcela, el puerto) para que la linea
     * llegue hasta ellos.
     *
     * Si no hay carretera entre los dos (hay mar en medio), OSRM no avisa:
     * mueve un punto a otro continente y da un camino que no sirve. Ese
     * camino no se acepta.
     */
    private function armar(array $desde, array $hasta, array $puntos, float $metros, float $segundos, float $factor, string $fuente): ?array
    {
        $fin = end($puntos);
        if (Geo::km($desde[0], $desde[1], $puntos[0][0], $puntos[0][1]) > self::KM_HASTA_LA_CARRETERA
            || Geo::km($hasta[0], $hasta[1], $fin[0], $fin[1]) > self::KM_HASTA_LA_CARRETERA) {
            return null;
        }

        array_unshift($puntos, $desde);
        $puntos[] = $hasta;

        return [
            'geometria' => Geo::simplificar($puntos),
            'km' => round($metros / 1000, 1),
            'horas' => round($segundos / 3600 * $factor, 1),
            'fuente' => $fuente,
        ];
    }

    private static function clave(array $desde, array $hasta): string
    {
        return implode(',', array_map(fn ($x) => number_format((float) $x, 3, '.', ''), [$desde[0], $desde[1], $hasta[0], $hasta[1]]));
    }
}
