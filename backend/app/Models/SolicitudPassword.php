<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pedido de "¿Olvidaste tu contraseña?" que espera al Administrador.
 */
class SolicitudPassword extends Model
{
    protected $table = 'solicitud_password';

    public $timestamps = false;

    protected $fillable = ['usuario_id', 'atendida_el', 'created_at'];

    protected $casts = [
        'atendida_el' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
