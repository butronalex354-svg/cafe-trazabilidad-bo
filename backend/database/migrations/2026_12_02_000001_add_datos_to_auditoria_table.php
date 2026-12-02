<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Detalle de cada entrada de la auditoria, para el boton "Ver":
 * que lote fue, y que cambio (valor de antes -> valor de despues).
 * Las entradas viejas quedan con datos = null y se muestran igual.
 * El indice en created_at es para el filtro por fechas y el orden.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auditoria', function (Blueprint $table) {
            $table->json('datos')->nullable()->after('descripcion');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('auditoria', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
            $table->dropColumn('datos');
        });
    }
};
