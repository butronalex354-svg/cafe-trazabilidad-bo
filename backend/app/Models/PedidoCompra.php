<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lo que el comprador pide desde el catalogo:
 *  - compra ("Me interesa"): el Administrador le contesta o le manda una
 *    oferta con precio; el comprador la acepta y se le vende el lote.
 *  - muestra: un poco del cafe para probarlo antes de comprar; la
 *    cooperativa la envia y el comprador anota su propio puntaje.
 */
class PedidoCompra extends Model
{
    protected $table = 'pedido_compra';

    public const ESTADOS = [
        'pendiente' => 'Esperando respuesta',
        'respondido' => 'Respondido',
        'ofertado' => 'Con oferta',
        'aceptado' => 'Oferta aceptada',
        'vendido' => 'Vendido',
        'enviada' => 'Muestra enviada',
        'recibida' => 'Muestra recibida',
        'cerrado' => 'Cerrado',
        'cancelado' => 'Cancelado',
    ];

    /** Compras todavia en curso (no se puede pedir el mismo lote dos veces) */
    public const ABIERTOS = ['pendiente', 'respondido', 'ofertado', 'aceptado'];

    /** Muestras en curso */
    public const MUESTRA_ABIERTOS = ['pendiente', 'enviada'];

    /** Donde se entrega el cafe (Incoterms) */
    public const ENTREGAS = [
        'EXW' => 'En la cooperativa',
        'FCA' => 'Entregado al transportista',
        'FOB' => 'Puesto en el barco (FOB)',
        'CIF' => 'En el puerto de destino (CIF)',
        'DAP' => 'En la puerta del comprador (DAP)',
    ];

    public const MONEDAS = ['USD', 'BOB', 'EUR'];

    protected $fillable = [
        'comprador_id',
        'cosecha_id',
        'tipo',
        'cantidad_qq',
        'mensaje',
        'estado',
        'respuesta',
        'respondido_por',
        'respondido_el',
        'precio',
        'moneda',
        'unidad_precio',
        'entrega',
        'lugar_entrega',
        'cantidad_oferta_qq',
        'fecha_embarque',
        'oferta_valida_hasta',
        'aceptado_el',
        'motivo_comprador',
        'direccion_envio',
        'enviada_el',
        'recibida_el',
        'puntaje_comprador',
        'notas_comprador',
    ];

    protected $casts = [
        'cantidad_qq' => 'float',
        'respondido_el' => 'datetime',
        'precio' => 'float',
        'cantidad_oferta_qq' => 'float',
        'fecha_embarque' => 'date:Y-m-d',
        'oferta_valida_hasta' => 'date:Y-m-d',
        'aceptado_el' => 'datetime',
        'enviada_el' => 'datetime',
        'recibida_el' => 'datetime',
        'puntaje_comprador' => 'float',
    ];

    public function comprador(): BelongsTo
    {
        return $this->belongsTo(Comprador::class, 'comprador_id');
    }

    public function cosecha(): BelongsTo
    {
        return $this->belongsTo(Cosecha::class, 'cosecha_id');
    }

    public function esMuestra(): bool
    {
        return $this->tipo === 'muestra';
    }

    /** Sigue en curso (segun sea compra o muestra) */
    public function estaAbierto(): bool
    {
        return in_array($this->estado, $this->esMuestra() ? self::MUESTRA_ABIERTOS : self::ABIERTOS, true);
    }

    /** La oferta ya paso su fecha limite */
    public function ofertaVencida(): bool
    {
        if ($this->oferta_valida_hasta === null) {
            return false;
        }

        // El dia completo, en hora de Bolivia
        return \Illuminate\Support\Carbon::parse($this->oferta_valida_hasta->toDateString(), config('app.zona_local', 'America/La_Paz'))
            ->endOfDay()->isPast();
    }

    /** Los pedidos (compras y muestras) que todavia estan en curso */
    public function scopeAbiertos($query)
    {
        return $query->where(fn ($q) => $q
            ->where(fn ($c) => $c->where('tipo', 'compra')->whereIn('estado', self::ABIERTOS))
            ->orWhere(fn ($m) => $m->where('tipo', 'muestra')->whereIn('estado', self::MUESTRA_ABIERTOS)));
    }

    /** Solo las compras (no las muestras) */
    public function scopeCompras($query)
    {
        return $query->where('tipo', 'compra');
    }
}
