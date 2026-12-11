<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ubicaciones GPS que manda el celular del chofer mientras viaja (como el
 * puntito de Google Maps). registrado_en es la hora en que el celular tomo
 * el punto: si no habia señal, llegan despues, pero con su hora real.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posicion_envio', function (Blueprint $table) {
            $table->id();
            $table->integer('cosecha_id');
            $table->foreign('cosecha_id')->references('id')->on('cosecha')->cascadeOnDelete();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->unsignedInteger('precision_m')->nullable();
            $table->decimal('velocidad_kmh', 6, 1)->nullable();
            $table->dateTime('registrado_en');
            $table->timestamp('created_at')->nullable();
            $table->index(['cosecha_id', 'registrado_en']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('posicion_envio');
    }
};
