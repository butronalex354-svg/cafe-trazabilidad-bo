<?php

namespace App\Services\Rutas;

/**
 * Cuentas con coordenadas. Los puntos siempre van como [lat, lng], igual
 * que en Leaflet (el mapa del frontend).
 */
final class Geo
{
    /** Distancia en km entre dos puntos (formula del haversine). */
    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $r * 2 * asin(min(1.0, sqrt($a)));
    }

    /** Largo total de una linea en km. */
    public static function largo(array $puntos): float
    {
        $total = 0.0;
        for ($i = 1; $i < count($puntos); $i++) {
            $total += self::km($puntos[$i - 1][0], $puntos[$i - 1][1], $puntos[$i][0], $puntos[$i][1]);
        }

        return $total;
    }

    /**
     * Para que una ruta por el Pacifico no cruce todo el mapa al pasar el
     * meridiano 180: cada longitud se acerca a la anterior sumando o
     * restando 360 (Leaflet la dibuja seguida).
     */
    public static function continuar(array $puntos): array
    {
        $salida = [];
        $anterior = null;
        foreach ($puntos as [$lat, $lng]) {
            if ($anterior !== null) {
                while ($lng - $anterior > 180) {
                    $lng -= 360;
                }
                while ($lng - $anterior < -180) {
                    $lng += 360;
                }
            }
            $salida[] = [$lat, $lng];
            $anterior = $lng;
        }

        return $salida;
    }

    /**
     * Deja la linea con a lo sumo $maximo puntos (Douglas-Peucker), sin
     * cambiar su forma a la vista, y con 5 decimales (un metro).
     */
    public static function simplificar(array $puntos, int $maximo = 400): array
    {
        $puntos = array_values($puntos);
        if (count($puntos) > $maximo) {
            $tolerancia = 0.0002;
            do {
                $resultado = self::douglasPeucker($puntos, $tolerancia);
                $tolerancia *= 2;
            } while (count($resultado) > $maximo);
            $puntos = $resultado;
        }

        return array_map(fn ($p) => [round((float) $p[0], 5), round((float) $p[1], 5)], $puntos);
    }

    private static function douglasPeucker(array $p, float $tolerancia): array
    {
        $n = count($p);
        $guardar = array_fill(0, $n, false);
        $guardar[0] = $guardar[$n - 1] = true;
        $pila = [[0, $n - 1]];

        while ($pila) {
            [$a, $b] = array_pop($pila);
            $maxima = 0.0;
            $indice = -1;
            for ($i = $a + 1; $i < $b; $i++) {
                $d = self::distanciaALinea($p[$i], $p[$a], $p[$b]);
                if ($d > $maxima) {
                    $maxima = $d;
                    $indice = $i;
                }
            }
            if ($indice > 0 && $maxima > $tolerancia) {
                $guardar[$indice] = true;
                $pila[] = [$a, $indice];
                $pila[] = [$indice, $b];
            }
        }

        $salida = [];
        foreach ($p as $i => $punto) {
            if ($guardar[$i]) {
                $salida[] = $punto;
            }
        }

        return $salida;
    }

    /**
     * A cuantos km pasa una linea de un punto, y en que pedazo de la linea
     * (el indice de su primer vertice).
     *
     * @return array{0: float, 1: int}
     */
    public static function cercaDeLinea(array $punto, array $linea): array
    {
        [$lat, $lng] = $punto;
        // Plano local en km alrededor del punto: de sobra para decir "cerca"
        $kmLng = 111.32 * cos(deg2rad($lat));
        $plano = fn ($p) => [($p[0] - $lat) * 110.57, ($p[1] - $lng) * $kmLng];

        $menor = INF;
        $indice = 0;
        $n = count($linea);
        if ($n === 1) {
            return [self::km($lat, $lng, $linea[0][0], $linea[0][1]), 0];
        }
        for ($i = 1; $i < $n; $i++) {
            $d = self::distanciaALinea([0.0, 0.0], $plano($linea[$i - 1]), $plano($linea[$i]));
            if ($d < $menor) {
                $menor = $d;
                $indice = $i - 1;
            }
        }

        return [$menor, $indice];
    }

    /** Distancia (en las unidades de los puntos, en el plano) de un punto a un segmento. */
    private static function distanciaALinea(array $p, array $a, array $b): float
    {
        [$y, $x] = $p;
        [$y1, $x1] = $a;
        [$y2, $x2] = $b;
        $dx = $x2 - $x1;
        $dy = $y2 - $y1;
        $largo = $dx * $dx + $dy * $dy;
        if ($largo == 0.0) {
            return sqrt(($x - $x1) ** 2 + ($y - $y1) ** 2);
        }
        $t = max(0.0, min(1.0, (($x - $x1) * $dx + ($y - $y1) * $dy) / $largo));

        return sqrt(($x - ($x1 + $t * $dx)) ** 2 + ($y - ($y1 + $t * $dy)) ** 2);
    }
}
