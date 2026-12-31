<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Cosecha;
use App\Models\Parcela;
use App\Models\PosicionEnvio;
use App\Models\Productor;
use App\Models\User;
use App\Services\Rutas\CalculadorRutas;
use App\Services\Rutas\PorTierra;
use App\Services\Rutas\RedMaritima;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Ruta real del envio (carretera y mar), tiempo estimado de llegada y el
 * GPS del chofer compartido con un enlace.
 */
class RutasYSeguimientoTest extends TestCase
{
    use RefreshDatabase;

    private const HAMBURGO = [
        'pais_destino' => 'Alemania', 'ciudad_destino' => 'Hamburgo', 'comprador' => 'Tostaduría Ejemplo GmbH',
        'medio_transporte' => 'barco', 'puerto_embarque' => 'arica', 'lat_destino' => 53.5511, 'lng_destino' => 9.9937,
    ];

    private const BUENOS_AIRES = [
        'pais_destino' => 'Argentina', 'ciudad_destino' => 'Buenos Aires', 'comprador' => 'Café del Sur SRL',
        'medio_transporte' => 'camion', 'lat_destino' => -34.6037, 'lng_destino' => -58.3816,
    ];

    private User $admin;

    private function loteExportado(array $destino): Cosecha
    {
        $usuario = User::factory()->create();
        $productor = Productor::create(['usuario_id' => $usuario->id, 'nombre_completo' => $usuario->nombre]);
        // Parcela en Caranavi (Yungas de La Paz)
        $parcela = Parcela::create(['productor_id' => $productor->id, 'nombre_parcela' => 'Santa Rosa', 'tamano_terreno' => 2, 'ubicacion' => '-15.8370, -67.5660']);
        $cosecha = Cosecha::create(['parcela_id' => $parcela->id, 'fecha' => now()->toDateString(), 'cantidad' => 500, 'variedad_cafe' => 'Caturra']);

        $verificador = User::factory()->verificador()->create();
        $this->admin = User::factory()->administrador()->create();
        $this->actingAs($usuario, 'sanctum')->postJson("/api/cosechas/{$cosecha->id}/solicitar-verificacion")->assertStatus(201);
        $this->actingAs($verificador, 'sanctum')->putJson("/api/verificador/solicitudes/{$cosecha->verificacion()->first()->id}", ['estado' => 'verificado'])->assertStatus(200);
        $this->actingAs($this->admin, 'sanctum')->putJson("/api/administrador/lotes/{$cosecha->id}/autorizar-exportacion", $destino)->assertStatus(200);

        return $cosecha;
    }

    private function etapa(Cosecha $c, string $estado, float $lat, float $lng, string $lugar, array $extra = [])
    {
        return $this->actingAs($this->admin, 'sanctum')->postJson("/api/administrador/lotes/{$c->id}/envio", [
            'estado' => $estado, 'fecha' => now()->toDateString(), 'lugar' => $lugar, 'lat' => $lat, 'lng' => $lng,
        ] + $extra);
    }

    public function test_avion_ya_no_se_puede_elegir_y_barco_guarda_el_puerto_de_embarque(): void
    {
        $cosecha = $this->loteExportado(self::HAMBURGO);
        $this->assertDatabaseHas('exportacion', ['cosecha_id' => $cosecha->id, 'puerto_embarque' => 'Puerto de Arica, Chile']);

        $otro = $this->loteExportado(self::BUENOS_AIRES);
        $this->assertDatabaseHas('exportacion', ['cosecha_id' => $otro->id, 'medio_transporte' => 'camion', 'puerto_embarque' => null]);

        // Un tercer lote, verificado, que intenta salir en avion
        $usuario = User::factory()->create();
        $productor = Productor::create(['usuario_id' => $usuario->id, 'nombre_completo' => 'X']);
        $parcela = Parcela::create(['productor_id' => $productor->id, 'nombre_parcela' => 'P', 'tamano_terreno' => 1]);
        $lote = Cosecha::create(['parcela_id' => $parcela->id, 'fecha' => now()->toDateString(), 'cantidad' => 10, 'variedad_cafe' => 'Típica']);
        $lote->verificacion()->create(['estado' => 'verificado', 'fecha_solicitud' => now()]);
        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/administrador/lotes/{$lote->id}/autorizar-exportacion", ['medio_transporte' => 'avion'] + self::HAMBURGO)
            ->assertStatus(422);
    }

