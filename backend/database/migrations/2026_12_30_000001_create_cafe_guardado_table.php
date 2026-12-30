<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "Guardados": los cafes que el comprador marco con el corazon. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cafe_guardado', function (Blueprint $table) {
            $table->id();
            $table->foreignId('comprador_id')->constrained('comprador')->cascadeOnDelete();
            // cosecha.id es int(11) con signo: integer() para que la FK calce
            $table->integer('cosecha_id');
            $table->foreign('cosecha_id')->references('id')->on('cosecha')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['comprador_id', 'cosecha_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cafe_guardado');
    }
};
