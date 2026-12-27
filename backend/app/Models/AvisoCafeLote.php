<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un lote nuevo que coincidio con un aviso del comprador */
class AvisoCafeLote extends Model
{
    protected $table = 'aviso_cafe_lote';

    public $timestamps = false;

    protected $fillable = ['aviso_cafe_id', 'cosecha_id', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];

    public function aviso(): BelongsTo
    {
        return $this->belongsTo(AvisoCafe::class, 'aviso_cafe_id');
    }

    public function cosecha(): BelongsTo
    {
        return $this->belongsTo(Cosecha::class, 'cosecha_id');
    }
}
