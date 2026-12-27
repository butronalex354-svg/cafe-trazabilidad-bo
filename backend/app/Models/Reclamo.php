<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reclamo extends Model
{
    protected $table = 'reclamo';

    public $timestamps = false;

    protected $fillable = [
        'cosecha_id',
        'comprador_id',
        'nombre_comprador',
        'contacto_comprador',
        'mensaje',
        'estado',
        'respuesta',
        'atendido_el',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'atendido_el' => 'datetime',
    ];

    public function cosecha(): BelongsTo
    {
        return $this->belongsTo(Cosecha::class, 'cosecha_id');
    }

    // Si lo hizo un comprador con cuenta (desde "Mis compras")
    public function comprador(): BelongsTo
    {
        return $this->belongsTo(Comprador::class, 'comprador_id');
    }
}
