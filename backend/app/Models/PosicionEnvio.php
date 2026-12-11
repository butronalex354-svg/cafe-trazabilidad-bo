<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un punto GPS que mando el celular del chofer durante el viaje.
 */
class PosicionEnvio extends Model
{
    protected $table = 'posicion_envio';

    public $timestamps = false;

    protected $fillable = [
        'cosecha_id',
        'lat',
        'lng',
        'precision_m',
        'velocidad_kmh',
        'registrado_en',
        'created_at',
    ];

    protected $casts = [
        'lat' => 'float',
        'lng' => 'float',
        'precision_m' => 'integer',
        'velocidad_kmh' => 'float',
        'registrado_en' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function cosecha(): BelongsTo
    {
        return $this->belongsTo(Cosecha::class, 'cosecha_id');
    }
}
