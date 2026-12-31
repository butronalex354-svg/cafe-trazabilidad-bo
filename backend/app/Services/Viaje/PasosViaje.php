<?php

namespace App\Services\Viaje;

use App\Models\Cosecha;
use App\Models\Envio;
use App\Services\Rutas\EstimadorLlegada;
use App\Services\Rutas\Geo;
use App\Services\Rutas\Lugares;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Como va el viaje, separando lo comprobado de lo calculado:
 * - los pasos (parcela, frontera, puerto, barco, destino, entregado), cada uno
 *   con su fecha calculada, su fecha real y quien lo comprobo: el GPS del
 *   chofer, la cooperativa, el comprador o una foto;
 * - donde esta ahora y desde cuando no hay noticias;
 * - cuantos dias va atrasado contra el plan.
 */
class PasosViaje
{
    /** El GPS tiene que estar asi de cerca para decir "ya llego". */
    public const KM_LLEGO = 5;

    /** La cooperativa marca la ciudad o el puerto, no el muelle exacto. */
    private const KM_ETAPA = 30;

    /** Horas sin saber nada del lote que ya llaman la atencion, por tierra y por mar. */
    private const SIN_NOTICIAS_H = ['tierra' => 24, 'puerto' => 120, 'mar' => 240];

    public function __construct(private EstimadorLlegada $estimador)
    {
    }

    /**
     * @param  Collection  $gps  puntos del chofer, del mas viejo al mas nuevo
     * @return array{salio: bool, entregado: bool, situacion: array, pasos: array, atraso_dias: int, sin_noticias: array|null, llegada_plan: string|null}|null
     */
    public function de(Cosecha $cosecha, ?array $plan, ?array $estimacion, Collection $gps): ?array
    {
        $x = $cosecha->exportacion;
        if (! $x || $x->medio_transporte === 'avion') {
            return null;
        }

        $pruebas = $this->pruebas($cosecha, $plan, $gps);
        $salio = $pruebas['parcela'] !== null || collect($pruebas)->filter()->isNotEmpty();
        $entregado = ($pruebas['entregado'] ?? null) !== null;
        $ancla = $this->ancla($pruebas, $plan);

        $pasos = $this->pasos($cosecha, $pruebas, $plan, $ancla);
        $porClave = array_column($pasos, null, 'clave');
        $llegadaPlan = $ancla && isset($plan['horas']) ? $ancla->copy()->addMinutes((int) round($plan['horas'] * 60)) : null;

        $atraso = 0;
        if ($salio && ! $entregado && $llegadaPlan && ! empty($estimacion['llegada_estimada'])) {
            // Si ya tendria que haber llegado, el atraso crece cada dia hasta que alguien confirme
            $llegada = Carbon::parse($estimacion['llegada_estimada'])->max(now());
            // Desde un dia entero, y contado en dias de calendario: es la resta
            // de las dos fechas que se muestran
            if ($llegadaPlan->diffInHours($llegada, false) >= 24) {
                $dia = fn (Carbon $f) => $f->copy()->setTimezone(config('app.zona_local'))->startOfDay();
                $atraso = (int) round($dia($llegadaPlan)->diffInDays($dia($llegada)));
            }
        }

        $situacion = $this->situacion($cosecha, $porClave, $salio, $entregado, $gps);

        return [
            'salio' => $salio,
            'entregado' => $entregado,
            'situacion' => $situacion,
            'pasos' => $pasos,
            'atraso_dias' => $atraso,
            'sin_noticias' => $salio && ! $entregado ? $this->sinNoticias($cosecha, $situacion['clave'], $gps) : null,
            'llegada_plan' => $salio ? $this->iso($llegadaPlan) : null,
        ];
    }

    /**
     * Antes de borrar el GPS viejo de un viaje terminado: se guardan las fechas
     * que salieron de esos puntos, para que los pasos no las pierdan.
     */
    public function congelar(Cosecha $cosecha): void
    {
        $x = $cosecha->exportacion;
        if (! $x) {
            return;
        }
        $plan = $x->plan ?? [];
        $gps = $cosecha->posiciones()->orderBy('registrado_en')->orderBy('id')->get();
        $finales = $plan['finales'] ?? [];
        foreach ($this->pruebas($cosecha, isset($plan['pasos']) ? $plan : null, $gps) as $clave => $p) {
            if ($p && in_array('gps', $p['pruebas'], true)) {
                $finales[$clave] = ['fecha' => $p['fecha']->toIso8601String(), 'exacta' => $p['exacta'], 'con_hora' => $p['con_hora'], 'pruebas' => $p['pruebas']];
            }
        }
        if ($finales) {
            PlanViaje::guardar($x, ['finales' => $finales] + $plan);
        }
    }

