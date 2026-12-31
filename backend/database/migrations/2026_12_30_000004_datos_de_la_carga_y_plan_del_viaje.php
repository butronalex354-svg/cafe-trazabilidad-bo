<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La carga y el viaje de un lote exportado:
 * - cuanto va (kg y sacos), quien lo lleva (chofer, placa, empresa) y el
 *   precinto con el que se cerro el camion o el contenedor;
 * - lo que dice el comprador al recibirlo: cuantos sacos y como llego el precinto;
 * - cuando el chofer acepto compartir su ubicacion;
 * - plan: el camino y los tiempos calculados del viaje entero, para comparar
 *   con lo que de verdad paso (pasos del viaje y atraso).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exportacion', function (Blueprint $table) {
            $table->decimal('kg', 10, 2)->nullable()->after('numero_guia');
            $table->unsignedInteger('sacos')->nullable()->after('kg');
            $table->string('chofer_nombre', 120)->nullable()->after('sacos');
            $table->string('placa', 20)->nullable()->after('chofer_nombre');
            $table->string('transportista', 120)->nullable()->after('placa');
            $table->string('precinto', 60)->nullable()->after('transportista');
            $table->unsignedInteger('sacos_recibidos')->nullable()->after('comentario_comprador');
            // ok: mismo numero y sin romper | mal: distinto o roto | no_vi
            $table->string('precinto_llegada', 8)->nullable()->after('sacos_recibidos');
            $table->timestamp('chofer_acepto_el')->nullable()->after('token_chofer');
            $table->json('plan')->nullable()->after('chofer_acepto_el');
        });
        Schema::table('posicion_envio', function (Blueprint $table) {
            $table->index('registrado_en');
        });
    }

    public function down(): void
    {
        Schema::table('posicion_envio', function (Blueprint $table) {
            $table->dropIndex(['registrado_en']);
        });
        Schema::table('exportacion', function (Blueprint $table) {
            $table->dropColumn(['kg', 'sacos', 'chofer_nombre', 'placa', 'transportista', 'precinto', 'sacos_recibidos', 'precinto_llegada', 'chofer_acepto_el', 'plan']);
        });
    }
};
