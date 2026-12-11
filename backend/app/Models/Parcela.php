<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Parcela extends Model
{
    /**
     * La tabla real ya existente en la base de datos (creada fuera de Laravel).
     */
    protected $table = 'parcela';

    public $timestamps = false;

    protected $fillable = [
        'productor_id',
        'nombre_parcela',
        'ubicacion',
        'poligono',
        'tipo_suelo',
        'tamano_terreno',
        'ph_suelo',
        'humedad_suelo',
        'fertilidad',
        'verificador_id',
        'altitud_msnm',
        'comunidad',
        'municipio',
        'provincia',
        'departamento',
        'deforestacion',
        'deforestacion_revisada_el',
        'deforestacion_revisada_por',
    ];

    protected $casts = [
        // Borde dibujado en el mapa: [[lat, lng], [lat, lng], ...]
        'poligono' => 'array',
        'altitud_msnm' => 'integer',
        'deforestacion_revisada_el' => 'date:Y-m-d',
    ];

    public function productor(): BelongsTo
    {
        return $this->belongsTo(Productor::class, 'productor_id');
    }

    public function verificador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verificador_id');
    }

    public function cosechas(): HasMany
    {
        return $this->hasMany(Cosecha::class, 'parcela_id');
    }

    public function condicionesClimaticas(): HasMany
    {
        return $this->hasMany(CondicionClimatica::class, 'parcela_id');
    }

    public function observaciones(): HasMany
    {
        return $this->hasMany(Observacion::class, 'parcela_id');
    }

    public function diagnosticos(): HasMany
    {
        return $this->hasMany(Diagnostico::class, 'parcela_id');
    }
}