    // ---------- Que se sabe de cada paso ----------

    /**
     * Por cada paso: cuando paso y como se sabe. null si no hay ninguna prueba.
     *
     * @return array<string, array{fecha: Carbon, exacta: bool, con_hora: bool, pruebas: string[]}|null>
     */
    private function pruebas(Cosecha $cosecha, ?array $plan, Collection $gps): array
    {
        $x = $cosecha->exportacion;
        $porBarco = $x->medio_transporte === 'barco';
        $etapas = $cosecha->envios->sortBy([['fecha', 'asc'], ['id', 'asc']])->values();
        $origen = EstimadorLlegada::puntoParcela($cosecha->parcela);
        $puerto = $porBarco ? EstimadorLlegada::puerto($x) : null;
        $pasoPlan = array_column($plan['pasos'] ?? [], null, 'clave');

        $cerca = fn ($e, ?array $punto, float $km) => $punto && $e->lat !== null && Geo::km((float) $e->lat, (float) $e->lng, $punto[0], $punto[1]) <= $km;
        $delGps = fn ($p) => $p ? ['fecha' => $p->registrado_en->copy(), 'exacta' => true, 'con_hora' => true, 'pruebas' => ['gps']] : null;
        $deEtapa = fn (?Envio $e, bool $exacta = true) => $e ? ['fecha' => $this->estimador->horaEtapa($e), 'exacta' => $exacta, 'con_hora' => false, 'pruebas' => ['cooperativa']] : null;

        // La entrega no prueba los pasos de antes: esos quedan como "se sabe
        // porque ya se vio mas adelante"
        $enViaje = $etapas->where('estado', '!=', 'entregado')->values();
        $s = [];

        // Salio de la parcela
        $s['parcela'] = $this->juntar(
            $delGps($origen ? $gps->first(fn ($p) => Geo::km($p->lat, $p->lng, $origen[0], $origen[1]) > 3) : $gps->first()),
            $deEtapa($etapas->first(fn ($e) => $e->estado === 'en_transito')),
        ) ?? $deEtapa($enViaje->first(fn ($e) => $e->estado !== 'listo_transporte' || ($origen && $e->lat !== null && ! $cerca($e, $origen, self::KM_LLEGO))), false);

        if (PlanViaje::cruzaFrontera($x)) {
            $paso = $pasoPlan['frontera'] ?? null;
            $punto = isset($paso['lat']) ? [$paso['lat'], $paso['lng']] : null;
            // en_aduana en un viaje solo en camion es la aduana de la frontera
            $s['frontera'] = $this->juntar(
                $delGps($this->cruceEnGps($gps, $punto)),
                $deEtapa($etapas->first(fn ($e) => $e->estado === 'en_aduana' && ($porBarco ? $cerca($e, $punto, 40) : ! $cerca($e, [(float) $x->lat_destino, (float) $x->lng_destino], self::KM_ETAPA)))),
            ) ?? $deEtapa($enViaje->first(fn ($e) => $e->lat !== null && ! $e->navego() && Lugares::fueraDeBolivia((float) $e->lat, (float) $e->lng)), false);
        }

        if ($porBarco) {
            $enPuerto = $enViaje->first(fn ($e) => $cerca($e, $puerto, self::KM_ETAPA));
            $s['puerto'] = $this->juntar(
                $delGps($gps->first(fn ($p) => Geo::km($p->lat, $p->lng, $puerto[0], $puerto[1]) <= self::KM_LLEGO)),
                $deEtapa($enPuerto),
            );
            // "En transito" cargado en el mismo puerto despues de llegar: ahi zarpo
            $zarpo = $enPuerto ? $etapas->first(fn ($e) => $e->id !== $enPuerto->id && $e->estado === 'en_transito' && $cerca($e, $puerto, self::KM_ETAPA)
                && [$e->fecha, $e->id] > [$enPuerto->fecha, $enPuerto->id]) : null;
            $s['barco'] = $deEtapa($zarpo) ?? $deEtapa($etapas->first(fn ($e) => $e->navego() && $e->estado !== 'entregado'), false);
            $costa = isset($pasoPlan['destino']['lat']) ? [$pasoPlan['destino']['lat'], $pasoPlan['destino']['lng']]
                : ($x->lat_destino !== null ? [(float) $x->lat_destino, (float) $x->lng_destino] : null);
            $s['destino'] = $deEtapa($etapas->first(fn ($e) => $e->estado !== 'entregado' && $e->navego() && $cerca($e, $costa, 50)));
        }

        $entrega = $etapas->firstWhere('estado', 'entregado');
        $s['entregado'] = $deEtapa($entrega);
        if ($entrega) {
            $s['entregado']['pruebas'] = array_values(array_filter([
                $entrega->origen === 'comprador' ? null : 'cooperativa',
                $entrega->confirmado ? 'comprador' : null,
            ]));
        }

        // Lo que habia dicho el GPS antes de borrarse por antiguo
        foreach ($plan['finales'] ?? [] as $clave => $f) {
            if (array_key_exists($clave, $s)) {
                $s[$clave] = $this->juntar(['fecha' => Carbon::parse($f['fecha'])] + $f, $s[$clave]);
            }
        }

        return $s;
    }

