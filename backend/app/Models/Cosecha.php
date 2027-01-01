<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Cosecha extends Model
{
    /**
     * La tabla real ya existente en la base de datos (creada fuera de Laravel).
     */
    protected $table = 'cosecha';

    /** El codigo de los lotes de ejemplo (App\Support\CafeDeEjemplo): la pantalla les pone la etiqueta "Ejemplo" */
    public const PREFIJO_EJEMPLO = 'EJEMPLO-';

    public $timestamps = false;

    protected $fillable = [
        'parcela_id',
        'fecha',
        'cantidad',
        'variedad_cafe',
        'codigo_trazabilidad',
        'rendimiento_kg_ha',
        'tipo_proceso',
        'kg_pergamino',
        'kg_oro',
    ];

    protected $casts = [
        'kg_pergamino' => 'float',
        'kg_oro' => 'float',
    ];

    protected static function booted(): void
    {
        // RF03: cada cosecha (lote) debe tener un codigo de trazabilidad unico,
        // generado automaticamente si no se envio uno desde el frontend.
        static::creating(function (Cosecha $cosecha) {
            if (empty($cosecha->codigo_trazabilidad)) {
                $cosecha->codigo_trazabilidad = static::generarCodigoUnico();
            }

            // Rendimiento = cantidad cosechada (kg) / superficie de la parcela (ha),
            // para evaluar la productividad del lote sin pedirselo al productor.
            $parcela = $cosecha->parcela ?? Parcela::find($cosecha->parcela_id);
            if ($parcela && $parcela->tamano_terreno > 0 && $cosecha->cantidad) {
                $cosecha->rendimiento_kg_ha = round($cosecha->cantidad / $parcela->tamano_terreno, 2);
            }
        });

        // RF13: cada lote nuevo entra automaticamente al inventario, con toda
        // su cantidad disponible y estado "en_proceso" (recien cosechado).
        // Si se corrigen los kilos, el rendimiento tambien
        static::updating(function (Cosecha $cosecha) {
            if ($cosecha->isDirty('cantidad') && $cosecha->parcela?->tamano_terreno > 0) {
                $cosecha->rendimiento_kg_ha = round($cosecha->cantidad / $cosecha->parcela->tamano_terreno, 2);
            }
        });

        static::deleting(fn (Cosecha $cosecha) => FotoEntrega::borrarArchivosDe([$cosecha->id]));

        static::created(function (Cosecha $cosecha) {
            $cosecha->inventario()->create([
                'cantidad_disponible' => $cosecha->cantidad,
                'estado' => 'en_proceso',
                'fecha_actualizacion' => now(config('app.zona_local'))->toDateString(),
            ]);
        });
    }

    public static function generarCodigoUnico(): string
    {
        do {
            $codigo = 'LOTE-' . now()->format('Ymd') . '-' . strtoupper(Str::random(4));
        } while (static::where('codigo_trazabilidad', $codigo)->exists());

        return $codigo;
    }

    public function parcela(): BelongsTo
    {
        return $this->belongsTo(Parcela::class, 'parcela_id');
    }

    public function controlesCalidad(): HasMany
    {
        return $this->hasMany(ControlCalidad::class, 'cosecha_id');
    }

    public function etapasProcesamiento(): HasMany
    {
        return $this->hasMany(EtapaProcesamiento::class, 'cosecha_id');
    }

    public function inventario(): HasOne
    {
        return $this->hasOne(Inventario::class, 'cosecha_id');
    }

    public function verificacion(): HasOne
    {
        return $this->hasOne(Verificacion::class, 'cosecha_id');
    }

    public function reclamos(): HasMany
    {
        return $this->hasMany(Reclamo::class, 'cosecha_id');
    }

    // Destino de la exportacion (pais, ciudad, comprador, transporte)
    public function exportacion(): HasOne
    {
        return $this->hasOne(Exportacion::class, 'cosecha_id');
    }

    public function envios(): HasMany
    {
        return $this->hasMany(Envio::class, 'cosecha_id');
    }

    // GPS que manda el celular del chofer durante el viaje
    public function posiciones(): HasMany
    {
        return $this->hasMany(PosicionEnvio::class, 'cosecha_id');
    }

    // Fitosanitario, certificado de origen, declaracion de aduana...
    public function documentos(): HasMany
    {
        return $this->hasMany(DocumentoExportacion::class, 'cosecha_id');
    }

    // Fotos de los sacos al entregar (nunca van en la pagina publica)
    public function fotosEntrega(): HasMany
    {
        return $this->hasMany(FotoEntrega::class, 'cosecha_id');
    }

    // "Me interesa este cafe" de los compradores
    public function pedidos(): HasMany
    {
        return $this->hasMany(PedidoCompra::class, 'cosecha_id');
    }
}
