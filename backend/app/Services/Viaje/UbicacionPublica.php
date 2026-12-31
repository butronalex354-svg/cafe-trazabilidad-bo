<?php

namespace App\Services\Viaje;

use App\Models\Cosecha;
use App\Models\Envio;
use App\Services\Rutas\EstimadorLlegada;
use App\Services\Rutas\Geo;
use App\Services\Rutas\Lugares;
use Illuminate\Support\Carbon;

/**
 * Lo que la pagina publica del QR puede decir de donde va un camion cargado:
 * "cerca de Oruro", nunca el punto exacto (cualquiera con el codigo podria
 * salir a buscarlo). El punto exacto solo lo ven el administrador y el
 * comprador. Todo lo que se calcula para esa pagina parte del centro de la
 * ciudad mas cercana, para que ni los km ni la hora delaten el lugar.
 */
class UbicacionPublica
{
    public function __construct(private EstimadorLlegada $estimador)
    {
    }

    /** La posicion actual, corrida al centro de la ciudad mas cercana y sin la hora. */
    public function posicion(Cosecha $cosecha): ?array
    {
        $p = $this->estimador->posicionActual($cosecha);
        if (! $p || $p['tipo'] === 'origen') {
            return $p; // la parcela ya sale en la pagina
        }
        $dia = $p['hora']->copy()->setTimezone(config('app.zona_local'))->startOfDay()->setTime(12, 0);

        return ['hora' => $dia->isFuture() ? now() : $dia, 'precision_m' => null]
            + $this->punto($cosecha, $p['lat'], $p['lng'], $p['tipo'] === 'etapa' ? ($p['lugar'] ?? null) : null) + $p;
    }

    /** El seguimiento sin horas exactas: solo el dia. */
    public function sinHoras(?array $viaje, ?array $posicion): ?array
    {
        if (! $viaje) {
            return null;
        }
        $dia = fn (?string $iso) => $iso ? Carbon::parse($iso)->setTimezone(config('app.zona_local'))->setTime(12, 0)->toIso8601String() : null;

        $s = &$viaje['situacion'];
        if (isset($s['hora'])) {
            $s['hora'] = $dia($s['hora']);
        }
        $s['con_hora'] = false;
        if ($s['clave'] === 'en_camino') {
            $s['lugar'] = $posicion['lugar'] ?? null;
            $s['cerca'] = true;
        }
        unset($s);
        $viaje['pasos'] = array_map(fn ($p) => [
            'fecha_calculada' => $dia($p['fecha_calculada']),
            'fecha_real' => $dia($p['fecha_real']),
            'con_hora' => false,
            // las fotos no salen en el QR: ni siquiera que existen
            'pruebas' => array_values(array_diff($p['pruebas'], ['foto'])),
        ] + $p, $viaje['pasos']);
        if ($viaje['sin_noticias']) {
            $viaje['sin_noticias']['desde'] = $dia($viaje['sin_noticias']['desde']);
        }
        $viaje['llegada_plan'] = $dia($viaje['llegada_plan']);

        return $viaje;
    }

    /**
     * Para la pagina publica: mientras el lote viaja, la ultima etapa se
     * muestra en el centro de la ciudad y su camino se corta antes de llegar.
     */
    public function esconderUltimaEtapa(Cosecha $cosecha): void
    {
        $envios = $cosecha->envios->sortBy([['fecha', 'asc'], ['id', 'asc']])->values();
        if ($envios->contains('estado', 'entregado')) {
            return;
        }
        $ultima = $envios->last(fn (Envio $e) => $e->lat !== null);
        $parcela = EstimadorLlegada::puntoParcela($cosecha->parcela);
        if (! $ultima || ($parcela && Geo::km($ultima->lat, $ultima->lng, $parcela[0], $parcela[1]) <= 1)) {
            return;
        }

        $exacto = [$ultima->lat, $ultima->lng];
        $publico = $this->punto($cosecha, $exacto[0], $exacto[1], $ultima->lugar);
        if ($publico['lat'] === $exacto[0] && $publico['lng'] === $exacto[1]) {
            return; // el puerto: es publico
        }
        // Se borra el camino en circulos de 30 km alrededor de la ciudad: donde
        // termina la linea solo dice eso, no donde esta el camion
        $radio = 30 * max(1, ceil(Geo::km($exacto[0], $exacto[1], $publico['lat'], $publico['lng']) / 30));
        $centro = [$publico['lat'], $publico['lng']];
        $cortar = function (?array $linea) use ($centro, $radio) {
            if (! $linea) {
                return $linea;
            }
            $queda = [];
            foreach ($linea as $p) {
                if (Geo::km($p[0], $p[1], $centro[0], $centro[1]) <= $radio) {
                    break;
                }
                $queda[] = $p;
            }

            return [...($queda ?: [$linea[0]]), $centro];
        };

        $tramos = $ultima->tramos;
        if ($tramos) {
            $i = array_key_last($tramos);
            $tramos[$i]['geometria'] = $cortar($tramos[$i]['geometria']);
            $tramos[$i]['km'] = round(Geo::largo($tramos[$i]['geometria']));
        }
        $ruta = $cortar($ultima->ruta);
        // Solo cambia lo que se responde: nunca se guarda
        $ultima->setRawAttributes(array_merge($ultima->getAttributes(), [
            'lat' => $publico['lat'],
            'lng' => $publico['lng'],
            'lugar' => $publico['lugar'],
            'ruta' => $ruta ? json_encode($ruta) : null,
            'tramos' => $tramos ? json_encode($tramos) : null,
            'distancia_km' => $ruta ? round(Geo::largo($ruta)) : ($tramos ? round(array_sum(array_column($tramos, 'km'))) : null),
            'duracion_h' => null,
        ]));
    }

    /** @return array{lat: float, lng: float, lugar: ?string} */
    private function punto(Cosecha $cosecha, float $lat, float $lng, ?string $lugar): array
    {
        $x = $cosecha->exportacion;
        if ($x?->medio_transporte === 'barco') {
            $puerto = EstimadorLlegada::puerto($x);
            if (Geo::km($lat, $lng, $puerto[0], $puerto[1]) <= 30) {
                return ['lat' => $puerto[0], 'lng' => $puerto[1], 'lugar' => $x->puerto_embarque];
            }
        }
        if ($ciudad = Lugares::cerca($lat, $lng)) {
            return ['lat' => $ciudad['lat'], 'lng' => $ciudad['lng'], 'lugar' => $ciudad['nombre']];
        }

        // En el mar o al otro lado: el nombre que puso la cooperativa y el punto a unos 10 km
        return ['lat' => round($lat, 1), 'lng' => round($lng, 1), 'lugar' => $lugar];
    }
}
