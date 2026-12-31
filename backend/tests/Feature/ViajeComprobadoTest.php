<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Comprador;
use App\Models\Cosecha;
use App\Models\Exportacion;
use App\Models\Parcela;
use App\Models\PosicionEnvio;
use App\Models\Productor;
use App\Models\User;
use App\Services\Rutas\Lugares;
use App\Services\Viaje\PasosViaje;
use App\Services\Viaje\VigilanteViaje;
use App\Support\DatosDeCarga;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Lo comprobado y lo calculado de un viaje: la ubicacion exacta solo para el
 * administrador y el comprador, los pasos con su prueba, el atraso, los avisos
 * del GPS, los datos de la carga y el permiso del chofer.
 */
class ViajeComprobadoTest extends TestCase
{
    use RefreshDatabase;

    private const HAMBURGO = [
        'pais_destino' => 'Alemania', 'ciudad_destino' => 'Hamburgo', 'medio_transporte' => 'barco',
        'puerto_embarque' => 'arica', 'lat_destino' => 53.5511, 'lng_destino' => 9.9937,
    ];

    private const BUENOS_AIRES = [
        'pais_destino' => 'Argentina', 'ciudad_destino' => 'Buenos Aires', 'medio_transporte' => 'camion',
        'lat_destino' => -34.6037, 'lng_destino' => -58.3816,
    ];

    private const ARICA = [-18.47382, -70.31951];