    /** Dos pruebas del mismo paso: vale la fecha del GPS, que es exacta, y se nombran las dos. */
    private function juntar(?array $gps, ?array $etapa): ?array
    {
        if (! $gps || ! $etapa) {
            return $gps ?? $etapa;
        }

        return ['pruebas' => array_values(array_unique([...$gps['pruebas'], ...$etapa['pruebas']]))] + $gps;
    }

    /** El primer punto del GPS en el paso de frontera o ya del otro lado. */
    private function cruceEnGps(Collection $gps, ?array $paso)
    {
        if ($paso && $en = $gps->first(fn ($p) => Geo::km($p->lat, $p->lng, $paso[0], $paso[1]) <= self::KM_LLEGO)) {
            return $en;
        }
        $ultimo = $gps->last();
        if (! $ultimo || ! Lugares::fueraDeBolivia($ultimo->lat, $ultimo->lng)) {
            return null;
        }
        // Sin señal justo en la frontera: se busca el primero en el otro pais
        // partiendo a la mitad (son miles de puntos)
        [$dentro, $fuera] = [-1, $gps->count() - 1];
        while ($fuera - $dentro > 1) {
            $medio = intdiv($dentro + $fuera, 2);
            if (Lugares::fueraDeBolivia($gps[$medio]->lat, $gps[$medio]->lng)) {
                $fuera = $medio;
            } else {
                $dentro = $medio;
            }
        }

        return $gps[$fuera];
    }

    /**
     * Cuando empezo a correr el plan: el dia en que salio de la parcela o, si
     * solo se sabe de un paso posterior, contando para atras desde ese. Si
     * todavia no salio, ahora ("si saliera hoy").
     */
    private function ancla(array $pruebas, ?array $plan): ?Carbon
    {
        if (! $plan || ! isset($plan['pasos'])) {
            return null;
        }
        $horas = array_column($plan['pasos'], 'horas', 'clave');
        foreach ($pruebas as $clave => $p) {
            if ($p && $p['exacta'] && isset($horas[$clave])) {
                return $p['fecha']->copy()->subMinutes((int) round($horas[$clave] * 60));
            }
        }

        return collect($pruebas)->filter()->first()['fecha'] ?? now();
    }

