<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El comprador (o cliente) como un usuario mas del sistema:
 *  - el rol "comprador" en la tabla usuario;
 *  - sus datos (empresa, pais, ciudad) en la tabla comprador;
 *  - los pedidos que hace desde el catalogo ("Me interesa este cafe"),
 *    que le llegan al Administrador;
 *  - y en la exportacion, a que cuenta de comprador se le vendio el lote
 *    (asi lo ve en "Mis compras" con su envio y sus documentos).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Laravel no cambia un enum sin doctrine/dbal: se hace con SQL directo (MySQL)
        DB::statement("ALTER TABLE usuario MODIFY rol ENUM('productor','verificador','administrador','comprador') NOT NULL");

        Schema::create('comprador', function (Blueprint $table) {
            $table->id();
            $table->integer('usuario_id')->unique();
            $table->foreign('usuario_id')->references('id')->on('usuario')->cascadeOnDelete();
            $table->string('empresa', 150)->nullable();
            $table->string('pais', 80)->nullable();
            $table->string('ciudad', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('pedido_compra', function (Blueprint $table) {
            $table->id();
            $table->foreignId('comprador_id')->constrained('comprador')->cascadeOnDelete();
            $table->integer('cosecha_id');
            $table->foreign('cosecha_id')->references('id')->on('cosecha')->cascadeOnDelete();
            $table->decimal('cantidad_qq', 10, 2)->nullable();
            $table->text('mensaje')->nullable();
            // pendiente: espera respuesta; respondido: el administrador contesto;
            // vendido: se le exporto a este comprador; cerrado: no se pudo
            // (otro lo compro o el administrador lo cerro); cancelado: lo quito el comprador
            $table->enum('estado', ['pendiente', 'respondido', 'vendido', 'cerrado', 'cancelado'])->default('pendiente');
            $table->text('respuesta')->nullable();
            $table->integer('respondido_por')->nullable();
            $table->foreign('respondido_por')->references('id')->on('usuario')->nullOnDelete();
            $table->dateTime('respondido_el')->nullable();
            $table->timestamps();
            $table->index(['cosecha_id', 'estado']);
        });

        Schema::table('exportacion', function (Blueprint $table) {
            $table->foreignId('comprador_id')->nullable()->after('comprador')->constrained('comprador')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('exportacion', function (Blueprint $table) {
            $table->dropForeign(['comprador_id']);
            $table->dropColumn('comprador_id');
        });
        Schema::dropIfExists('pedido_compra');
        Schema::dropIfExists('comprador');
        DB::statement("DELETE FROM usuario WHERE rol = 'comprador'");
        DB::statement("ALTER TABLE usuario MODIFY rol ENUM('productor','verificador','administrador') NOT NULL");
    }
};
