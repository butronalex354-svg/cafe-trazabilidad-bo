<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documentos que necesita un lote para salir de Bolivia: certificado
 * fitosanitario (SENASAG), certificado de origen (SENAVEX), declaracion de
 * exportacion (Aduana Nacional) u otro. "publico": el comprador lo puede
 * descargar desde la pagina del QR.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documento_exportacion', function (Blueprint $table) {
            $table->id();
            $table->integer('cosecha_id');
            $table->foreign('cosecha_id')->references('id')->on('cosecha')->cascadeOnDelete();
            $table->enum('tipo', ['fitosanitario', 'certificado_origen', 'declaracion_aduana', 'otro']);
            $table->string('nombre', 120)->nullable();
            $table->string('entidad', 120)->nullable();
            $table->string('numero', 80)->nullable();
            $table->date('fecha_emision')->nullable();
            $table->string('archivo', 255);
            $table->string('nombre_archivo', 200);
            $table->boolean('publico')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documento_exportacion');
    }
};
