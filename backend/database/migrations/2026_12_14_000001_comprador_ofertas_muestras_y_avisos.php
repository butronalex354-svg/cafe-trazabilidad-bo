<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lo que le faltaba al comprador:
 *  - la oferta con precio (y el comprador la acepta o no);
 *  - pedir una muestra antes de comprar, y anotar su propio puntaje;
 *  - el idioma en que quiere ver el sistema y recibir los correos;
 *  - "Lo recibi": como llego su cafe y que puntaje le dio;
 *  - reclamos ligados a su cuenta, con la respuesta de la cooperativa;
 *  - "Avisame cuando haya cafe asi" (busquedas guardadas).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Laravel no cambia un enum sin doctrine/dbal: se hace con SQL directo (MySQL)
        DB::statement("ALTER TABLE pedido_compra MODIFY estado ENUM('pendiente','respondido','ofertado','aceptado','vendido','enviada','recibida','cerrado','cancelado') NOT NULL DEFAULT 'pendiente'");

        Schema::table('pedido_compra', function (Blueprint $table) {
            // compra: "Me interesa"; muestra: un poco de cafe para probarlo antes
            $table->enum('tipo', ['compra', 'muestra'])->default('compra')->after('cosecha_id');

            // La oferta de la cooperativa
            $table->decimal('precio', 10, 2)->nullable()->after('respondido_el');
            $table->string('moneda', 3)->nullable()->after('precio');               // USD, BOB, EUR
            $table->enum('unidad_precio', ['qq', 'kg', 'lb'])->nullable()->after('moneda');
            $table->string('entrega', 3)->nullable()->after('unidad_precio');       // EXW, FCA, FOB, CIF, DAP
            $table->string('lugar_entrega', 120)->nullable()->after('entrega');
            $table->decimal('cantidad_oferta_qq', 10, 2)->nullable()->after('lugar_entrega');
            $table->date('fecha_embarque')->nullable()->after('cantidad_oferta_qq');
            $table->date('oferta_valida_hasta')->nullable()->after('fecha_embarque');
            $table->dateTime('aceptado_el')->nullable()->after('oferta_valida_hasta');
            // Por que no la quiso (al cancelar), si lo dijo
            $table->text('motivo_comprador')->nullable()->after('aceptado_el');

            // La muestra
            $table->text('direccion_envio')->nullable()->after('motivo_comprador');
            $table->dateTime('enviada_el')->nullable()->after('direccion_envio');
            $table->dateTime('recibida_el')->nullable()->after('enviada_el');
            $table->decimal('puntaje_comprador', 5, 2)->nullable()->after('recibida_el');
            $table->text('notas_comprador')->nullable()->after('puntaje_comprador');
        });

        Schema::table('comprador', function (Blueprint $table) {
            $table->string('idioma', 2)->default('es')->after('ciudad');
        });

        Schema::table('exportacion', function (Blueprint $table) {
            // "Lo recibi": lo llena el comprador cuando le llega el cafe
            $table->dateTime('recibido_el')->nullable()->after('mostrar_precio');
            $table->enum('llegada', ['bien', 'con_problemas'])->nullable()->after('recibido_el');
            $table->decimal('puntaje_comprador', 5, 2)->nullable()->after('llegada');
            $table->text('comentario_comprador')->nullable()->after('puntaje_comprador');
        });

        Schema::table('reclamo', function (Blueprint $table) {
            $table->foreignId('comprador_id')->nullable()->after('cosecha_id')->constrained('comprador')->nullOnDelete();
            $table->text('respuesta')->nullable()->after('estado');
            $table->dateTime('atendido_el')->nullable()->after('respuesta');
        });

        // "Avisame cuando haya cafe asi": los filtros del catalogo guardados
        Schema::create('aviso_cafe', function (Blueprint $table) {
            $table->id();
            $table->foreignId('comprador_id')->constrained('comprador')->cascadeOnDelete();
            $table->json('filtros');
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        // Los lotes nuevos que coincidieron con un aviso (para la campana)
        Schema::create('aviso_cafe_lote', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aviso_cafe_id')->constrained('aviso_cafe')->cascadeOnDelete();
            $table->integer('cosecha_id');
            $table->foreign('cosecha_id')->references('id')->on('cosecha')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['aviso_cafe_id', 'cosecha_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aviso_cafe_lote');
        Schema::dropIfExists('aviso_cafe');

        Schema::table('reclamo', function (Blueprint $table) {
            $table->dropForeign(['comprador_id']);
            $table->dropColumn(['comprador_id', 'respuesta', 'atendido_el']);
        });

        Schema::table('exportacion', function (Blueprint $table) {
            $table->dropColumn(['recibido_el', 'llegada', 'puntaje_comprador', 'comentario_comprador']);
        });

        Schema::table('comprador', function (Blueprint $table) {
            $table->dropColumn('idioma');
        });

        Schema::table('pedido_compra', function (Blueprint $table) {
            $table->dropColumn([
                'tipo', 'precio', 'moneda', 'unidad_precio', 'entrega', 'lugar_entrega', 'cantidad_oferta_qq',
                'fecha_embarque', 'oferta_valida_hasta', 'aceptado_el', 'motivo_comprador',
                'direccion_envio', 'enviada_el', 'recibida_el', 'puntaje_comprador', 'notas_comprador',
            ]);
        });

        DB::statement("UPDATE pedido_compra SET estado = 'respondido' WHERE estado IN ('ofertado','aceptado')");
        DB::statement("UPDATE pedido_compra SET estado = 'cerrado' WHERE estado IN ('enviada','recibida')");
        DB::statement("ALTER TABLE pedido_compra MODIFY estado ENUM('pendiente','respondido','vendido','cerrado','cancelado') NOT NULL DEFAULT 'pendiente'");
    }
};
