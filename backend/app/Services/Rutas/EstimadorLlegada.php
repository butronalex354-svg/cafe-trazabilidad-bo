<?php

namespace App\Services\Rutas;

use App\Models\Cosecha;
use App\Models\Envio;
use App\Models\Exportacion;
use App\Models\Parcela;
use Illuminate\Support\Carbon;

/**
 * Donde esta el lote ahora y cuanto le falta para llegar, como el "llegas
 * en 3 h" de Google Maps, pero para un envio de cafe:
 * - el punto actual es lo ultimo que se sabe: el GPS del chofer o la
 *   ultima etapa cargada (lo que sea mas nuevo);
 * - lo que falta se calcula por carretera y, si va en barco, por mar;
 * - al tiempo de manejo se le suman los descansos del chofer (no maneja
 *   24 horas seguidas) y las esperas en la frontera, el puerto y la aduana.
 */
class EstimadorLlegada
{
    /** Mas lejos que esto de la costa, el destino esta "tierra adentro". */
    private const KM_COSTA = 50;

    public function __construct(private CalculadorRutas $rutas)
    {
    }

    /** Lo ultimo que se sabe de donde esta el lote. */
    public function posicionActual(Cosecha $cosecha): ?array
    {
        $candidatos = [];

        $etapa = $this->etapasConPunto($cosecha)->last();
        if ($etapa) {
            $candidatos[] = [
                'lat' => (float) $etapa->lat,
                'lng' => (float) $etapa->lng,
                'hora' => $this->horaEtapa($etapa),
                'tipo' => 'etapa',
                'lugar' => $etapa->lugar,
                'estado' => $etapa->estado,
            ];
        }

        $gps = $cosecha->posiciones()->orderByDesc('registrado_en')->orderByDesc('id')->first();
        if ($gps) {
            $candidatos[] = [
                'lat' => (float) $gps->lat,
                'lng' => (float) $gps->lng,
                'hora' => $gps->registrado_en->copy(),
                'tipo' => 'gps',
                'precision_m' => $gps->precision_m,
            ];
        }

        if (! $candidatos) {
            $origen = self::puntoParcela($cosecha->parcela);

            return $origen ? ['lat' => $origen[0], 'lng' => $origen[1], 'hora' => null, 'tipo' => 'origen'] : null;
        }

        usort($candidatos, fn ($a, $b) => $b['hora'] <=> $a['hora']);

        return $candidatos[0];
    }

