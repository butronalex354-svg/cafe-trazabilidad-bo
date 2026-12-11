<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Como se beneficio el lote (lavado, natural o honey) y cuanto pesa en cada
 * estado del grano: la cosecha se registra en cereza (cantidad), despues del
 * secado queda en pergamino y despues del trillado en oro (cafe verde, el
 * que se exporta).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cosecha', function (Blueprint $table) {
            $table->enum('tipo_proceso', ['lavado', 'natural', 'honey'])->nullable();
            $table->decimal('kg_pergamino', 10, 2)->nullable();
            $table->decimal('kg_oro', 10, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cosecha', function (Blueprint $table) {
            $table->dropColumn(['tipo_proceso', 'kg_pergamino', 'kg_oro']);
        });
    }
};
