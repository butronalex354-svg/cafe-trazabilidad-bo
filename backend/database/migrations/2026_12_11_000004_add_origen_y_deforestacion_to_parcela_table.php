<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Origen exacto de la parcela, que se completa solo con las coordenadas:
 * altitud (msnm), comunidad, municipio, provincia y departamento.
 *
 * Y la revision de deforestacion que hace el Verificador: la norma europea
 * pide que el cafe no venga de tierras deforestadas despues del 31/12/2020.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parcela', function (Blueprint $table) {
            $table->smallInteger('altitud_msnm')->nullable();
            $table->string('comunidad', 100)->nullable();
            $table->string('municipio', 100)->nullable();
            $table->string('provincia', 100)->nullable();
            $table->string('departamento', 100)->nullable();
            $table->enum('deforestacion', ['sin_deforestacion', 'con_deforestacion'])->nullable();
            $table->date('deforestacion_revisada_el')->nullable();
            $table->integer('deforestacion_revisada_por')->nullable();
            $table->foreign('deforestacion_revisada_por')->references('id')->on('usuario')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('parcela', function (Blueprint $table) {
            $table->dropForeign(['deforestacion_revisada_por']);
            $table->dropColumn([
                'altitud_msnm', 'comunidad', 'municipio', 'provincia', 'departamento',
                'deforestacion', 'deforestacion_revisada_el', 'deforestacion_revisada_por',
            ]);
        });
    }
};
