<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cata del lote (protocolo SCA): puntaje de taza de 0 a 100 (desde 80 es
 * cafe de especialidad), las notas de sabor y el tamaño del grano (criba o
 * malla, en 64avos de pulgada).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('controlcalidad', function (Blueprint $table) {
            $table->decimal('puntaje_taza', 5, 2)->nullable();
            $table->string('notas_cata', 255)->nullable();
            $table->unsignedTinyInteger('criba')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('controlcalidad', function (Blueprint $table) {
            $table->dropColumn(['puntaje_taza', 'notas_cata', 'criba']);
        });
    }
};
