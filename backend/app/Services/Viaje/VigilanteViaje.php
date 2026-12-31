<?php

namespace App\Services\Viaje;

use App\Models\Cosecha;
use App\Models\Exportacion;
use App\Models\PosicionEnvio;
use App\Services\Rutas\EstimadorLlegada;
use App\Services\Rutas\Geo;
use App\Services\Rutas\Lugares;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Mira el GPS de los camiones en viaje y avisa lo que llama la atencion: sin
 * señal, parado mucho rato, fuera de la ruta calculada o ya en el puerto (o
 * en el destino). Se calcula al abrir la campana, con lo que ya esta
 * guardado: aqui nunca se llama a un servicio de internet.
 */
class VigilanteViaje
{
    public const SIN_SENAL_H = 2;

    public const PARADO_H = 3;

    public const FUERA_KM = 15;

    /** Dentro de este circulo el camion "no se movio". */
    private const PARADO_KM = 1;

    public function __construct(private EstimadorLlegada $estimador)
    {
    }

    /**
     * @param  int|null  $compradorId  solo los viajes de ese comprador
     * @return Collection<int, array{clave: string, cosecha_id: int, lote: string, desde: Carbon, horas?: int, km?: int, lugar: ?string}>
     */
    public function avisos(?int $compradorId = null): Collection
    {
        return Exportacion::whereNotNull('token_chofer')
            ->when($compradorId, fn ($q) => $q->where('comprador_id', $compradorId))
            ->whereDoesntHave('cosecha.envios', fn ($q) => $q->where('estado', 'entregado'))
            ->whereHas('cosecha.posiciones')
            ->with(['cosecha.envios', 'cosecha.parcela'])
            ->get()
            ->flatMap(fn (Exportacion $x) => $this->delViaje($x))
            ->values();
    }

    private function delViaje(Exportacion $x): array
    {
        $cosecha = $x->cosecha->setRelation('exportacion', $x);
        // La cooperativa ya cargo que esta en el puerto: el viaje del camion termino
        if ($this->estimador->camionTermino($cosecha)) {
            return [];
        }

        $ultimo = $cosecha->posiciones()->orderByDesc('registrado_en')->orderByDesc('id')->first();
        $ciudad = Lugares::cerca($ultimo->lat, $ultimo->lng);
        $aviso = fn (string $clave, Carbon $desde, array $mas = []) => [
            'clave' => $clave, 'cosecha_id' => $cosecha->id, 'lote' => $cosecha->codigo_trazabilidad,
            'desde' => $desde->copy(), 'lugar' => $ciudad['nombre'] ?? null, 'cerca' => ($ciudad['km'] ?? 0) > 10,
        ] + $mas;

        // Ya llego a donde lleva la carga: lo demas (parado, sin señal) es normal
        $meta = $this->estimador->metaDelCamion($cosecha);
        if ($meta && $llego = $this->primeroCerca($cosecha, $meta, PasosViaje::KM_LLEGO)) {
            $enPuerto = $x->medio_transporte === 'barco';

            return $llego->registrado_en->lt(now()->subDays(7)) ? [] : [[
                'lugar' => $enPuerto ? preg_replace('/,.*$/', '', $x->puerto_embarque ?: 'Puerto de Arica') : $x->ciudad_destino,
            ] + $aviso($enPuerto ? 'llego_puerto' : 'llego_destino', $llego->registrado_en)];
        }

        $avisos = [];
        $quieto = (int) floor($ultimo->registrado_en->diffInHours(now(), false));
        if ($quieto >= self::SIN_SENAL_H) {
            $avisos[] = $aviso('sin_senal', $ultimo->registrado_en, ['horas' => $quieto]);
        } elseif ($desde = $this->paradoDesde($cosecha, $ultimo)) {
            $avisos[] = $aviso('parado', $desde, ['horas' => (int) floor($desde->diffInHours(now(), false))]);
        }

        $km = $this->kmFueraDeRuta($x, $ultimo);
        if ($km !== null && $km > self::FUERA_KM) {
            $avisos[] = $aviso('fuera_de_ruta', $ultimo->registrado_en, ['km' => (int) round($km)]);
        }

        return $avisos;
    }

