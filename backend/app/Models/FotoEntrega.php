<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Foto de los sacos en la entrega, con la hora en que la recibio el servidor.
 * La sube el comprador al recibir, la cooperativa o el chofer con su enlace.
 * La ruta del archivo no se muestra nunca: se ve por el controlador.
 */
class FotoEntrega extends Model
{
    protected $table = 'foto_entrega';

    public $timestamps = false;

    /** Cuantas puede subir cada uno por lote */
    public const MAXIMO = 4;

    protected $fillable = ['cosecha_id', 'subida_por', 'archivo', 'created_at'];

    protected $hidden = ['archivo'];

    protected $casts = ['created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::deleted(fn (FotoEntrega $foto) => Storage::disk('public')->delete($foto->archivo));
    }

    public function cosecha(): BelongsTo
    {
        return $this->belongsTo(Cosecha::class, 'cosecha_id');
    }

    /** Al borrar lotes la base quita las filas sola, pero no los archivos. */
    public static function borrarArchivosDe(iterable $cosechaIds): void
    {
        Storage::disk('public')->delete(static::whereIn('cosecha_id', $cosechaIds)->pluck('archivo')->all());
    }
}
