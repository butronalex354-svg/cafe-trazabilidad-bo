<?php

namespace App\Services\Rutas;

/**
 * Rutas por mar: el camino mas corto entre dos puntos por la red de rutas
 * maritimas del mundo (resources/geo/red_maritima.json, sacada de la
 * libreria searoute-py, Apache 2.0, que se basa en Eurostat SeaRoute y en
 * la red de rutas de navegacion de Oak Ridge National Laboratory).
 *
 * Asi la ruta Arica - Hamburgo pasa por el canal de Panama y no cruza
 * tierra firme, como pasaria con una linea recta.
 */
final class RedMaritima
{
    /** @var array<int, array{0: float, 1: float}>|null [lng, lat] */
    private static ?array $nodos = null;

    /** @var array<int, array<int, float>>|null vecinos con sus km */
    private static ?array $vecinos = null;

    private static function cargar(): void
    {
        if (self::$nodos !== null) {
            return;
        }
        $datos = json_decode(file_get_contents(resource_path('geo/red_maritima.json')), true);
        self::$nodos = $datos['nodos'];
        $vecinos = [];
        foreach ($datos['aristas'] as [$a, $b, $km]) {
            $vecinos[$a][$b] = (float) $km;
            $vecinos[$b][$a] = (float) $km;
        }
        self::$vecinos = $vecinos;
    }

    /**
     * @return array{0: array<int, array{0: float, 1: float}>, 1: float}|null
     *         [puntos [lat, lng], km] o null si no hay camino
     */
    public static function ruta(float $lat1, float $lng1, float $lat2, float $lng2): ?array
    {
        self::cargar();
        $origen = self::masCercano($lat1, $lng1);
        $destino = self::masCercano($lat2, $lng2);

        if ($origen === $destino) {
            $puntos = [[$lat1, $lng1], [$lat2, $lng2]];

            return [$puntos, Geo::largo($puntos)];
        }

        // Dijkstra (la cola de PHP saca primero la prioridad mas alta: se usa -distancia)
        $distancia = [$origen => 0.0];
        $previo = [];
        $listo = [];
        $cola = new \SplPriorityQueue();
        $cola->setExtractFlags(\SplPriorityQueue::EXTR_DATA);
        $cola->insert($origen, 0.0);

        while (! $cola->isEmpty()) {
            $u = $cola->extract();
            if (isset($listo[$u])) {
                continue;
            }
            $listo[$u] = true;
            if ($u === $destino) {
                break;
            }
            foreach (self::$vecinos[$u] ?? [] as $v => $km) {
                $nueva = $distancia[$u] + $km;
                if (! isset($distancia[$v]) || $nueva < $distancia[$v]) {
                    $distancia[$v] = $nueva;
                    $previo[$v] = $u;
                    $cola->insert($v, -$nueva);
                }
            }
        }

        if (! isset($listo[$destino])) {
            return null;
        }

        $camino = [$destino];
        while (end($camino) !== $origen) {
            $camino[] = $previo[end($camino)];
        }

        $puntos = [[$lat1, $lng1]];
        foreach (array_reverse($camino) as $i) {
            [$lng, $lat] = self::$nodos[$i];
            $puntos[] = [$lat, $lng];
        }
        $puntos[] = [$lat2, $lng2];
        $puntos = Geo::continuar($puntos);

        return [$puntos, Geo::largo($puntos)];
    }

    /**
     * Donde llega el barco para un lugar: el punto de la red mas cercano
     * [lat, lng]. Si el lugar esta tierra adentro (Madrid, Zurich...), de
     * ese punto en adelante se sigue en camion.
     */
    public static function puntoEnMar(float $lat, float $lng): array
    {
        self::cargar();
        [$x, $y] = self::$nodos[self::masCercano($lat, $lng)];

        return [(float) $y, (float) $x];
    }

    /** El punto de la red mas cercano (en el mar) a un lugar. */
    private static function masCercano(float $lat, float $lng): int
    {
        $mejor = 0;
        $menor = INF;
        $cosLat = cos(deg2rad($lat));
        foreach (self::$nodos as $i => [$x, $y]) {
            $dx = abs($x - $lng);
            if ($dx > 180) {
                $dx = 360 - $dx;
            }
            $d = ($dx * $cosLat) ** 2 + ($y - $lat) ** 2;
            if ($d < $menor) {
                $menor = $d;
                $mejor = $i;
            }
        }

        return $mejor;
    }
}
