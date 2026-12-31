<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Entrega confirmada por quien recibe:
 * - envio.origen: quien cargo la etapa (la cooperativa, o el comprador al
 *   tocar "Ya me llego"); envio.confirmado: el comprador dijo que le llego.
 * - envio.tramos: el camino de una etapa a la que se llego por mas de un
 *   medio (camion hasta el puerto y barco), para dibujar cada parte.
 * - foto_entrega: fotos de los sacos al entregar. Las ven la cooperativa, el
 *   comprador y el productor; nunca la pagina publica del QR.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('envio', function (Blueprint $table) {
            $table->json('tramos')->nullable()->after('ruta');
            $table->string('origen', 12)->default('cooperativa')->after('ruta_fuente');
            $table->boolean('confirmado')->default(false)->after('origen');
        });

        // Los que ya estaban entregados y el comprador ya habia dicho como le llego
        DB::table('envio')->where('estado', 'entregado')
            ->whereIn('cosecha_id', DB::table('exportacion')->whereNotNull('recibido_el')->select('cosecha_id'))
            ->update(['confirmado' => true]);

        Schema::create('foto_entrega', function (Blueprint $table) {
            $table->id();
            $table->integer('cosecha_id');
            $table->foreign('cosecha_id')->references('id')->on('cosecha')->cascadeOnDelete();
            // comprador | cooperativa | chofer
            $table->string('subida_por', 12);
            $table->string('archivo', 255);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['cosecha_id', 'subida_por']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('foto_entrega');
        Schema::table('envio', function (Blueprint $table) {
            $table->dropColumn(['tramos', 'origen', 'confirmado']);
        });
    }
};
