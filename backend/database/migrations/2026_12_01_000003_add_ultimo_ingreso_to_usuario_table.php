<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ultima vez que la persona entro al sistema (con contraseña o con Google).
 * El Administrador lo ve en la lista de usuarios para saber si una cuenta
 * de verdad se esta usando.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuario', function (Blueprint $table) {
            $table->dateTime('ultimo_ingreso')->nullable()->after('debe_cambiar_password');
        });
    }

    public function down(): void
    {
        Schema::table('usuario', function (Blueprint $table) {
            $table->dropColumn('ultimo_ingreso');
        });
    }
};
