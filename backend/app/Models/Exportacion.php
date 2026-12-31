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
        'kg',
        'sacos',
        'chofer_nombre',
        'placa',
        'transportista',
        'precinto',
        'enlace_seguimiento',
        'lat_destino',
        'lng_destino',
        'puerto_embarque',
        'lat_puerto',
        'lng_puerto',
        'token_chofer',
        'chofer_acepto_el',
        'precio_productor_bs',
        'mostrar_precio',
        'recibido_el',
        'llegada',
        'puntaje_comprador',
        'comentario_comprador',
        'sacos_recibidos',
        'precinto_llegada',
    ];

    /** Lo que solo ven el comprador y la cooperativa (no la pagina publica del QR) */
    public const PRIVADOS = [
        'comprador', 'comprador_id', 'comentario_comprador', 'llegada', 'recibido_el',
        // quien lleva la carga y como va cerrada: en la calle serviria para robarla
        'chofer_nombre', 'placa', 'transportista', 'precinto', 'chofer_acepto_el', 'sacos_recibidos', 'precinto_llegada',
    ];

    // El codigo del chofer es secreto: solo lo ve el Administrador. El plan
    // (el camino entero calculado) sale ya resumido en el seguimiento.
    protected $hidden = ['token_chofer', 'plan'];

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
        'kg' => 'float',
        'sacos' => 'integer',
        'sacos_recibidos' => 'integer',
        'chofer_acepto_el' => 'datetime',
        'plan' => 'array',
    ];

    /** Lo que no cuadra entre lo que se mando y lo que el comprador recibio (para la cooperativa). */
    public function noCoincide(): array
    {
        $x = $this;

        return array_values(array_filter([
            $x->sacos && $x->sacos_recibidos !== null && $x->sacos_recibidos !== $x->sacos
                ? "salieron {$x->sacos} sacos y le llegaron {$x->sacos_recibidos}" : null,
            $x->precinto_llegada === 'mal' ? 'el precinto llegó roto o con otro número' . ($x->precinto ? " (salió con el {$x->precinto})" : '') : null,
        ]));
    }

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
