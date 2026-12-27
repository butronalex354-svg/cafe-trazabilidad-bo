<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Datos del comprador (cliente): la empresa o cafeteria que compra el cafe,
 * de que pais y ciudad. La cuenta (nombre, correo, celular) esta en usuario.
 */
class Comprador extends Model
{
    protected $table = 'comprador';

    protected $fillable = [
        'usuario_id',
        'empresa',
        'pais',
        'ciudad',
        'idioma',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(PedidoCompra::class, 'comprador_id');
    }

    // "Avisame cuando haya cafe asi"
    public function avisos(): HasMany
    {
        return $this->hasMany(AvisoCafe::class, 'comprador_id');
    }

    /** es o en: el idioma de sus correos y de su campana */
    public function idiomaPreferido(): string
    {
        return $this->idioma === 'en' ? 'en' : 'es';
    }

    // Lotes que se le exportaron (los ve en "Mis compras")
    public function exportaciones(): HasMany
    {
        return $this->hasMany(Exportacion::class, 'comprador_id');
    }

    /** Como se le nombra en la exportacion: la empresa, o su nombre si no tiene */
    public function nombreParaMostrar(): string
    {
        return $this->empresa ?: ($this->usuario?->nombre ?? 'Comprador');
    }
}