    public function test_cada_etapa_guarda_su_tramo_por_carretera_y_desde_el_puerto_por_mar(): void
    {
        $cosecha = $this->loteExportado(self::HAMBURGO);

        // Caranavi -> El Alto: camion (sin servicio de internet en las pruebas: aproximada)
        $this->etapa($cosecha, 'listo_transporte', -16.5000, -68.1500, 'El Alto')
            ->assertStatus(201)
            ->assertJsonPath('envio.medio', 'camion')
            ->assertJsonPath('envio.ruta_fuente', 'aproximada');
        // -> Puerto de Arica: sigue en camion
        $this->etapa($cosecha, 'en_aduana', -18.4740, -70.3190, 'Puerto de Arica')->assertJsonPath('envio.medio', 'camion');
        // -> Colon, Panama: desde el puerto se va por mar, por la red maritima (no una recta)
        $r = $this->etapa($cosecha, 'en_transito', 9.3592, -79.9014, 'Colón, Panamá')->assertStatus(201);
        $r->assertJsonPath('envio.medio', 'barco')->assertJsonPath('envio.ruta_fuente', 'maritima');
        $this->assertGreaterThan(2, count($r->json('envio.ruta')));
        $this->assertGreaterThan(3000, $r->json('envio.distancia_km'));
    }

    public function test_la_red_maritima_cruza_por_panama_y_no_salta_el_mapa_en_el_pacifico(): void
    {
        [$puntos, $km] = RedMaritima::ruta(-18.4738, -70.3195, 53.5461, 9.9661);
        $this->assertGreaterThan(11000, $km);
        $this->assertLessThan(15000, $km);
        // pasa cerca del canal de Panama
        $cerca = collect($puntos)->contains(fn ($p) => abs($p[0] - 9.0) < 1.5 && abs($p[1] + 79.6) < 1.5);
        $this->assertTrue($cerca, 'La ruta Arica-Hamburgo deberia pasar por el canal de Panama');

        // Arica - Yokohama: las longitudes siguen seguidas (sin saltos de 360)
        [$puntos] = RedMaritima::ruta(-18.4738, -70.3195, 35.4437, 139.638);
        for ($i = 1; $i < count($puntos); $i++) {
            $this->assertLessThan(180, abs($puntos[$i][1] - $puntos[$i - 1][1]));
        }
    }

    public function test_el_seguimiento_publico_da_la_hora_estimada_de_llegada_con_descansos_y_esperas(): void
    {
        $cosecha = $this->loteExportado(self::BUENOS_AIRES);
        $this->etapa($cosecha, 'en_transito', -16.5000, -68.1500, 'El Alto')->assertStatus(201);

        $this->app['auth']->forgetGuards();
        $r = $this->getJson("/api/trazabilidad/{$cosecha->codigo_trazabilidad}/seguimiento")->assertStatus(200);
        $e = $r->json('estimacion');
        $this->assertFalse($e['entregado']);
        $this->assertSame('camion', $e['tramos'][0]['medio']);
        $this->assertGreaterThan(1500, $e['km_restantes']);
        // Mas de un dia de manejo: tiene que sumar descansos del chofer y la frontera
        $this->assertGreaterThan(0, $e['horas']['descansos']);
        $this->assertSame('frontera', $e['esperas'][0]['motivo']);
        $this->assertEqualsWithDelta(
            $e['horas']['manejo'] + $e['horas']['descansos'] + $e['horas']['esperas'],
            $e['horas']['total'], 0.2
        );
        $this->assertNotNull($e['llegada_estimada']);

        // Entregado: ya no hay estimacion
        $this->etapa($cosecha, 'entregado', -34.6037, -58.3816, 'Buenos Aires')->assertStatus(201);
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/trazabilidad/{$cosecha->codigo_trazabilidad}/seguimiento")->assertJsonPath('estimacion.entregado', true);
        // y no se pueden agregar mas estados
        $this->etapa($cosecha, 'en_transito', -30.0, -60.0, 'Otro lugar')->assertStatus(422);
    }

