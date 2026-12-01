<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Datos del destino de un lote exportado: a que pais y ciudad va, quien lo
 * compra, en que viaja y su numero/enlace de seguimiento de la empresa de
 * transporte. Se cargan al autorizar la exportacion. Las coordenadas del
 * destino sirven para dibujar la ruta en el mapa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exportacion', function (Blueprint $table) {
            $table->id();
            $table->integer('cosecha_id')->unique();
            $table->foreign('cosecha_id')->references('id')->on('cosecha')->cascadeOnDelete();
            $table->string('pais_destino', 80);
            $table->string('ciudad_destino', 120);
            $table->string('comprador', 150);
            $table->enum('medio_transporte', ['camion', 'barco', 'avion']);
            $table->string('numero_guia', 80)->nullable();
            $table->string('enlace_seguimiento', 500)->nullable();
            $table->decimal('lat_destino', 10, 7)->nullable();
            $table->decimal('lng_destino', 10, 7)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exportacion');
    }
};
