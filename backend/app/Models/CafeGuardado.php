<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un cafe que el comprador marco con el corazon ("Guardados") */
class CafeGuardado extends Model
{
    protected $table = 'cafe_guardado';

    public const MAXIMO_POR_COMPRADOR = 60;

    protected $fillable = ['comprador_id', 'cosecha_id'];

    public function comprador(): BelongsTo
    {
        return $this->belongsTo(Comprador::class, 'comprador_id');
    }

    public function cosecha(): BelongsTo
    {
        return $this->belongsTo(Cosecha::class, 'cosecha_id');
    }
}