    private User $admin;

    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->admin = User::factory()->administrador()->create();
        $this->anna = $this->comprador('Rösterei Nord');
        // Mediodia en Bolivia: los dias de las pruebas no cambian segun la hora en que se corren
        $this->travelTo(Carbon::parse('2027-01-05 12:00', 'America/La_Paz'));
    }

    private function comprador(string $empresa): User
    {
        $u = User::factory()->create(['rol' => 'comprador']);
        Comprador::create(['usuario_id' => $u->id, 'empresa' => $empresa, 'pais' => 'Alemania']);

        return $u->fresh();
    }

    private function vender(array $destino): Cosecha
    {
        $usuario = User::factory()->create();
        $p = Productor::create(['usuario_id' => $usuario->id, 'nombre_completo' => $usuario->nombre]);
        $parcela = Parcela::create(['productor_id' => $p->id, 'nombre_parcela' => 'Santa Rosa', 'tamano_terreno' => 2, 'ubicacion' => '-15.8370, -67.5660']);
        $c = Cosecha::create(['parcela_id' => $parcela->id, 'fecha' => now()->toDateString(), 'cantidad' => 500, 'variedad_cafe' => 'Caturra']);
        $c->verificacion()->create(['estado' => 'verificado', 'fecha_solicitud' => now()]);
        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/administrador/lotes/{$c->id}/autorizar-exportacion", $destino + ['comprador_id' => $this->anna->comprador->id])->assertStatus(200);

        return $c;
    }

    /** Con una carretera "real" (la que contestaria el servicio): pasa por Oruro y Tambo Quemado */
    private function conCarretera(): void
    {
        config(['rutas.servicios_externos' => true, 'rutas.ors_api_key' => null]);
        Http::fake(['router.project-osrm.org/*' => Http::response([
            'code' => 'Ok',
            'routes' => [['distance' => 800000, 'duration' => 16 * 3600, 'geometry' => ['coordinates' => [
                [-67.566, -15.837], [-68.15, -16.50], [-67.60, -17.23], [-68.90, -18.20], [-69.033, -18.283], [-69.60, -18.30], [-70.3195, -18.4738],
            ]]]],
        ])]);
    }

    private function choferAcepta(Cosecha $c): string
    {
        $token = $this->actingAs($this->admin, 'sanctum')->postJson("/api/administrador/lotes/{$c->id}/enlace-chofer")->assertStatus(200)->json('token');
        $this->postJson("/api/chofer/{$token}/aceptar")->assertStatus(200);

        return $token;
    }

    private function gps(Cosecha $c, float $lat, float $lng, Carbon $cuando): void
    {
        PosicionEnvio::create(['cosecha_id' => $c->id, 'lat' => $lat, 'lng' => $lng, 'precision_m' => 10, 'registrado_en' => $cuando->copy()->utc(), 'created_at' => now()]);
    }

    private function etapa(Cosecha $c, string $estado, ?float $lat, ?float $lng, string $lugar, array $extra = [])
    {
        return $this->actingAs($this->admin, 'sanctum')->postJson("/api/administrador/lotes/{$c->id}/envio", $extra + [
            'estado' => $estado, 'fecha' => now('America/La_Paz')->toDateString(), 'lugar' => $lugar, 'lat' => $lat, 'lng' => $lng,
        ])->assertStatus(201);
    }

    private function viaje(Cosecha $c): array
    {
        return $this->actingAs($this->anna, 'sanctum')->getJson("/api/comprador/compras/{$c->id}/seguimiento")->assertStatus(200)->json('viaje');
    }

    private function publico(Cosecha $c)
    {
        $this->app['auth']->forgetGuards();

        return $this->getJson("/api/trazabilidad/{$c->codigo_trazabilidad}/seguimiento")->assertStatus(200);
    }

    private function paso(array $viaje, string $clave): array
    {
        return collect($viaje['pasos'])->firstWhere('clave', $clave);
    }

    private function campana(User $u): \Illuminate\Support\Collection
    {
        return collect($this->actingAs($u, 'sanctum')->getJson('/api/notificaciones')->assertStatus(200)->json('items'));
    }

    // ---------- Ubicacion exacta solo para quien corresponde ----------

    public function test_la_pagina_publica_solo_dice_cerca_de_que_ciudad(): void
    {
        $c = $this->vender(self::BUENOS_AIRES);
        $token = $this->choferAcepta($c);
        $this->postJson("/api/chofer/{$token}/posiciones", ['posiciones' => [
            ['lat' => -16.6123, 'lng' => -68.1987, 'registrado_en' => now()->subHours(4)->toIso8601String()],
            ['lat' => -17.8234, 'lng' => -67.1456, 'registrado_en' => now()->subMinutes(10)->toIso8601String()],
        ]])->assertStatus(201);

        // El comprador y el administrador: el punto exacto, la hora y el recorrido
        $r = $this->actingAs($this->anna, 'sanctum')->getJson("/api/comprador/compras/{$c->id}/seguimiento")->assertStatus(200);
        $r->assertJsonPath('ultima_posicion_gps.lat', -17.8234)->assertJsonPath('estimacion.desde.lat', -17.8234)->assertJsonCount(2, 'recorrido_gps');
        $this->assertEquals(['clave' => 'en_camino', 'lugar' => 'Oruro', 'cerca' => true, 'pruebas' => ['gps'], 'con_hora' => true], collect($r->json('viaje.situacion'))->except('hora')->all());
        $this->actingAs($this->admin, 'sanctum')->getJson("/api/administrador/lotes/{$c->id}/seguimiento")->assertJsonPath('ultima_posicion_gps.lng', -67.1456);

        // Otro comprador, o alguien sin cuenta: no
        $this->actingAs($this->comprador('Otro'), 'sanctum')->getJson("/api/comprador/compras/{$c->id}/seguimiento")->assertStatus(404);
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/comprador/compras/{$c->id}/seguimiento")->assertStatus(401);

        // El QR: "cerca de Oruro", sin punto, sin recorrido, sin hora
        $p = $this->publico($c);
        $p->assertJsonPath('recorrido_gps', [])->assertJsonPath('ultima_posicion_gps', null)
            ->assertJsonPath('viaje.situacion.lugar', 'Oruro')->assertJsonPath('viaje.situacion.con_hora', false);
        $oruro = Lugares::cerca(-17.8234, -67.1456);
        $this->assertSame([$oruro['lat'], $oruro['lng']], [$p->json('estimacion.desde.lat'), $p->json('estimacion.desde.lng')]);
        $this->assertSame([$oruro['lat'], $oruro['lng']], $p->json('estimacion.tramos.0.geometria.0'));
        $this->assertStringNotContainsString('17.823', $p->getContent());
        $this->assertStringNotContainsString('67.145', $p->getContent());
        $this->assertStringContainsString('T12:00:00', $p->json('viaje.situacion.hora'));
        $this->assertStringContainsString('T12:00:00', $this->paso($p->json('viaje'), 'parcela')['fecha_real']);
    }

    public function test_la_ultima_etapa_tampoco_muestra_el_punto_exacto_hasta_que_se_entrega(): void
    {
        $this->conCarretera();
        $c = $this->vender(self::HAMBURGO);
        $this->etapa($c, 'en_transito', -17.8234, -67.1456, 'Garaje de la calle 6, Oruro');

        $this->app['auth']->forgetGuards();
        $r = $this->getJson("/api/trazabilidad/{$c->codigo_trazabilidad}")->assertStatus(200);
        $r->assertJsonPath('envios.0.lugar', 'Oruro')->assertDontSee('Garaje')->assertDontSee('17.823');
        // El camino termina en la ciudad y se corta bastante antes del punto
        $ruta = $r->json('envios.0.ruta');
        $this->assertSame([$r->json('envios.0.lat'), $r->json('envios.0.lng')], end($ruta));
        // ...pero en la base sigue el punto de verdad
        $this->assertSame(-17.8234, $c->envios()->first()->lat);

        // El puerto es publico: ahi no hay nada que esconder
        $this->etapa($c, 'en_aduana', -18.474, -70.319, 'Puerto de Arica');
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/trazabilidad/{$c->codigo_trazabilidad}")->assertJsonPath('envios.1.lugar', 'Puerto de Arica, Chile');
    }

    // ---------- Pasos con su prueba, y atraso ----------

    public function test_cada_paso_dice_su_fecha_calculada_la_real_y_quien_lo_comprobo(): void
    {
        $this->conCarretera();
        $c = $this->vender(self::HAMBURGO);

        // Todavia no salio: todo calculado, nada comprobado
        $v = $this->viaje($c);
        $this->assertFalse($v['salio']);
        $this->assertSame('sin_salir', $v['situacion']['clave']);
        $this->assertSame(['parcela', 'frontera', 'puerto', 'barco', 'destino', 'entregado'], array_column($v['pasos'], 'clave'));
        $this->assertSame([false], array_values(array_unique(array_column($v['pasos'], 'hecho'))));
        $this->assertSame('Tambo Quemado', $this->paso($v, 'frontera')['lugar']);
        $fechas = array_column($v['pasos'], 'fecha_calculada');
        $this->assertNotContains(null, $fechas);
        $ordenadas = $fechas;
        sort($ordenadas);
        $this->assertSame($ordenadas, $fechas);
        // El ultimo paso y la "llegada estimada" cuentan lo mismo
        $llegada = $this->actingAs($this->anna, 'sanctum')->getJson("/api/comprador/compras/{$c->id}/seguimiento")->json('estimacion.llegada_estimada');
        $this->assertEqualsWithDelta(Carbon::parse($llegada)->timestamp, Carbon::parse(end($fechas))->timestamp, 3600);

        // Sale y pasa la frontera con el GPS del chofer
        $token = $this->choferAcepta($c);
        $salida = now();
        $this->postJson("/api/chofer/{$token}/posiciones", ['posiciones' => [['lat' => -16.50, 'lng' => -68.15, 'registrado_en' => $salida->toIso8601String()]]])->assertStatus(201);
        $this->travel(30)->hours();
        $this->postJson("/api/chofer/{$token}/posiciones", ['posiciones' => [['lat' => -18.283, 'lng' => -69.03, 'registrado_en' => now()->toIso8601String()]]])->assertStatus(201);
        $v = $this->viaje($c);
        $this->assertSame([true, ['gps'], true], [$this->paso($v, 'parcela')['hecho'], $this->paso($v, 'parcela')['pruebas'], $this->paso($v, 'parcela')['con_hora']]);
        $this->assertTrue($this->paso($v, 'frontera')['hecho']);
        $this->assertSame(now()->timestamp, Carbon::parse($this->paso($v, 'frontera')['fecha_real'])->timestamp);
        $this->assertFalse($this->paso($v, 'puerto')['hecho']);
        $this->assertSame(0, $v['atraso_dias']);

        // La cooperativa carga el puerto, y despues un punto en el mar: zarpo "a mas tardar" ese dia
        $this->travel(1)->days();
        $this->etapa($c, 'en_aduana', self::ARICA[0], self::ARICA[1], 'Puerto de Arica');
        $this->travel(6)->days();
        $this->etapa($c, 'en_transito', 9.3592, -79.9014, 'Colón, Panamá');
        $v = $this->viaje($c);
        $this->assertSame(['cooperativa'], $this->paso($v, 'puerto')['pruebas']);
        $this->assertSame([true, false], [$this->paso($v, 'barco')['hecho'], $this->paso($v, 'barco')['exacta']]);
        $this->assertSame(['en_mar', 'Colón, Panamá'], [$v['situacion']['clave'], $v['situacion']['lugar']]);

        // El comprador lo recibe: Hamburgo se da por hecho y la entrega la comprobo el
        $this->travel(20)->days();
        $this->actingAs($this->anna, 'sanctum')->putJson("/api/comprador/compras/{$c->id}/recibido", ['llegada' => 'bien'])->assertStatus(200);
        $v = $this->viaje($c);
        $this->assertTrue($v['entregado']);
        $this->assertSame([true, [], false], [$this->paso($v, 'destino')['hecho'], $this->paso($v, 'destino')['pruebas'], $this->paso($v, 'destino')['exacta']]);
        $this->assertSame(['comprador'], $this->paso($v, 'entregado')['pruebas']);
        $this->assertSame([true], array_values(array_unique(array_column($v['pasos'], 'hecho'))));
    }

    public function test_dice_cuantos_dias_va_atrasado_y_desde_cuando_no_hay_noticias(): void
    {
        $c = $this->vender(self::BUENOS_AIRES);
        $this->etapa($c, 'en_transito', -16.50, -68.15, 'El Alto');
        $v = $this->viaje($c);
        $this->assertSame([0, null], [$v['atraso_dias'], $v['sin_noticias']]);

        // Tres dias despues el camion recien esta en Oruro
        $this->travel(3)->days();
        $this->etapa($c, 'en_transito', -17.97, -67.11, 'Oruro');
        $v = $this->viaje($c);
        $this->assertSame(2, $v['atraso_dias']);
        $this->assertNull($v['sin_noticias']);
        $this->publico($c)->assertJsonPath('viaje.atraso_dias', 2);

        // Nadie carga nada mas: sin noticias, y la llegada calculada no se corre sola
        $antes = $this->actingAs($this->anna, 'sanctum')->getJson("/api/comprador/compras/{$c->id}/seguimiento")->json('estimacion.llegada_estimada');
        $this->travel(2)->days();
        $r = $this->actingAs($this->anna, 'sanctum')->getJson("/api/comprador/compras/{$c->id}/seguimiento");
        $this->assertSame($antes, $r->json('estimacion.llegada_estimada'));
        $this->assertStringStartsWith('2027-01-08', $r->json('viaje.sin_noticias.desde'));

        // Pasado el dia en que debia llegar, el atraso crece hasta que alguien confirme
        $this->travel(20)->days();
        $r = $this->actingAs($this->anna, 'sanctum')->getJson("/api/comprador/compras/{$c->id}/seguimiento")->assertJsonPath('estimacion.vencida', true);
        $this->assertGreaterThan(10, $r->json('viaje.atraso_dias'));
    }

    // ---------- Avisos del GPS en la campana ----------

    public function test_la_campana_avisa_sin_senal_parado_fuera_de_ruta_y_en_el_puerto(): void
    {
        $this->conCarretera();
        $c = $this->vender(self::HAMBURGO);
        $this->choferAcepta($c);
        $tipos = fn () => $this->campana($this->admin)->pluck('tipo')->filter(fn ($t) => str_starts_with($t, 'camion_'))->values()->all();

        // Avanzando bien: ningun aviso
        $this->gps($c, -16.50, -68.15, now()->subHours(3));
        $this->gps($c, -17.23, -67.60, now()->subMinutes(5));
        $this->assertSame([], $tipos());

        // Tres horas y media en el mismo lugar, con señal
        foreach ([180, 120, 60, 5] as $faltan) {
            $this->gps($c, -17.2301, -67.6001, now()->addMinutes(210 - $faltan));
        }
        $this->travel(210)->minutes();
        $aviso = $this->campana($this->admin)->firstWhere('tipo', 'camion_parado');
        $this->assertStringStartsWith('El camión está parado hace 3 horas', $aviso['titulo']);
        $this->assertSame("/administrador/exportacion?ver={$c->id}", $aviso['ruta']);

        // Sin señal: ese aviso reemplaza al de parado
        $this->travel(150)->minutes();
        $this->assertSame(['camion_sin_senal'], $tipos());
        $this->assertSame('El camión lleva 2 horas sin señal', $this->campana($this->admin)->firstWhere('tipo', 'camion_sin_senal')['titulo']);

        // A mas de 15 km del camino calculado (Cochabamba)
        $this->gps($c, -17.39, -66.16, now()->subMinute());
        $this->assertSame(['camion_fuera_de_ruta'], $tipos());

        // Llego al puerto: se entera tambien el comprador, en su idioma
        $this->gps($c, -18.475, -70.318, now());
        $this->assertSame(['camion_llego_puerto'], $tipos());
        $this->assertSame('El camión llegó al Puerto de Arica', $this->campana($this->admin)->firstWhere('tipo', 'camion_llego_puerto')['titulo']);
        $this->anna->comprador->update(['idioma' => 'en']);
        $this->assertSame('Your coffee reached the port', $this->campana($this->anna->fresh())->firstWhere('tipo', 'viaje_llego_puerto')['titulo']);
        $this->assertSame([], $this->campana($this->comprador('Otro'))->all());

        // La cooperativa lo registra: el aviso se va solo
        $this->etapa($c, 'en_aduana', self::ARICA[0], self::ARICA[1], 'Puerto de Arica');
        $this->assertSame([], $tipos());
    }

    // ---------- Permiso del chofer y cuanto se guarda el GPS ----------

    public function test_el_gps_solo_se_guarda_durante_el_viaje_y_con_permiso(): void
    {
        $c = $this->vender(self::HAMBURGO);
        $token = $this->choferAcepta($c);
        $this->assertNotNull($c->exportacion()->first()->chofer_acepto_el);
        $this->assertSame(1, Auditoria::where('accion', 'chofer_acepto')->count());
        $punto = fn (float $lat, float $lng, int $min) => ['lat' => $lat, 'lng' => $lng, 'registrado_en' => now()->subMinutes($min)->toIso8601String()];

        // Llega al puerto y se vuelve sin apagar el celular: la vuelta no se guarda
        $this->postJson("/api/chofer/{$token}/posiciones", ['posiciones' => [
            $punto(-18.30, -69.60, 300), $punto(-18.474, -70.319, 200), $punto(-18.30, -69.60, 60), $punto(-17.9, -67.2, 5),
        ]])->assertStatus(201)->assertJson(['guardadas' => 2, 'termino' => true]);
        $this->assertSame(2, PosicionEnvio::count());

        // Cuando la cooperativa carga el puerto, el viaje del chofer termino
        $this->etapa($c, 'en_aduana', self::ARICA[0], self::ARICA[1], 'Puerto de Arica');
        $this->postJson("/api/chofer/{$token}/posiciones", ['posiciones' => [$punto(-18.4, -70.2, 1)]])->assertStatus(409)->assertJsonPath('termino', true);
        $this->getJson("/api/chofer/{$token}")->assertJsonPath('termino', true);

        // Un enlace nuevo (otro chofer) vuelve a pedir permiso
        $otro = $this->actingAs($this->admin, 'sanctum')->postJson("/api/administrador/lotes/{$c->id}/enlace-chofer")->json('token');
        $this->getJson("/api/chofer/{$otro}")->assertJsonPath('acepto_el', null);
    }

    public function test_el_gps_se_borra_30_dias_despues_de_entregar_y_los_pasos_quedan(): void
    {
        $c = $this->vender(self::BUENOS_AIRES);
        $this->choferAcepta($c);
        $this->gps($c, -16.50, -68.15, now());
        $this->travel(4)->days();
        $this->etapa($c, 'entregado', null, null, 'Buenos Aires');
        $antes = $this->paso($this->viaje($c), 'parcela');
        $this->assertSame(['gps'], $antes['pruebas']);

        $this->travel(29)->days();
        $this->assertSame(0, VigilanteViaje::borrarGpsViejo(app(PasosViaje::class), true));
        $this->travel(2)->days();
        $this->artisan('envios:calcular-rutas')->assertSuccessful();
        $this->assertSame(0, PosicionEnvio::count());
        // La fecha en que salio (que era del GPS) y el camino siguen
        $this->assertSame($antes['fecha_real'], $this->paso($this->viaje($c), 'parcela')['fecha_real']);
        $this->assertNotNull($c->envios()->first()->distancia_km);
    }

    // ---------- Datos de la carga ----------

    public function test_los_datos_de_la_carga_se_completan_despues_y_no_salen_en_el_qr(): void
    {
        $c = $this->vender(self::HAMBURGO + ['sacos' => 10]);
        $x = $c->exportacion()->first();
        $this->assertSame([500.0, 10], [$x->kg, $x->sacos]); // los kg salen del inventario

        $url = "/api/administrador/lotes/{$c->id}/carga";
        $datos = ['kg' => 480, 'sacos' => 10, 'chofer_nombre' => ' Juan  Mamani ', 'placa' => '2345-abc', 'transportista' => 'Transportes Andes', 'precinto' => 'bo 778', 'numero_guia' => 'MSCU1234567'];
        $this->actingAs($this->anna, 'sanctum')->putJson($url, $datos)->assertStatus(403);
        $this->actingAs($this->admin, 'sanctum')->putJson($url, ['sacos' => 0])->assertStatus(422)->assertJsonPath('message', 'Tiene que ir al menos 1 saco.');
        $this->actingAs($this->admin, 'sanctum')->putJson($url, $datos)->assertStatus(200)
            ->assertJsonPath('exportacion.placa', '2345-ABC')->assertJsonPath('exportacion.chofer_nombre', 'Juan Mamani')->assertJsonMissingPath('exportacion.plan');
        $cambios = Auditoria::where('accion', 'datos_carga')->sole()->datos['cambios'];
        $this->assertContains(['campo' => 'Kilos que se mandan', 'antes' => '500 kg', 'despues' => '480 kg'], $cambios);
        $this->assertNotContains('Sacos', array_column($cambios, 'campo'));

        // El comprador lo ve; la pagina publica no
        $this->actingAs($this->anna, 'sanctum')->getJson('/api/comprador/compras')->assertJsonPath('0.exportacion.precinto', 'BO 778')->assertJsonPath('0.exportacion.chofer_nombre', 'Juan Mamani');
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/trazabilidad/{$c->codigo_trazabilidad}")->assertDontSee('Mamani')->assertDontSee('2345-ABC')->assertDontSee('BO 778')->assertDontSee('Transportes Andes');
        foreach (['chofer_nombre', 'placa', 'transportista', 'precinto'] as $campo) {
            $this->assertArrayHasKey($campo, DatosDeCarga::CAMPOS);
            $this->assertContains($campo, Exportacion::PRIVADOS);
        }
    }

    public function test_si_faltan_sacos_o_el_precinto_llego_roto_la_cooperativa_se_entera(): void
    {
        $c = $this->vender(self::BUENOS_AIRES + ['sacos' => 10, 'precinto' => 'BO-778']);
        $recibir = fn (array $d) => $this->actingAs($this->anna, 'sanctum')->putJson("/api/comprador/compras/{$c->id}/recibido", $d + ['llegada' => 'bien']);

        $recibir(['sacos_recibidos' => 9.5])->assertStatus(422);
        $recibir(['sacos_recibidos' => 9, 'precinto_llegada' => 'mal'])->assertStatus(200)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'no coincide'));
        $aviso = $this->campana($this->admin)->firstWhere('tipo', 'entrega_no_coincide');
        $this->assertStringContainsString('salieron 10 sacos y le llegaron 9 y el precinto llegó roto o con otro número (salió con el BO-778)', $aviso['texto']);
        $this->assertNull($this->campana($this->admin)->firstWhere('tipo', 'entrega_confirmada'));

        // Ya recibido, la cooperativa no puede cambiar cuantos sacos mando
        $this->actingAs($this->admin, 'sanctum')->putJson("/api/administrador/lotes/{$c->id}/carga", ['sacos' => 9])->assertStatus(422);

        // El comprador conto mal: lo corrige y el aviso cambia
        $recibir(['sacos_recibidos' => 10, 'precinto_llegada' => 'ok'])->assertStatus(200);
        $this->assertNull($this->campana($this->admin)->firstWhere('tipo', 'entrega_no_coincide'));
        $this->assertNotNull($this->campana($this->admin)->firstWhere('tipo', 'entrega_confirmada'));

        // "Me equivoque": se borra todo lo que habia dicho
        $this->actingAs($this->anna, 'sanctum')->deleteJson("/api/comprador/compras/{$c->id}/recibido")->assertStatus(200);
        $this->assertSame([null, null], array_values($c->exportacion()->first()->only(['sacos_recibidos', 'precinto_llegada'])));
    }
}
