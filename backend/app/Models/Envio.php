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
        'distancia_km',
        'duracion_h',
        'ruta_fuente',
        'created_at',
    ];

    protected $casts = [
        'fecha' => 'date',
        'lat' => 'float',
        'lng' => 'float',
        'ruta' => 'array',
        'distancia_km' => 'float',
        'duracion_h' => 'float',
        'created_at' => 'datetime',
    ];

    public function cosecha(): BelongsTo
    {
        return $this->belongsTo(Cosecha::class, 'cosecha_id');
    }

    protected static function booted(): void
    {
        // Cada paso del viaje le llega por correo al comprador con cuenta
        // (el "listo para viajar" no: sale junto con el aviso de la venta)
        static::created(function (Envio $envio) {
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
