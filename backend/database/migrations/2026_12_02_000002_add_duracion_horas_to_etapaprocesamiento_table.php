<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RF11: cada etapa del beneficio guarda tambien cuanto duro (en horas),
 * por ejemplo fermentacion 24 h o secado 240 h (10 dias). Es opcional
 * porque las etapas ya registradas no lo tienen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('etapaprocesamiento', function (Blueprint $table) {
            $table->decimal('duracion_horas', 6, 1)->nullable()->after('fecha');
        });
    }

    public function down(): void
    {
        Schema::table('etapaprocesamiento', function (Blueprint $table) {
            $table->dropColumn('duracion_horas');
        });
    }
};