    private function pasos(Cosecha $cosecha, array $pruebas, ?array $plan, ?Carbon $ancla): array
    {
        $x = $cosecha->exportacion;
        $delPlan = array_column($plan['pasos'] ?? [], null, 'clave');
        $porBarco = $x->medio_transporte === 'barco';
        $lugares = [
            'parcela' => $cosecha->parcela?->nombre_parcela,
            'puerto' => $x->puerto_embarque,
            'entregado' => $x->ciudad_destino,
        ];
        // Las fotos valen como prueba extra del paso donde se dejo la carga
        $fotos = $cosecha->relationLoaded('fotosEntrega') ? $cosecha->fotosEntrega : collect();
        $conFoto = [
            'puerto' => $porBarco && $fotos->contains('subida_por', 'chofer'),
            'entregado' => $fotos->contains(fn ($f) => ! $porBarco || $f->subida_por !== 'chofer'),
        ];

        $pasos = [];
        $despues = null; // la prueba mas temprana de un paso posterior
        foreach (array_reverse(array_keys($pruebas)) as $clave) {
            $p = $pruebas[$clave];
            $horas = $delPlan[$clave]['horas'] ?? null;
            // Sin prueba propia, pero ya se lo vio mas adelante: tuvo que pasar por aqui
            $deducido = ! $p && $despues;
            $fecha = $p['fecha'] ?? $despues;
            $pasos[] = [
                'clave' => $clave,
                'lugar' => $delPlan[$clave]['lugar'] ?? $lugares[$clave] ?? null,
                'lat' => $delPlan[$clave]['lat'] ?? null,
                'lng' => $delPlan[$clave]['lng'] ?? null,
                'hecho' => $p !== null || $deducido,
                'fecha_calculada' => $ancla && $horas !== null ? $this->iso($ancla->copy()->addMinutes((int) round($horas * 60))) : null,
                'fecha_real' => $this->iso($fecha),
                // false: "a mas tardar" ese dia
                'exacta' => $p['exacta'] ?? false,
                'con_hora' => $p['con_hora'] ?? false,
                'pruebas' => array_merge($p['pruebas'] ?? [], $p && ($conFoto[$clave] ?? false) ? ['foto'] : []),
            ];
            if ($p && (! $despues || $p['fecha']->lt($despues))) {
                $despues = $p['fecha'];
            }
        }

        return array_reverse($pasos);
    }

    // ---------- Donde esta y desde cuando no se sabe ----------

    private function situacion(Cosecha $cosecha, array $pasos, bool $salio, bool $entregado, Collection $gps): array
    {
        if ($entregado) {
            return ['clave' => 'entregado', 'hora' => $pasos['entregado']['fecha_real'], 'pruebas' => $pasos['entregado']['pruebas']];
        }
        if (! $salio) {
            return ['clave' => 'sin_salir', 'lugar' => $cosecha->parcela?->nombre_parcela];
        }

        $posicion = $this->estimador->posicionActual($cosecha);
        $base = [
            'hora' => $this->iso($posicion['hora'] ?? null),
            'con_hora' => $posicion['tipo'] === 'gps',
            'pruebas' => $posicion['tipo'] === 'gps' ? ['gps'] : ['cooperativa'],
        ];
        if (! empty($pasos['destino']['hecho'])) {
            return ['clave' => 'en_destino', 'lugar' => $pasos['destino']['lugar']] + $base;
        }
        if (! empty($pasos['barco']['hecho'])) {
            return ['clave' => 'en_mar', 'lugar' => $posicion['tipo'] === 'etapa' ? $posicion['lugar'] : null] + $base;
        }
        if (! empty($pasos['puerto']['hecho'])) {
            return ['clave' => 'en_puerto', 'lugar' => $pasos['puerto']['lugar']] + $base;
        }
        // Una etapa sin punto en el mapa: se sabe que salio, no por donde va
        if ($posicion['tipo'] === 'origen') {
            $etapa = $cosecha->envios->last();

            return ['clave' => 'en_camino', 'lugar' => $etapa?->lugar, 'cerca' => false, 'hora' => $etapa ? $this->iso($this->estimador->horaEtapa($etapa)) : null] + $base;
        }
        if ($posicion['tipo'] === 'etapa' && $posicion['lugar']) {
            return ['clave' => 'en_camino', 'lugar' => $posicion['lugar'], 'cerca' => false] + $base;
        }
        $ciudad = Lugares::cerca($posicion['lat'], $posicion['lng']);

        return ['clave' => 'en_camino', 'lugar' => $ciudad['nombre'] ?? null, 'cerca' => ($ciudad['km'] ?? 0) > 10] + $base;
    }

    private function sinNoticias(Cosecha $cosecha, string $situacion, Collection $gps): ?array
    {
        $etapa = $cosecha->envios->sortBy([['fecha', 'asc'], ['id', 'asc']])->last();
        $ultima = collect([$gps->last()?->registrado_en, $etapa ? $this->estimador->horaEtapa($etapa) : null])->filter()->max();
        $donde = ['en_mar' => 'mar', 'en_puerto' => 'puerto', 'en_destino' => 'puerto'][$situacion] ?? 'tierra';
        if (! $ultima || $ultima->diffInHours(now(), false) < self::SIN_NOTICIAS_H[$donde]) {
            return null;
        }

        return ['desde' => $this->iso($ultima), 'en_mar' => $donde === 'mar'];
    }

    private function iso(?Carbon $fecha): ?string
    {
        return $fecha?->copy()->setTimezone(config('app.zona_local'))->toIso8601String();
    }
}
