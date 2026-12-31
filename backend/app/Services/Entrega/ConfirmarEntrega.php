<?php

namespace App\Services\Entrega;

use App\Models\Cosecha;
use App\Models\Envio;
use App\Models\Exportacion;
use App\Services\Rutas\EstimadorLlegada;

/**
 * Cuando el comprador toca "Ya me llego", el envio pasa solo a "Entregado":
 * es la mejor prueba, porque lo dice quien recibio el cafe. Si la cooperativa
 * ya lo habia marcado, solo queda confirmado.
 */
class ConfirmarEntrega
{
    public function __construct(private EstimadorLlegada $estimador)
    {
    }

    /**
     * Por donde fue el ultimo pedazo del viaje. Puede consultar el servicio de
     * carreteras: se calcula antes de abrir la transaccion.
     */
    public function camino(Cosecha $cosecha): array
    {
        $x = $cosecha->exportacion;
        if ($x->lat_destino === null || $cosecha->envios()->where('estado', 'entregado')->exists()) {
            return [];
        }

        return $this->estimador->caminoHasta(
            $cosecha,
            $this->estimador->medioDeLaEntrega($cosecha),
            (float) $x->lat_destino,
            (float) $x->lng_destino
        );
    }

    /** Dentro de una transaccion: bloquea el envio para que un doble toque no lo entregue dos veces. */
    public function confirmar(Cosecha $cosecha, ?string $fecha, array $camino): Envio
    {
        $x = Exportacion::whereKey($cosecha->exportacion->id)->lockForUpdate()->first();
        $entrega = $cosecha->envios()->where('estado', 'entregado')->first();

        // El dia de la entrega no puede quedar antes de la ultima etapa del viaje
        $ultima = $cosecha->envios()->where('estado', '!=', 'entregado')->max('fecha');
        $dia = max($fecha ?: now(config('app.zona_local'))->toDateString(), $ultima ? substr((string) $ultima, 0, 10) : '');

        if ($entrega) {
            $entrega->update(['confirmado' => true] + ($entrega->origen === 'comprador' && $fecha ? ['fecha' => $dia] : []));

            return $entrega;
        }

        return Envio::create([
            'cosecha_id' => $cosecha->id,
            'estado' => 'entregado',
            'fecha' => $dia,
            'lugar' => mb_substr(implode(', ', array_filter([$x->ciudad_destino, $x->pais_destino])), 0, 150),
            'lat' => $x->lat_destino,
            'lng' => $x->lng_destino,
            'origen' => 'comprador',
            'confirmado' => true,
            'created_at' => now(),
        ] + Envio::delCamino($camino));
    }

    /** "Me equivoque": el envio vuelve a como estaba antes de la confirmacion. */
    public function deshacer(Cosecha $cosecha): void
    {
        $cosecha->envios()->where('estado', 'entregado')->where('origen', 'comprador')->delete();
        $cosecha->envios()->where('estado', 'entregado')->update(['confirmado' => false]);
    }
}
