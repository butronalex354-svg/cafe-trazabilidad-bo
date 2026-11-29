<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contraseña temporal: cuando el Administrador crea una cuenta o le pone una
 * contraseña nueva a alguien, esa contraseña sirve para entrar UNA vez; al
 * ingresar, el sistema obliga a la persona a crear la suya. Asi el
 * Administrador nunca conoce la contraseña definitiva de nadie.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuario', function (Blueprint $table) {
            $table->boolean('debe_cambiar_password')->default(false)->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('usuario', function (Blueprint $table) {
            $table->dropColumn('debe_cambiar_password');
        });
    }
};