    public function test_un_envio_por_barco_estima_camion_hasta_el_puerto_y_luego_mar(): void
    {
        $cosecha = $this->loteExportado(self::HAMBURGO);
        $this->app['auth']->forgetGuards();
        $e = $this->getJson("/api/trazabilidad/{$cosecha->codigo_trazabilidad}/seguimiento")->json('estimacion');

        $this->assertSame(['camion', 'barco'], array_column($e['tramos'], 'medio'));
        $this->assertSame(['frontera', 'puerto', 'aduana_destino'], array_column($e['esperas'], 'motivo'));
        $this->assertGreaterThan(0, $e['horas']['navegacion']);
    }

    public function test_a_un_destino_tierra_adentro_el_barco_llega_a_la_costa_y_sigue_en_camion(): void
    {
        $madrid = ['pais_destino' => 'España', 'ciudad_destino' => 'Madrid', 'comprador' => 'Tostadores de Madrid SL',
            'medio_transporte' => 'barco', 'puerto_embarque' => 'arica', 'lat_destino' => 40.4168, 'lng_destino' => -3.7038];
        $cosecha = $this->loteExportado($madrid);
        $codigo = $cosecha->codigo_trazabilidad;

        // Desde la parcela: camion hasta Arica, barco hasta la costa de España y camion hasta Madrid
        $e = $this->getJson("/api/trazabilidad/{$codigo}/seguimiento")->json('estimacion');
        $this->assertSame(['camion', 'barco', 'camion'], array_column($e['tramos'], 'medio'));
        $costa = end($e['tramos'][1]['geometria']);
        $this->assertSame($costa, $e['tramos'][2]['geometria'][0]);
        $this->assertSame([40.4168, -3.7038], end($e['tramos'][2]['geometria']));

        // Ya en la costa de España (llego en barco): lo que sigue es en camion
        $this->etapa($cosecha, 'listo_transporte', -18.4738, -70.3195, 'Puerto de Arica')->assertStatus(201);
        $this->etapa($cosecha, 'en_aduana', $costa[0], $costa[1], 'Puerto de llegada', ['medio' => 'barco'])->assertStatus(201);
        $this->actingAs($this->admin, 'sanctum')->getJson("/api/administrador/lotes/{$cosecha->id}/seguimiento")
            ->assertJsonPath('medio_sugerido', 'camion')
            ->assertJsonPath('estimacion.tramos.0.medio', 'camion')
            ->assertJsonCount(1, 'estimacion.tramos');

        // Tierra adentro en camion: no vuelve a contar Arica, ni frontera, ni puerto
        $this->etapa($cosecha, 'en_transito', 40.0, -1.5, 'Camino a Madrid', ['medio' => 'camion'])->assertStatus(201);
        $e = $this->getJson("/api/trazabilidad/{$codigo}/seguimiento")->json('estimacion');
        $this->assertSame(['camion'], array_column($e['tramos'], 'medio'));
        $this->assertSame([], $e['esperas']);
        $this->assertLessThan(400, $e['km_restantes']);
    }

