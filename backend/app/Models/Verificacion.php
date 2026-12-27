<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Verificacion extends Model
{
    protected $table = 'verificacion';

    public $timestamps = false;

    protected $fillable = [
        'cosecha_id',
        'estado',
        'verificador_id',
        'observaciones',
        'fecha_solicitud',
        'fecha_resolucion',
    ];

    protected $casts = [
        'fecha_solicitud' => 'datetime',
        'fecha_resolucion' => 'datetime',
    ];

    public function cosecha(): BelongsTo
    {
        return $this->belongsTo(Cosecha::class, 'cosecha_id');
    }

    public function verificador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verificador_id');
    }

    protected static function booted(): void
    {
        // Lote recien aprobado: avisa a los compradores que buscaban un cafe asi
        static::saved(function (Verificacion $v) {
            if ($v->estado === 'verificado' && ($v->wasRecentlyCreated || $v->wasChanged('estado'))) {
                AvisoCafe::revisarLoteNuevo((int) $v->cosecha_id);
            }
        });
    }
}
