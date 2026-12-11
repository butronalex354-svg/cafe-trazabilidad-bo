<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Exportacion:
 * - puerto de embarque: Bolivia no tiene mar, el lote va en camion hasta un
 *   puerto (Arica, Iquique, Ilo o Matarani) y de ahi sigue en barco;
 * - enlace del chofer: un codigo secreto para que el chofer comparta su GPS
 *   desde el celular, sin cuenta (como el comprador con el QR);
 * - precio pagado al productor, en bolivianos por quintal (46 kg).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exportacion', function (Blueprint $table) {
            $table->string('puerto_embarque', 80)->nullable()->after('lng_destino');
            $table->decimal('lat_puerto', 10, 7)->nullable()->after('puerto_embarque');
            $table->decimal('lng_puerto', 10, 7)->nullable()->after('lat_puerto');
            $table->string('token_chofer', 64)->nullable()->unique()->after('lng_puerto');
            $table->decimal('precio_productor_bs', 10, 2)->nullable()->after('token_chofer');
            $table->boolean('mostrar_precio')->default(true)->after('precio_productor_bs');
        });
    }

    public function down(): void
    {
        Schema::table('exportacion', function (Blueprint $table) {
            $table->dropUnique(['token_chofer']);
            $table->dropColumn(['puerto_embarque', 'lat_puerto', 'lng_puerto', 'token_chofer', 'precio_productor_bs', 'mostrar_precio']);
        });
    }
};
