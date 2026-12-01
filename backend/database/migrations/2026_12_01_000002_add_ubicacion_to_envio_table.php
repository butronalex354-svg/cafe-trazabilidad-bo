<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Donde estaba el lote en cada etapa del envio (ej. "Puerto de Arica"),
 * con su punto GPS: lo toma el celular al actualizar el estado, o se marca
 * en el mapa. Con estos puntos se dibuja la ruta del lote.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('envio', function (Blueprint $table) {
            $table->string('lugar', 150)->nullable()->after('nota');
            $table->decimal('lat', 10, 7)->nullable()->after('lugar');
            $table->decimal('lng', 10, 7)->nullable()->after('lat');
        });
    }

    public function down(): void
    {
        Schema::table('envio', function (Blueprint $table) {
            $table->dropColumn(['lugar', 'lat', 'lng']);
        });
    }
};