    /**
     * Lo que falta hasta el destino y la hora estimada de llegada.
     * null si el lote no tiene destino con punto en el mapa.
     *
     * @param  array|null  $posicion  desde donde contar (la pagina publica usa
     *                                un punto aproximado, no el exacto)
     */
    public function estimar(Cosecha $cosecha, ?array $posicion = null): ?array
    {
        $x = $cosecha->exportacion;
        if (! $x || $x->lat_destino === null) {
            return null;
        }

        $envios = $cosecha->envios->sortBy([['fecha', 'asc'], ['id', 'asc']])->values();
        if ($envios->last()?->estado === 'entregado') {
            return ['entregado' => true];
        }
        // Avion (lotes viejos): no se calcula, depende de la aerolinea
        if ($x->medio_transporte === 'avion') {
            return null;
        }

        $posicion ??= $this->posicionActual($cosecha);
        if (! $posicion) {
            return null;
        }

        $desde = [$posicion['lat'], $posicion['lng']];
        $destino = [(float) $x->lat_destino, (float) $x->lng_destino];
        // Ya cruzo la frontera: lo dijo la cooperativa o el punto ya esta en otro pais
        $pasoAduana = $envios->contains('estado', 'en_aduana')
            || ($posicion['tipo'] !== 'origen' && Lugares::fueraDeBolivia($desde[0], $desde[1]));
        $tramos = [];
        $esperas = [];

        if ($x->medio_transporte === 'barco') {
            $puerto = self::puerto($x);
            $etapas = $this->etapasConPunto($cosecha);
            $ultimaEtapa = $etapas->last();
            // Alguna etapa llego por mar: el lote ya salio de Sudamerica
            $yaNavego = $etapas->contains(fn (Envio $e) => $e->navego());
            $enMar = $ultimaEtapa && $ultimaEtapa->medio === 'barco' && $posicion['tipo'] === 'etapa';
            $enPuerto = Geo::km($desde[0], $desde[1], $puerto[0], $puerto[1]) <= 30;

            if ($yaNavego && ! $enMar) {
                // Ya desembarco y va por tierra hasta el destino
                $tramos[] = ['medio' => 'camion'] + $this->rutas->porCarretera($desde, $destino);
            } else {
                if (! $yaNavego && ! $enPuerto && ! $pasoAduana) {
                    $esperas[] = ['motivo' => 'frontera', 'horas' => (float) config('rutas.espera_frontera_h')];
                }
                if (! $yaNavego) {
                    $esperas[] = ['motivo' => 'puerto', 'horas' => (float) config('rutas.espera_puerto_h')];
                }
                $tramos = $this->tramosPorBarco($desde, $destino, $puerto, $enMar);
                // Si ya esta en la aduana del pais de destino, esa espera ya empezo
                $enAduanaDestino = $enMar && $envios->last()?->estado === 'en_aduana';
                if (! $enAduanaDestino) {
                    $esperas[] = ['motivo' => 'aduana_destino', 'horas' => (float) config('rutas.espera_aduana_destino_h')];
                }
            }
        } else {
            $tramos[] = ['medio' => 'camion'] + $this->rutas->porCarretera($desde, $destino);
            if (! $pasoAduana && ! PorTierra::esBolivia($x->pais_destino)) {
                $esperas[] = ['motivo' => 'frontera', 'horas' => (float) config('rutas.espera_frontera_h')];
            }
        }

        $manejo = array_sum(array_map(fn ($t) => $t['medio'] === 'camion' ? $t['horas'] : 0, $tramos));
        $navegacion = array_sum(array_map(fn ($t) => $t['medio'] === 'barco' ? $t['horas'] : 0, $tramos));
        $porDia = max(1, (float) config('rutas.horas_manejo_por_dia'));
        $descansos = $manejo > 0 ? floor(max(0, $manejo - 0.01) / $porDia) * (float) config('rutas.horas_descanso') : 0;
        $horasEspera = array_sum(array_column($esperas, 'horas'));
        $total = $manejo + $descansos + $navegacion + $horasEspera;

        // Si todavia no salio se cuenta desde ahora. Si ya viaja, desde la hora en
        // que se lo vio: un barco que lleva dos semanas en el mar sin noticias no
        // atrasa su llegada un dia por cada dia que pasa.
        $zona = config('app.zona_local');
        $base = now($zona);
        $enViaje = $posicion['hora'] && ($posicion['tipo'] === 'gps' || ($posicion['estado'] ?? null) !== 'listo_transporte');
        if ($posicion['hora'] && ($enViaje || $posicion['hora']->greaterThan($base))) {
            $base = $posicion['hora']->copy()->setTimezone($zona);
        }
        $llegada = $base->copy()->addMinutes((int) round($total * 60));

        return [
            'entregado' => false,
            'desde' => [
                'lat' => $posicion['lat'],
                'lng' => $posicion['lng'],
                'tipo' => $posicion['tipo'],
                'lugar' => $posicion['lugar'] ?? null,
                'hora' => $posicion['hora']?->copy()->setTimezone($zona)->toIso8601String(),
                'precision_m' => $posicion['precision_m'] ?? null,
            ],
            'tramos' => $tramos,
            'km_restantes' => round(array_sum(array_column($tramos, 'km'))),
            'horas' => [
                'manejo' => round($manejo, 1),
                'descansos' => round($descansos, 1),
                'navegacion' => round($navegacion, 1),
                'esperas' => round($horasEspera, 1),
                'total' => round($total, 1),
            ],
            'esperas' => $esperas,
            'llegada_estimada' => $llegada->toIso8601String(),
            // Ya tendria que haber llegado y nadie lo confirmo
            'vencida' => $llegada->isPast(),
            'aproximada' => collect($tramos)->contains('fuente', 'aproximada'),
        ];
    }

