<?php

namespace App\Services\Viaje;

use App\Models\Cosecha;
use App\Models\Exportacion;
use App\Services\Rutas\EstimadorLlegada;
use App\Services\Rutas\Geo;
use App\Services\Rutas\Lugares;
use App\Services\Rutas\PorTierra;

/**
 * El viaje entero como se calculo, desde la parcela hasta el comprador: el
 * camino y a cuantas horas de salir toca cada paso (frontera, puerto, barco,
 * destino). Se guarda en exportacion.plan para comparar siempre contra lo
 * mismo y saber si va atrasado o si el camion se salio de la ruta.
 */
class PlanViaje
{
    public function __construct(private EstimadorLlegada $estimador)
    {
    }

    /** El plan guardado; si no hay (o cambio el destino), lo calcula y lo guarda. */
    public function de(Cosecha $cosecha): ?array
    {
        $x = $cosecha->exportacion;
        $origen = EstimadorLlegada::puntoParcela($cosecha->parcela);
        if (! $x || ! $origen || $x->lat_destino === null || $x->medio_transporte === 'avion') {
            return null;
        }

        $huella = md5(json_encode([
            array_map(fn ($n) => round($n, 5), $origen), round((float) $x->lat_destino, 5), round((float) $x->lng_destino, 5),
            $x->medio_transporte, $x->medio_transporte === 'barco' ? EstimadorLlegada::puerto($x) : null,
        ]));
        $plan = $x->plan;
        $sirve = ($plan['huella'] ?? null) === $huella;
        // Sin servicio de carreteras quedo en linea recta: se vuelve a probar al rato
        $reintentar = $sirve && $plan['aproximado'] && config('rutas.servicios_externos') && $plan['calculado_el'] < now()->subMinutes(30)->timestamp;
        if ($sirve && ! $reintentar) {
            return $plan;
        }

        $nuevo = $this->calcular($x, $origen, $cosecha) + [
            'huella' => $huella,
            'calculado_el' => now()->timestamp,
        ];
        // Lo que se guardo antes de borrar el GPS viejo no se pierde
        if (isset($plan['finales'])) {
            $nuevo['finales'] = $plan['finales'];
        }
        self::guardar($x, $nuevo);

        return $nuevo;
    }

    public static function guardar(Exportacion $x, array $plan): void
    {
        Exportacion::withoutTimestamps(fn () => $x->forceFill(['plan' => $plan])->save());
    }

    private function calcular(Exportacion $x, array $origen, Cosecha $cosecha): array
    {
        $destino = [(float) $x->lat_destino, (float) $x->lng_destino];
        $porBarco = $x->medio_transporte === 'barco';
        $tramos = $this->estimador->camino($origen, $destino, $porBarco ? 'barco' : 'camion', $x, false, false);

        $espera = fn (string $motivo) => (float) config("rutas.espera_{$motivo}_h");
        $frontera = self::cruzaFrontera($x) ? $espera('frontera') : 0.0;
        $pasos = [['clave' => 'parcela', 'lugar' => $cosecha->parcela?->nombre_parcela, 'lat' => $origen[0], 'lng' => $origen[1], 'horas' => 0.0]];

        $primero = $tramos[0]['medio'] === 'camion' ? $tramos[0] : null;
        $aproximado = in_array('aproximada', array_column($tramos, 'fuente'), true);
        if ($primero && $frontera) {
            $paso = $primero['fuente'] === 'aproximada' ? null : Lugares::frontera($primero['geometria']);
            $hasta = $paso ? Geo::largo(array_slice($primero['geometria'], 0, $paso['indice'] + 1)) / max(0.1, Geo::largo($primero['geometria'])) : null;
            $pasos[] = [
                'clave' => 'frontera',
                'lugar' => $paso['nombre'] ?? null, 'lat' => $paso['lat'] ?? null, 'lng' => $paso['lng'] ?? null,
                // sin saber por donde cruza no se inventa una fecha
                'horas' => $hasta === null ? null : self::conDescansos($primero['horas'] * $hasta),
            ];
        }

        $manejo = $primero['horas'] ?? 0.0;
        if ($porBarco) {
            $mar = collect($tramos)->firstWhere('medio', 'barco');
            $final = count($tramos) > 1 && end($tramos)['medio'] === 'camion' && end($tramos) !== $primero ? end($tramos) : null;
            $puerto = EstimadorLlegada::puerto($x);
            $enPuerto = self::conDescansos($manejo) + ($primero ? $frontera : 0.0);
            $zarpa = $enPuerto + $espera('puerto');
            $llega = $zarpa + $mar['horas'];
            $costa = end($mar['geometria']);
            $pasos[] = ['clave' => 'puerto', 'lugar' => $x->puerto_embarque, 'lat' => $puerto[0], 'lng' => $puerto[1], 'horas' => $enPuerto];
            $pasos[] = ['clave' => 'barco', 'lugar' => null, 'lat' => null, 'lng' => null, 'horas' => $zarpa];
            // Tierra adentro (Madrid): el barco llega a la costa y sigue en camion
            $pasos[] = ['clave' => 'destino', 'lugar' => $final ? null : $x->ciudad_destino, 'lat' => $costa[0], 'lng' => $costa[1], 'horas' => $llega];
            $total = self::conDescansos($manejo + ($final['horas'] ?? 0)) + ($enPuerto - self::conDescansos($manejo)) + $espera('puerto') + $mar['horas'] + $espera('aduana_destino');
        } else {
            $total = self::conDescansos($manejo) + $frontera;
        }
        $pasos[] = ['clave' => 'entregado', 'lugar' => $x->ciudad_destino, 'lat' => $destino[0], 'lng' => $destino[1], 'horas' => $total];

        return ['aproximado' => $aproximado, 'tramos' => $tramos, 'pasos' => $pasos, 'horas' => $total];
    }

    public static function cruzaFrontera(Exportacion $x): bool
    {
        return $x->medio_transporte === 'barco' || ! PorTierra::esBolivia($x->pais_destino);
    }

    /** Horas de manejo mas los descansos: un chofer no maneja 24 horas seguidas. */
    public static function conDescansos(float $manejo): float
    {
        $porDia = max(1, (float) config('rutas.horas_manejo_por_dia'));

        return $manejo + ($manejo > 0 ? floor(max(0, $manejo - 0.01) / $porDia) * (float) config('rutas.horas_descanso') : 0);
    }
}
