<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Destino de un lote exportado (pais, ciudad, comprador, transporte y
 * seguimiento). Uno por lote; se crea al autorizar la exportacion.
 */
class Exportacion extends Model
{
    protected $table = 'exportacion';

    protected $fillable = [
        'cosecha_id',
        'pais_destino',
        'ciudad_destino',
        'comprador',
        'medio_transporte',
        'numero_guia',
        'enlace_seguimiento',
        'lat_destino',
        'lng_destino',
    ];

    protected $casts = [
        'lat_destino' => 'float',
        'lng_destino' => 'float',
    ];

    public function cosecha(): BelongsTo
    {
        return $this->belongsTo(Cosecha::class, 'cosecha_id');
    }
}