    /** Desde cuando no se mueve (3 horas o mas), o null si se movio hace poco. */
    private function paradoDesde(Cosecha $cosecha, PosicionEnvio $ultimo): ?Carbon
    {
        $limite = now()->subHours(self::PARADO_H);
        $puntos = $cosecha->posiciones()->where('registrado_en', '>=', now()->subDays(3))
            ->orderByDesc('registrado_en')->orderByDesc('id')->get(['lat', 'lng', 'registrado_en']);
        $desde = null;
        foreach ($puntos as $p) {
            if (Geo::km($p->lat, $p->lng, $ultimo->lat, $ultimo->lng) > self::PARADO_KM) {
                break;
            }
            $desde = $p->registrado_en;
        }

        return $desde && $desde->lte($limite) ? $desde : null;
    }

    /** A cuantos km de la ruta calculada esta. null si no hay una ruta por carretera para comparar. */
    private function kmFueraDeRuta(Exportacion $x, PosicionEnvio $ultimo): ?float
    {
        $tramo = $x->plan['tramos'][0] ?? null;
        if (! $tramo || $tramo['medio'] !== 'camion' || $tramo['fuente'] === 'aproximada') {
            return null;
        }

        return Geo::cercaDeLinea([$ultimo->lat, $ultimo->lng], $tramo['geometria'])[0];
    }

    private function primeroCerca(Cosecha $cosecha, array $punto, float $km): ?PosicionEnvio
    {
        // Un cuadrado chico en la base y despues la distancia de verdad
        $margen = $km / 100;

        return $cosecha->posiciones()
            ->whereBetween('lat', [$punto[0] - $margen, $punto[0] + $margen])
            ->whereBetween('lng', [$punto[1] - $margen, $punto[1] + $margen])
            ->orderBy('registrado_en')->orderBy('id')->get()
            ->first(fn ($p) => Geo::km($p->lat, $p->lng, $punto[0], $punto[1]) <= $km);
    }

    /** ¿El camion ya habia llegado a donde lleva la carga? */
    public function yaLlego(Cosecha $cosecha): bool
    {
        $meta = $this->estimador->metaDelCamion($cosecha);

        return $meta && $this->primeroCerca($cosecha, $meta, PasosViaje::KM_LLEGO) !== null;
    }

    // ---------- El GPS no se guarda para siempre ----------

    /** Dias que se guardan los puntos del chofer despues de entregar. */
    public const DIAS_GPS = 30;

    /**
     * Borra los puntos GPS de los viajes entregados hace mas de 30 dias (y de
     * los abandonados hace mas de 90). El camino recorrido y las fechas de cada
     * paso quedan guardados. Como mucho una vez por dia.
     */
    public static function borrarGpsViejo(PasosViaje $pasos, bool $yaMismo = false): int
    {
        if (! $yaMismo && ! Cache::add('gps:limpieza', 1, now()->addDay())) {
            return 0;
        }
        $lotes = Cosecha::whereHas('posiciones')
            ->where(fn ($q) => $q
                ->whereHas('envios', fn ($e) => $e->where('estado', 'entregado')->where('created_at', '<', now()->subDays(self::DIAS_GPS)))
                ->orWhereDoesntHave('posiciones', fn ($p) => $p->where('registrado_en', '>=', now()->subDays(90))))
            ->with(['exportacion', 'envios', 'parcela'])
            ->get();

        $borrados = 0;
        foreach ($lotes as $lote) {
            $pasos->congelar($lote);
            $borrados += $lote->posiciones()->delete();
        }

        return $borrados;
    }
}
