<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Support\AvisosComprador;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Log;

class Envio extends Model
{
    protected $table = 'envio';

    public $timestamps = false;

    protected $fillable = [
        'cosecha_id',
        'estado',
        'fecha',
        'nota',
        'lugar',
        'lat',
        'lng',
        'medio',
        'ruta',
        'tramos',
        'distancia_km',
        'duracion_h',
        'ruta_fuente',
        'origen',
        'confirmado',
        'created_at',
    ];

    protected $casts = [
        'fecha' => 'date',
        'lat' => 'float',
        'lng' => 'float',
        'ruta' => 'array',
        'tramos' => 'array',
        'confirmado' => 'boolean',
        'distancia_km' => 'float',
        'duracion_h' => 'float',
        'created_at' => 'datetime',
    ];

    /**
     * Las columnas del camino de una etapa. Los pedazos seguidos por el mismo
     * medio son uno solo; si se llego por mas de uno (camion hasta el puerto y
     * barco), se guarda cada parte en "tramos" para dibujarla por separado.
     */
    public static function delCamino(array $tramos): array
    {
        $partes = [];
        foreach ($tramos as $t) {
            $i = array_key_last($partes);
            if ($i === null || $partes[$i]['medio'] !== $t['medio']) {
                $partes[] = $t;
                continue;
            }
            $fuentes = [$partes[$i]['fuente'], $t['fuente']];
            $partes[$i] = [
                'medio' => $t['medio'],
                'geometria' => array_merge($partes[$i]['geometria'], $t['geometria']),
                'km' => round($partes[$i]['km'] + $t['km'], 1),
                'horas' => round($partes[$i]['horas'] + $t['horas'], 1),
                'fuente' => in_array('gps', $fuentes, true) ? 'gps' : (in_array('aproximada', $fuentes, true) ? 'aproximada' : $t['fuente']),
            ];
        }
        if (! $partes) {
            return [];
        }
        $variosMedios = count($partes) > 1;

        return [
            'medio' => end($partes)['medio'],
            'ruta' => $variosMedios ? null : $partes[0]['geometria'],
            'tramos' => $variosMedios ? $partes : null,
            'distancia_km' => round(array_sum(array_column($partes, 'km')), 1),
            'duracion_h' => round(array_sum(array_column($partes, 'horas')), 1),
            'ruta_fuente' => in_array('aproximada', array_column($partes, 'fuente'), true) ? 'aproximada' : end($partes)['fuente'],
        ];
    }

    /** ¿Para llegar a esta etapa se cruzo el mar? */
    public function navego(): bool
    {
        return $this->medio === 'barco' || in_array('barco', array_column($this->tramos ?? [], 'medio'), true);
    }

    public function cosecha(): BelongsTo
    {
        return $this->belongsTo(Cosecha::class, 'cosecha_id');
    }

    protected static function booted(): void
    {
        // Cada paso del viaje le llega por correo al comprador con cuenta
        // (el "listo para viajar" no: sale junto con el aviso de la venta)
        static::created(function (Envio $envio) {
            // Si lo confirmo el comprador, no hace falta avisarle que le llego
            if ($envio->origen === 'comprador') {
                return;
            }
            if (! in_array($envio->estado, ['en_transito', 'en_aduana', 'entregado'], true)) {
                return;
            }
            try {
                $cosecha = Cosecha::with('exportacion.cuentaComprador.usuario')->find($envio->cosecha_id);
                $comprador = $cosecha?->exportacion?->cuentaComprador;
                if ($comprador) {
                    AvisosComprador::enviar($comprador, 'envio_' . $envio->estado, [
                        'lote' => $cosecha->codigo_trazabilidad,
                        'lugar' => $envio->lugar ? ' · ' . $envio->lugar : '',
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning("No se pudo avisar al comprador del envio #{$envio->id}: " . $e->getMessage());
            }
        });
    }
}
