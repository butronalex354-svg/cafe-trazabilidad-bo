<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "¿Olvidaste tu contraseña?": la persona deja su correo y el pedido le
 * llega al Administrador, que le pone una contraseña temporal (la persona
 * crea la suya al entrar). Asi no hace falta un servidor de correo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solicitud_password', function (Blueprint $table) {
            $table->id();
            $table->integer('usuario_id');
            $table->foreign('usuario_id')->references('id')->on('usuario')->cascadeOnDelete();
            $table->dateTime('atendida_el')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitud_password');
    }
};