    public function test_el_chofer_comparte_su_gps_con_el_enlace_y_ese_es_el_camino_del_tramo(): void
    {
        $cosecha = $this->loteExportado(self::BUENOS_AIRES);

        // Solo el administrador crea el enlace
        $productor = User::where('rol', 'productor')->first();
        $this->actingAs($productor, 'sanctum')->postJson("/api/administrador/lotes/{$cosecha->id}/enlace-chofer")->assertStatus(403);
        $token = $this->actingAs($this->admin, 'sanctum')->postJson("/api/administrador/lotes/{$cosecha->id}/enlace-chofer")
            ->assertStatus(200)->json('token');
        $this->assertSame(40, strlen($token));

        $this->app['auth']->forgetGuards();
        // El codigo nunca sale en la pagina publica
        $publica = $this->getJson("/api/trazabilidad/{$cosecha->codigo_trazabilidad}")->assertStatus(200);
        $this->assertStringNotContainsString($token, $publica->getContent());
        $this->assertTrue($publica->json('exportacion.enlace_chofer_activo'));

        $this->getJson('/api/chofer/' . str_repeat('x', 40))->assertStatus(404);
        $this->getJson("/api/chofer/{$token}")->assertStatus(200)->assertJsonPath('destino.ciudad', 'Buenos Aires');

        // Primero tiene que aceptar: sin su permiso no se guarda nada
        $this->postJson("/api/chofer/{$token}/posiciones", ['posiciones' => [['lat' => -16.6, 'lng' => -68.2, 'registrado_en' => now()->toIso8601String()]]])
            ->assertStatus(409)->assertJsonPath('falta_aceptar', true);
        $this->assertSame(0, PosicionEnvio::count());
        $this->postJson("/api/chofer/{$token}/aceptar")->assertStatus(200);

        // Tres puntos por la carretera a Oruro (uno del futuro: se descarta)
        $this->postJson("/api/chofer/{$token}/posiciones", ['posiciones' => [
            ['lat' => -16.60, 'lng' => -68.20, 'precision_m' => 12, 'registrado_en' => now()->subMinutes(30)->toIso8601String()],
            ['lat' => -17.20, 'lng' => -67.70, 'precision_m' => 15, 'velocidad_kmh' => 70, 'registrado_en' => now()->subMinutes(5)->toIso8601String()],
            ['lat' => -17.30, 'lng' => -67.60, 'registrado_en' => now()->addDay()->toIso8601String()],
        ]])->assertStatus(201)->assertJsonPath('guardadas', 2);

        // El seguimiento parte del ultimo GPS
        $s = $this->actingAs($this->admin, 'sanctum')->getJson("/api/administrador/lotes/{$cosecha->id}/seguimiento")->assertStatus(200);
        $s->assertJsonPath('ultima_posicion_gps.lat', -17.2)->assertJsonPath('estimacion.desde.tipo', 'gps');
        $this->assertCount(2, $s->json('recorrido_gps'));

        // La etapa siguiente usa el recorrido del GPS como camino exacto
        $this->etapa($cosecha, 'en_transito', -17.97, -67.11, 'Oruro')->assertStatus(201)->assertJsonPath('envio.ruta_fuente', 'gps');

        // Desactivado, el enlace deja de funcionar
        $this->actingAs($this->admin, 'sanctum')->deleteJson("/api/administrador/lotes/{$cosecha->id}/enlace-chofer")->assertStatus(200);
        $this->app['auth']->forgetGuards();
        $this->postJson("/api/chofer/{$token}/posiciones", ['posiciones' => [['lat' => -18, 'lng' => -67, 'registrado_en' => now()->toIso8601String()]]])->assertStatus(404);
        $this->assertSame(2, PosicionEnvio::count());
    }

    public function test_a_un_pais_del_otro_lado_del_mar_no_se_puede_ir_solo_en_camion(): void
    {
        $lote = $this->loteExportado(self::BUENOS_AIRES); // a Argentina si
        $lote->inventario()->update(['estado' => 'terminado', 'cantidad_disponible' => 500]);

        $autorizar = fn (array $datos) => $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/administrador/lotes/{$lote->id}/autorizar-exportacion", $datos + self::HAMBURGO);
        $autorizar(['medio_transporte' => 'camion'])->assertStatus(422)
            ->assertJsonPath('message', 'A Alemania no se llega solo en camión: hay mar de por medio. Elige «Camión y barco».');
        $autorizar(['medio_transporte' => 'camion', 'pais_destino' => ['Perú']])->assertStatus(422);
        $this->assertDatabaseHas('exportacion', ['cosecha_id' => $lote->id, 'pais_destino' => 'Argentina', 'medio_transporte' => 'camion']);

        // Da igual como se escriba el pais
        foreach (['Perú', 'PERU', ' colombia '] as $pais) {
            $this->assertTrue(PorTierra::llega($pais), $pais);
        }
        foreach (['Alemania', 'Estados Unidos', '', null] as $pais) {
            $this->assertFalse(PorTierra::llega($pais), (string) $pais);
        }
    }