    /**
     * Por donde viajo el lote para llegar a una etapa nueva, desde el punto
     * anterior: el recorrido que grabo el GPS del chofer y, de ahi en
     * adelante, el camino por carretera o por mar. Vacio si no se sabe de
     * donde salio.
     *
     * @return array<int, array{medio: string, geometria: array, km: float, horas: float, fuente: string}>
     */
    public function caminoHasta(Cosecha $cosecha, string $medio, float $lat, float $lng): array
    {
        $etapas = $this->etapasConPunto($cosecha);
        $anterior = $etapas->last();
        $desde = $anterior ? [(float) $anterior->lat, (float) $anterior->lng] : self::puntoParcela($cosecha->parcela);
        if (! $desde) {
            return [];
        }

        $x = $cosecha->exportacion;
        $yaNavego = $etapas->contains(fn (Envio $e) => $e->navego());
        $tramos = [];

        // Lo que grabo el GPS del chofer, hasta donde el llego con la carga:
        // el puerto si va en barco, o el punto nuevo. (Si dejo el celular
        // compartiendo, lo que sigue es su viaje de vuelta.)
        $vaAlPuerto = $x?->medio_transporte === 'barco' && ! $yaNavego
            && ($medio === 'barco' || PorTierra::alOtroLadoDelMar($lat, $lng));
        $meta = $vaAlPuerto ? self::puerto($x) : [$lat, $lng];
        $yaEstaba = $vaAlPuerto && Geo::km($desde[0], $desde[1], $meta[0], $meta[1]) <= 30;
        if (($medio === 'camion' || $vaAlPuerto) && ! $yaEstaba) {
            $gps = $cosecha->posiciones()
                ->when($anterior, fn ($q) => $q->where('registrado_en', '>', $this->horaEtapa($anterior)->copy()->setTimezone(config('app.timezone'))))
                ->orderBy('registrado_en')
                ->get();
            $llego = $gps->search(fn ($p) => Geo::km($p->lat, $p->lng, $meta[0], $meta[1]) <= ($vaAlPuerto ? 30 : 3));
            if ($llego !== false) {
                $gps = $gps->take($llego + 1);
            }
            // Del otro lado del mar, el GPS que quedo en Bolivia no es de este tramo
            $esDeEsteTramo = ! $yaNavego || ($gps->isNotEmpty() && Geo::km($desde[0], $desde[1], $gps->first()->lat, $gps->first()->lng) < 300);
            if ($gps->count() >= 2 && $esDeEsteTramo) {
                $puntos = array_merge([$desde], $gps->map(fn ($p) => [$p->lat, $p->lng])->all());
                $tramos[] = [
                    'medio' => 'camion',
                    'geometria' => Geo::simplificar($puntos),
                    'km' => round(Geo::largo($puntos), 1),
                    'horas' => round($gps->first()->registrado_en->diffInMinutes($gps->last()->registrado_en) / 60, 1),
                    'fuente' => 'gps',
                ];
                $desde = [$gps->last()->lat, $gps->last()->lng];
            }
        }

        return array_merge($tramos, $this->camino($desde, [$lat, $lng], $medio, $x, $yaNavego, $anterior?->medio === 'barco'));
    }

    /**
     * El camino entre dos puntos de un envio. Si va en barco y el punto nuevo
     * esta al otro lado del mar, son varios tramos: camion hasta el puerto,
     * barco y, si queda tierra adentro, camion otra vez.
     */
    public function camino(array $desde, array $hasta, string $medio, ?Exportacion $x, bool $yaNavego, bool $enMar): array
    {
        if ($x?->medio_transporte === 'barco') {
            $cruzaElMar = ! $yaNavego && PorTierra::alOtroLadoDelMar($hasta[0], $hasta[1]);
            if ($cruzaElMar || ($medio === 'barco' && (! $yaNavego || $enMar))) {
                return $this->tramosPorBarco($desde, $hasta, self::puerto($x), $enMar);
            }
        }

        return [['medio' => $medio] + $this->rutas->tramo($medio, $desde, $hasta)];
    }

    /** Camion hasta el puerto (si todavia no esta ahi), barco y, tierra adentro, camion. */
    private function tramosPorBarco(array $desde, array $hasta, array $puerto, bool $enMar): array
    {
        $tramos = [];
        if (! $enMar) {
            if (Geo::km($desde[0], $desde[1], $puerto[0], $puerto[1]) > 30) {
                $tramos[] = ['medio' => 'camion'] + $this->rutas->porCarretera($desde, $puerto);
            }
            $desde = $puerto;
        }

        // Destino tierra adentro (Madrid, Zurich...): el barco llega a la
        // costa mas cercana y de ahi sigue en camion, no en linea recta
        $llegada = RedMaritima::puntoEnMar($hasta[0], $hasta[1]);
        $tierraAdentro = Geo::km($llegada[0], $llegada[1], $hasta[0], $hasta[1]) > self::KM_COSTA;
        $yaDesembarco = $enMar && $tierraAdentro && Geo::km($desde[0], $desde[1], $llegada[0], $llegada[1]) <= self::KM_COSTA;
        if (! $yaDesembarco) {
            $tramos[] = ['medio' => 'barco'] + $this->rutas->porMar($desde, $tierraAdentro ? $llegada : $hasta);
        }
        if ($tierraAdentro) {
            $tramos[] = ['medio' => 'camion'] + $this->rutas->porCarretera($yaDesembarco ? $desde : $llegada, $hasta);
        }

        return $tramos;
    }

