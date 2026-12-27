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
        'comprador_id',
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
        'recibido_el',
        'llegada',
        'puntaje_comprador',
        'comentario_comprador',
    ];

    /** Lo que solo ven el comprador y la cooperativa (no la pagina publica del QR) */
    public const PRIVADOS = ['comprador', 'comprador_id', 'comentario_comprador', 'llegada', 'recibido_el'];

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
        'recibido_el' => 'datetime',
        'puntaje_comprador' => 'float',
    ];

    public function getEnlaceChoferActivoAttribute(): bool
    {
        return ! empty($this->attributes['token_chofer']);
    }

    public function cosecha(): BelongsTo
    {
        return $this->belongsTo(Cosecha::class, 'cosecha_id');
    }

    // La cuenta del comprador al que se le vendio (si tiene cuenta en el
    // sistema). "comprador" (texto) es el nombre que se muestra.
    public function cuentaComprador(): BelongsTo
    {
        return $this->belongsTo(Comprador::class, 'comprador_id');
    }
}
