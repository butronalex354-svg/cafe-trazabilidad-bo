<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Certificacion del productor (organico, comercio justo, Rainforest u otra).
 */
class Certificacion extends Model
{
    protected $table = 'certificacion';

    public const TIPOS = [
        'organico' => 'Orgánico',
        'comercio_justo' => 'Comercio justo',
        'rainforest' => 'Rainforest Alliance',
        'otra' => 'Otra',
    ];

    protected $fillable = [
        'productor_id',
        'tipo',
        'nombre',
        'entidad',
        'codigo',
        'vence_el',
        'archivo',
        'nombre_archivo',
    ];

    protected $hidden = ['archivo'];

    protected $casts = [
        'vence_el' => 'date:Y-m-d',
    ];

    protected $appends = ['vigente', 'tiene_archivo'];

    public function getVigenteAttribute(): bool
    {
        return $this->vence_el === null || $this->vence_el->endOfDay()->isFuture();
    }

    public function getTieneArchivoAttribute(): bool
    {
        return ! empty($this->attributes['archivo']);
    }

    public function productor(): BelongsTo
    {
        return $this->belongsTo(Productor::class, 'productor_id');
    }
}