    public function test_un_envio_guardado_en_camion_al_otro_lado_del_mar_se_corrige_a_barco(): void
    {
        $malo = $this->loteExportado(self::HAMBURGO);
        $bueno = $this->loteExportado(self::BUENOS_AIRES);
        $malEscrito = $this->loteExportado(self::BUENOS_AIRES);
        $this->etapa($malo, 'listo_transporte', -16.50, -68.15, 'El Alto')->assertStatus(201);
        $malo->exportacion()->update(['medio_transporte' => 'camion', 'puerto_embarque' => null, 'lat_puerto' => null, 'lng_puerto' => null]);
        $malEscrito->exportacion()->update(['pais_destino' => 'Argentna']);

        (require database_path('migrations/2026_12_30_000002_camion_que_cruzaba_el_mar_pasa_a_barco.php'))->up();

        $this->assertDatabaseHas('exportacion', ['cosecha_id' => $malo->id, 'medio_transporte' => 'barco', 'puerto_embarque' => 'Puerto de Arica, Chile', 'ciudad_destino' => 'Hamburgo']);
        $this->assertDatabaseHas('exportacion', ['cosecha_id' => $bueno->id, 'medio_transporte' => 'camion']);
        $this->assertDatabaseHas('exportacion', ['cosecha_id' => $malEscrito->id, 'medio_transporte' => 'camion']);
        $this->assertNull($malo->envios()->first()->ruta);
        $this->assertSame(1, Auditoria::where('accion', 'corregir_transporte')->count());

        // Al arrancar se vuelve a calcular el camino, y el mapa ya va por tierra y por mar
        $this->artisan('envios:calcular-rutas')->assertSuccessful();
        $this->assertNotNull($malo->envios()->first()->ruta);
        $tramos = $this->getJson("/api/trazabilidad/{$malo->codigo_trazabilidad}/seguimiento")->assertStatus(200)->json('estimacion.tramos');
        $this->assertSame(['camion', 'barco'], array_column($tramos, 'medio'));
    }

    public function test_no_se_acepta_una_carretera_que_empieza_en_otro_continente(): void
    {
        // Lo que de verdad contesta OSRM de Bolivia a Hamburgo: mueve la parcela a Portugal
        config(['rutas.servicios_externos' => true, 'rutas.ors_api_key' => null]);
        Http::fake(['router.project-osrm.org/*' => Http::response([
            'code' => 'Ok',
            'routes' => [['distance' => 2844380.7, 'duration' => 109127.7, 'geometry' => ['coordinates' => [[-8.9965, 37.0232], [2.35, 48.85], [10.0013, 53.55]]]]],
        ])]);

        $tramo = app(CalculadorRutas::class)->porCarretera([-14.74, -68.47], [53.5501, 10.0013]);

        $this->assertSame('aproximada', $tramo['fuente']);
        $this->assertGreaterThan(9000, $tramo['km']);
    }

    public function test_con_internet_el_tramo_en_camion_sigue_la_carretera_de_osrm(): void
    {
        config(['rutas.servicios_externos' => true, 'rutas.ors_api_key' => null]);
        Http::fake([
            'router.project-osrm.org/*' => Http::response([
                'code' => 'Ok',
                'routes' => [[
                    'distance' => 489776.5, 'duration' => 26029.5,
                    'geometry' => ['coordinates' => [[-68.15, -16.50], [-68.90, -17.30], [-69.40, -18.10], [-70.31, -18.47]]],
                ]],
            ]),
            '*' => Http::response([], 500),
        ]);

        $cosecha = $this->loteExportado(self::HAMBURGO);
        $this->etapa($cosecha, 'listo_transporte', -16.50, -68.15, 'El Alto')->assertStatus(201);
        $r = $this->etapa($cosecha, 'en_aduana', -18.4738, -70.3195, 'Puerto de Arica')->assertStatus(201);

        $r->assertJsonPath('envio.ruta_fuente', 'osrm')->assertJsonPath('envio.distancia_km', 489.8);
        // 7,2 h de auto x 1,25 de camion = 9 h
        $this->assertEqualsWithDelta(9.0, $r->json('envio.duracion_h'), 0.1);
        $this->assertGreaterThanOrEqual(5, count($r->json('envio.ruta')));
    }
}
