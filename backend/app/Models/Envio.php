<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
}
