<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa nueva del beneficio: el trillado, que le saca la cascara al cafe
 * pergamino y lo deja en oro (cafe verde), que es como se exporta. Va
 * despues del secado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('etapaprocesamiento', function (Blueprint $table) {
            $table->enum('etapa', ['despulpado', 'fermentacion', 'lavado', 'secado', 'trillado', 'tostado', 'envasado', 'embalaje'])->change();
        });
    }

    public function down(): void
    {
        Schema::table('etapaprocesamiento', function (Blueprint $table) {
            $table->enum('etapa', ['despulpado', 'fermentacion', 'lavado', 'secado', 'tostado', 'envasado', 'embalaje'])->change();
        });
    }
};
