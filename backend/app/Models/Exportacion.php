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
        'puerto_embarque',
        'lat_puerto',
        'lng_puerto',
        'token_chofer',
        'precio_productor_bs',
        'mostrar_precio',
    ];

    // El codigo del chofer es secreto: solo lo ve el Administrador
    protected $hidden = ['token_chofer'];

    protected $appends = ['enlace_chofer_activo'];

    protected $casts = [
        'lat_destino' => 'float',
        'lng_destino' => 'float',
        'lat_puerto' => 'float',
        'lng_puerto' => 'float',
        'precio_productor_bs' => 'float',
        'mostrar_precio' => 'boolean',
    ];

    public function getEnlaceChoferActivoAttribute(): bool
    {
        return ! empty($this->attributes['token_chofer']);
    }

    public function cosecha(): BelongsTo
    {
        return $this->belongsTo(Cosecha::class, 'cosecha_id');
    }
}