    /**
     * Como hizo el ultimo pedazo hasta el destino final. Si iba en barco y no
     * se cargo ninguna etapa por mar, falta contar el viaje entero.
     */
    public function medioDeLaEntrega(Cosecha $cosecha): string
    {
        $faltaElMar = $cosecha->exportacion?->medio_transporte === 'barco'
            && ! $cosecha->envios->contains(fn (Envio $e) => $e->navego());

        return $faltaElMar ? 'barco' : $this->medioSugerido($cosecha);
    }

    /**
     * Medio del tramo que llega a una etapa nueva: en un envio por barco,
     * desde el puerto en adelante se viaja por mar.
     */
    public function medioSugerido(Cosecha $cosecha): string
    {
        $x = $cosecha->exportacion;
        if (! $x || $x->medio_transporte !== 'barco') {
            return 'camion';
        }
        $ultima = $this->etapasConPunto($cosecha)->last();
        if (! $ultima) {
            return 'camion';
        }
        if ($ultima->medio === 'barco') {
            // Ya desembarco en la costa y el destino esta tierra adentro: sigue en camion
            if ($x->lat_destino !== null) {
                $llegada = RedMaritima::puntoEnMar((float) $x->lat_destino, (float) $x->lng_destino);
                $tierraAdentro = Geo::km($llegada[0], $llegada[1], (float) $x->lat_destino, (float) $x->lng_destino) > self::KM_COSTA;
                if ($tierraAdentro && Geo::km((float) $ultima->lat, (float) $ultima->lng, $llegada[0], $llegada[1]) <= self::KM_COSTA) {
                    return 'camion';
                }
            }

            return 'barco';
        }
        $puerto = self::puerto($x);

        return Geo::km((float) $ultima->lat, (float) $ultima->lng, $puerto[0], $puerto[1]) <= 30 ? 'barco' : 'camion';
    }

    /** Hasta donde lleva la carga el camion que sale de Bolivia: el puerto o el destino. */
    public function metaDelCamion(Cosecha $cosecha): ?array
    {
        $x = $cosecha->exportacion;
        if ($x?->medio_transporte === 'barco') {
            return self::puerto($x);
        }

        return $x && $x->lat_destino !== null ? [(float) $x->lat_destino, (float) $x->lng_destino] : null;
    }

    /** Ya se entrego, o la cooperativa ya cargo que el lote esta en el puerto (o en el mar). */
    public function camionTermino(Cosecha $cosecha): bool
    {
        $x = $cosecha->exportacion;
        if ($cosecha->envios->contains('estado', 'entregado')) {
            return true;
        }
        if ($x?->medio_transporte !== 'barco') {
            return false;
        }
        $puerto = self::puerto($x);

        return $cosecha->envios->contains(fn (Envio $e) => $e->navego()
            || ($e->lat !== null && Geo::km((float) $e->lat, (float) $e->lng, $puerto[0], $puerto[1]) <= 30));
    }

    /** Puerto de embarque de un envio por barco (Arica si no se eligio). */
    public static function puerto($exportacion): array
    {
        if ($exportacion->lat_puerto !== null) {
            return [(float) $exportacion->lat_puerto, (float) $exportacion->lng_puerto];
        }
        $arica = config('rutas.puertos.arica');

        return [$arica['lat'], $arica['lng']];
    }

    public static function puntoParcela(?Parcela $parcela): ?array
    {
        if (! $parcela) {
            return null;
        }
        if ($parcela->ubicacion) {
            $partes = array_map('trim', explode(',', $parcela->ubicacion));
            if (count($partes) === 2 && is_numeric($partes[0]) && is_numeric($partes[1])) {
                return [(float) $partes[0], (float) $partes[1]];
            }
        }
        $borde = $parcela->poligono;
        if (is_array($borde) && count($borde) >= 3) {
            $lat = array_sum(array_column($borde, 0)) / count($borde);
            $lng = array_sum(array_column($borde, 1)) / count($borde);

            return [$lat, $lng];
        }

        return null;
    }

    private function etapasConPunto(Cosecha $cosecha)
    {
        return $cosecha->envios()
            ->whereNotNull('lat')
            ->orderBy('fecha')
            ->orderBy('id')
            ->get();
    }

    /**
     * La etapa solo guarda el dia: se toma la hora en que se cargo si fue
     * ese mismo dia, y si no, el mediodia.
     */
    public function horaEtapa(Envio $etapa): Carbon
    {
        $zona = config('app.zona_local');
        $dia = Carbon::parse($etapa->fecha->format('Y-m-d'), $zona);
        $cargada = $etapa->created_at?->copy()->setTimezone($zona);
        if ($cargada && $cargada->isSameDay($dia)) {
            return $cargada;
        }

        return $dia->setTime(12, 0);
    }
}
