<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Certificaciones del productor (organico, comercio justo, Rainforest u
 * otra), con la entidad que la dio y hasta cuando vale. El comprador las ve
 * en la pagina del QR, marcadas como vigentes o vencidas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificacion', function (Blueprint $table) {
            $table->id();
            $table->integer('productor_id');
            $table->foreign('productor_id')->references('id')->on('productor')->cascadeOnDelete();
            $table->enum('tipo', ['organico', 'comercio_justo', 'rainforest', 'otra']);
            $table->string('nombre', 120)->nullable();
            $table->string('entidad', 120);
            $table->string('codigo', 80)->nullable();
            $table->date('vence_el')->nullable();
            $table->string('archivo', 255)->nullable();
            $table->string('nombre_archivo', 200)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificacion');
    }
};
