<?php

use App\Models\Auditoria;
use App\Services\Rutas\PorTierra;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Hasta el 30/12 se podia autorizar un lote "en camion" a un pais del otro
 * lado del mar (por ejemplo Alemania) y el mapa dibujaba una linea recta
 * sobre el oceano. Esos envios pasan a "camion y barco" por Arica, el puerto
 * mas usado. Solo los que tienen el destino marcado fuera de Sudamerica: si
 * el pais solo esta mal escrito, no se toca. Queda anotado en la auditoria.
 */
return new class extends Migration
{
    public function up(): void
    {
        $arica = config('rutas.puertos.arica');
        $envios = DB::table('exportacion')
            ->join('cosecha', 'cosecha.id', '=', 'exportacion.cosecha_id')
            ->where('exportacion.medio_transporte', 'camion')
            ->whereNotNull('exportacion.lat_destino')
            ->where(fn ($q) => $q
                ->whereNotBetween('exportacion.lat_destino', [-56, 13])
                ->orWhereNotBetween('exportacion.lng_destino', [-82, -34]))
            ->select('exportacion.id', 'exportacion.cosecha_id', 'exportacion.pais_destino', 'cosecha.codigo_trazabilidad as lote')
            ->get()
            ->reject(fn ($x) => PorTierra::llega($x->pais_destino));

        foreach ($envios as $x) {
            DB::transaction(function () use ($x, $arica) {
                DB::table('exportacion')->where('id', $x->id)->update([
                    'medio_transporte' => 'barco',
                    'puerto_embarque' => $arica['nombre'],
                    'lat_puerto' => $arica['lat'],
                    'lng_puerto' => $arica['lng'],
                ]);
                // El camino de sus etapas se vuelve a calcular al arrancar
                // (envios:calcular-rutas); el que grabo el GPS del chofer se queda.
                DB::table('envio')->where('cosecha_id', $x->cosecha_id)
                    ->where(fn ($q) => $q->whereNull('ruta_fuente')->orWhere('ruta_fuente', '!=', 'gps'))
                    ->update(['ruta' => null, 'distancia_km' => null, 'duracion_h' => null, 'ruta_fuente' => null]);

                Auditoria::registrar(null, null, 'corregir_transporte',
                    "El sistema corrigió el transporte del lote {$x->lote}: a {$x->pais_destino} no se llega solo en camión.",
                    ['lote' => $x->lote, 'cambios' => [
                        ['campo' => 'Transporte', 'antes' => 'Camión', 'despues' => 'Camión y barco'],
                        ['campo' => 'Puerto de embarque', 'antes' => null, 'despues' => $arica['nombre']],
                    ]]);
            });
        }
    }

    public function down(): void
    {
        // No se vuelve atras: un camion no puede cruzar el mar.
    }
};
