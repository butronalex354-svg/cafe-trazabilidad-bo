<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;
    use HasFactory;

    /**
     * La tabla real ya existente en la base de datos (creada fuera de Laravel).
     */
    protected $table = 'usuario';

    public $timestamps = true;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'nombre',
        'email',
        'password',
        'debe_cambiar_password',
        'ultimo_ingreso',
        'google_id',
        'rol',
        'estado',
        'notificar_plagas',
        'notificar_stock',
        'telefono',
        'entidad_verificadora',
        'acreditacion',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'google_id',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'debe_cambiar_password' => 'boolean',
            'ultimo_ingreso' => 'datetime',
            'notificar_plagas' => 'boolean',
            'notificar_stock' => 'boolean',
        ];
    }

    public function productor(): HasOne
    {
        return $this->hasOne(Productor::class, 'usuario_id');
    }

    // Empresa, pais y ciudad del comprador (cliente)
    public function comprador(): HasOne
    {
        return $this->hasOne(Comprador::class, 'usuario_id');
    }
}
