<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El camino real que hizo el lote para llegar a cada etapa del envio: por
 * carretera (camion) o por mar (barco), con sus kilometros y horas. Se
 * calcula al guardar la etapa y se guarda, para que la ruta del mapa no
 * cambie despues aunque cambien las carreteras.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('envio', function (Blueprint $table) {
            $table->string('medio', 10)->default('camion')->after('lng');
            $table->json('ruta')->nullable()->after('medio');
            $table->decimal('distancia_km', 8, 1)->nullable()->after('ruta');
            $table->decimal('duracion_h', 7, 1)->nullable()->after('distancia_km');
            $table->string('ruta_fuente', 20)->nullable()->after('duracion_h');
        });
    }

    public function down(): void
    {
        Schema::table('envio', function (Blueprint $table) {
            $table->dropColumn(['medio', 'ruta', 'distancia_km', 'duracion_h', 'ruta_fuente']);
        });
    }
};
