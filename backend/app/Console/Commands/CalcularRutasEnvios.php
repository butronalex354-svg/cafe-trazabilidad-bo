<?php

namespace App\Console\Commands;

use App\Models\Cosecha;
use App\Models\Envio;
use App\Services\Rutas\CalculadorRutas;
use App\Services\Rutas\EstimadorLlegada;
use App\Services\Rutas\Geo;
use App\Services\Rutas\RedMaritima;
use Illuminate\Console\Command;

/**
 * Calcula el camino real (carretera o mar) de las etapas de envio que se
 * cargaron antes, cuando el mapa solo unia los puntos con lineas rectas.
 * En un envio por barco, desde la etapa que esta en el puerto de embarque
 * en adelante se viaja por mar.
 */
class CalcularRutasEnvios extends Command
{
    protected $signature = 'envios:calcular-rutas {--todas : Vuelve a calcular tambien las etapas que ya tienen camino}';

    protected $description = 'Calcula por dónde viajó cada lote entre una etapa del envío y la siguiente';

    public function handle(CalculadorRutas $rutas): int
    {
        $lotes = Cosecha::whereHas('envios', fn ($q) => $q->whereNotNull('lat'))
            ->with(['exportacion', 'parcela', 'envios' => fn ($q) => $q->orderBy('fecha')->orderBy('id')])
            ->get();

        $calculadas = 0;
        foreach ($lotes as $lote) {
            $x = $lote->exportacion;
            $porBarco = $x?->medio_transporte === 'barco';
            $puerto = $x && $porBarco ? EstimadorLlegada::puerto($x) : null;
            $anterior = EstimadorLlegada::puntoParcela($lote->parcela);
            $enMar = false;
            $desembarco = false;
            // Destino tierra adentro: el barco llega a la costa y sigue en camion
            $llegada = ($porBarco && $x->lat_destino !== null) ? RedMaritima::puntoEnMar((float) $x->lat_destino, (float) $x->lng_destino) : null;
            $tierraAdentro = $llegada && Geo::km($llegada[0], $llegada[1], (float) $x->lat_destino, (float) $x->lng_destino) > 50;

            foreach ($lote->envios->filter(fn (Envio $e) => $e->lat !== null) as $etapa) {
                $punto = [(float) $etapa->lat, (float) $etapa->lng];
                // Si ya tenia su camino calculado, el medio lo eligio el Administrador
                $medio = $etapa->ruta !== null && $etapa->medio
                    ? $etapa->medio
                    : (($enMar && ! $desembarco) ? 'barco' : 'camion');

                if ($anterior && ($this->option('todas') || $etapa->ruta === null)) {
                    $tramo = $rutas->tramo($medio, $anterior, $punto);
                    $etapa->update([
                        'medio' => $medio,
                        'ruta' => $tramo['geometria'],
                        'distancia_km' => $tramo['km'],
                        'duracion_h' => $tramo['horas'],
                        'ruta_fuente' => $tramo['fuente'],
                    ]);
                    $calculadas++;
                    $this->line("✓ {$lote->codigo_trazabilidad} → {$etapa->lugar}: " . ($medio === 'barco' ? 'mar' : 'carretera') . ", {$tramo['km']} km ({$tramo['fuente']})");
                }

                // Llego al puerto de embarque: lo que sigue es por mar
                if ($porBarco && ! $enMar && Geo::km($punto[0], $punto[1], $puerto[0], $puerto[1]) <= 30) {
                    $enMar = true;
                }
                // Desembarco en la costa del destino: lo que sigue es por tierra
                if ($medio === 'barco' && $tierraAdentro && Geo::km($punto[0], $punto[1], $llegada[0], $llegada[1]) <= 50) {
                    $desembarco = true;
                }
                $anterior = $punto;
            }
        }

        $this->info("Listo: {$calculadas} tramos calculados.");

        return self::SUCCESS;
    }
}
