<?php

namespace Tests\Feature;

use App\Mail\AvisoComprador;
use App\Models\Auditoria;
use App\Models\Comprador;
use App\Models\Cosecha;
use App\Models\Envio;
use App\Models\FotoEntrega;
use App\Models\Parcela;
use App\Models\PosicionEnvio;
use App\Models\Productor;
use App\Models\Reclamo;
use App\Models\User;
use App\Support\CafeDeEjemplo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * "Ya me llego" del comprador: el envio pasa solo a Entregado, la cooperativa
 * se entera, y las fotos de los sacos quedan como prueba (sin salir en el QR).
 */
class EntregaConfirmadaTest extends TestCase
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

    private User $admin;

    private User $anna;

    private User $productor;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('public');
        $this->admin = User::factory()->administrador()->create();
        $this->anna = $this->comprador('Rösterei Nord');
    }

    private function comprador(string $empresa): User
    {
        $u = User::factory()->create(['rol' => 'comprador']);
        Comprador::create(['usuario_id' => $u->id, 'empresa' => $empresa, 'pais' => 'Alemania']);

        return $u->fresh();
    }

    private function vender(array $destino): Cosecha
    {
        $this->productor = User::factory()->create();
        $p = Productor::create(['usuario_id' => $this->productor->id, 'nombre_completo' => $this->productor->nombre]);
        $parcela = Parcela::create(['productor_id' => $p->id, 'nombre_parcela' => 'Santa Rosa', 'tamano_terreno' => 2, 'ubicacion' => '-15.8370, -67.5660']);
        $c = Cosecha::create(['parcela_id' => $parcela->id, 'fecha' => now()->toDateString(), 'cantidad' => 500, 'variedad_cafe' => 'Caturra']);
        $verificador = User::factory()->verificador()->create();
        $this->actingAs($this->productor, 'sanctum')->postJson("/api/cosechas/{$c->id}/solicitar-verificacion")->assertStatus(201);
        $this->actingAs($verificador, 'sanctum')->putJson("/api/verificador/solicitudes/{$c->verificacion()->first()->id}", ['estado' => 'verificado'])->assertStatus(200);
        $this->actingAs($this->admin, 'sanctum')->putJson("/api/administrador/lotes/{$c->id}/autorizar-exportacion", $destino + ['comprador_id' => $this->anna->comprador->id])->assertStatus(200);

        return $c;
    }

    private function recibir(Cosecha $c, array $datos = [], ?User $quien = null)
    {
        return $this->actingAs($quien ?? $this->anna, 'sanctum')->putJson("/api/comprador/compras/{$c->id}/recibido", $datos + ['llegada' => 'bien']);
    }

    private function etapa(Cosecha $c, string $estado, float $lat, float $lng, array $extra = [])
    {
        return $this->actingAs($this->admin, 'sanctum')->postJson("/api/administrador/lotes/{$c->id}/envio",
            $extra + ['estado' => $estado, 'fecha' => now()->toDateString(), 'lugar' => 'X', 'lat' => $lat, 'lng' => $lng]);
    }

    private function hoy(int $dias = 0): string
    {
        return now(config('app.zona_local'))->addDays($dias)->toDateString();
    }

    private function campana(User $u): \Illuminate\Support\Collection
    {
        return collect($this->actingAs($u, 'sanctum')->getJson('/api/notificaciones')->json('items'));
    }

    public function test_al_decir_ya_me_llego_el_envio_pasa_solo_a_entregado(): void
    {
        $c = $this->vender(self::HAMBURGO);
        Mail::fake(); // olvida el aviso de la venta

        $this->recibir($c)->assertStatus(200);

        $e = Envio::where('cosecha_id', $c->id)->sole();
        $this->assertSame(['entregado', 'comprador', true, 'Hamburgo, Alemania', $this->hoy()], [$e->estado, $e->origen, $e->confirmado, $e->lugar, $e->fecha->toDateString()]);
        // Sin etapas en el medio, el viaje igual va por carretera al puerto y por mar: nunca una recta
        $this->assertSame(['camion', 'barco'], array_column($e->tramos, 'medio'));
        $this->assertNull($e->ruta);
        $this->assertEqualsWithDelta(array_sum(array_column($e->tramos, 'km')), $e->distancia_km, 0.2);

        // La cooperativa se entera por la campana y por correo; al comprador no se le avisa lo que el mismo dijo
        $aviso = $this->campana($this->admin)->firstWhere('tipo', 'entrega_confirmada');
        $this->assertSame("Rösterei Nord dice que el lote {$c->codigo_trazabilidad} le llegó bien a Hamburgo.", $aviso['texto']);
        $this->assertSame("/administrador/exportacion?ver={$c->id}", $aviso['ruta']);
        Mail::assertSent(AvisoComprador::class, 1);
        Mail::assertSent(AvisoComprador::class, fn ($m) => $m->hasTo($this->admin->email) && $m->titulo === 'El comprador confirmó la entrega');
        $this->assertNotContains('envio_entregado', $this->campana($this->anna)->pluck('tipo'));

        // En la pagina publica se ve que esta entregado y confirmado, sin decir quien compro
        $this->getJson("/api/trazabilidad/{$c->codigo_trazabilidad}")->assertJsonPath('envios.0.confirmado', true)->assertDontSee('Nord');
        $this->getJson("/api/trazabilidad/{$c->codigo_trazabilidad}/seguimiento")->assertJsonPath('estimacion.entregado', true);

        // Cambiar el puntaje no lo entrega dos veces ni vuelve a avisar
        $this->recibir($c, ['puntaje' => 88])->assertStatus(200);
        $this->assertSame(1, Envio::where('cosecha_id', $c->id)->count());
        Mail::assertSent(AvisoComprador::class, 1);
        $this->assertSame(88.0, $c->exportacion()->first()->puntaje_comprador);
    }

    public function test_si_la_cooperativa_ya_lo_marco_solo_queda_confirmado(): void
    {
        $c = $this->vender(self::HAMBURGO);
        $this->etapa($c, 'entregado', 53.5511, 9.9937, ['fecha' => $this->hoy()])->assertStatus(201)
            ->assertJsonPath('envio.confirmado', false)
            ->assertJsonPath('envio.tramos.0.medio', 'camion')->assertJsonPath('envio.tramos.1.medio', 'barco');

        $this->recibir($c)->assertStatus(200);
        $e = Envio::where('cosecha_id', $c->id)->sole();
        $this->assertSame(['cooperativa', true], [$e->origen, $e->confirmado]);

        // Si se equivoco, sigue entregado (lo dijo la cooperativa) pero sin confirmar
        $this->actingAs($this->anna, 'sanctum')->deleteJson("/api/comprador/compras/{$c->id}/recibido")->assertStatus(200);
        $this->assertFalse($e->fresh()->confirmado);
    }

    public function test_entregado_a_mano_sin_marcar_el_punto_usa_el_destino(): void
    {
        $c = $this->vender(self::HAMBURGO);
        $datos = ['estado' => 'entregado', 'fecha' => $this->hoy(), 'medio' => 'camion'];
        $r = $this->actingAs($this->admin, 'sanctum')->postJson("/api/administrador/lotes/{$c->id}/envio", $datos)->assertStatus(201);
        $r->assertJsonPath('envio.lugar', 'Hamburgo, Alemania')->assertJsonPath('envio.lat', 53.5511);
        // No cruza el mar en camion aunque el formulario diga "por carretera"
        $this->assertSame(['camion', 'barco'], array_column($r->json('envio.tramos'), 'medio'));

        // Un punto o un lugar escritos a mano se respetan
        $otro = $this->vender(self::BUENOS_AIRES);
        $this->actingAs($this->admin, 'sanctum')->postJson("/api/administrador/lotes/{$otro->id}/envio", ['lugar' => 'Depósito Sur'] + $datos)
            ->assertStatus(201)->assertJsonPath('envio.lugar', 'Depósito Sur')->assertJsonPath('envio.medio', 'camion')->assertJsonPath('envio.tramos', null);
    }

    public function test_el_dia_de_la_entrega_se_puede_elegir_pero_tiene_que_tener_sentido(): void
    {
        $c = $this->vender(self::HAMBURGO);
        $this->recibir($c, ['fecha' => $this->hoy(3)])->assertStatus(422)->assertJsonPath('message', 'El día en que llegó no puede ser futuro.');
        $this->recibir($c, ['fecha' => $this->hoy(-30)])->assertStatus(422)->assertJsonPath('message', 'No pudo llegar antes de que se autorizara el envío.');
        $this->recibir($c, ['fecha' => 'ayer'])->assertStatus(422);
        $this->assertSame(0, Envio::count());
        $this->withHeader('X-Idioma', 'en');
        $this->recibir($c, ['fecha' => $this->hoy(3)])->assertJsonPath('message', 'The arrival day cannot be in the future.');

        // Con etapas de fecha posterior (viaje simulado), la entrega queda al final y no en el medio
        $this->etapa($c, 'en_transito', -18.4738, -70.3195, ['fecha' => $this->hoy(20)])->assertStatus(201);
        $this->recibir($c, ['fecha' => $this->hoy()])->assertStatus(200);
        $envios = $this->actingAs($this->anna, 'sanctum')->getJson('/api/comprador/compras')->json('0.envios');
        $this->assertSame(['en_transito', 'entregado'], array_column($envios, 'estado'));
        $this->assertSame($this->hoy(20), substr($envios[1]['fecha'], 0, 10));
        // Desde el puerto, lo que faltaba era solo el mar
        $this->assertSame('barco', $envios[1]['medio']);
        $this->assertNull($envios[1]['tramos']);
    }

    public function test_si_se_equivoco_puede_deshacerlo_por_dos_dias(): void
    {
        $c = $this->vender(self::HAMBURGO);
        $deshacer = fn () => $this->actingAs($this->anna, 'sanctum')->deleteJson("/api/comprador/compras/{$c->id}/recibido");
        $deshacer()->assertStatus(422);

        $this->recibir($c, ['puntaje' => 80])->assertStatus(200);
        $this->subir("/api/comprador/compras/{$c->id}/fotos")->assertStatus(201);
        $archivo = FotoEntrega::sole()->archivo;

        $otro = $this->comprador('Otro');
        $this->actingAs($otro, 'sanctum')->deleteJson("/api/comprador/compras/{$c->id}/recibido")->assertStatus(404);
        $deshacer()->assertStatus(200);
        $this->assertSame([0, 0], [Envio::count(), FotoEntrega::count()]);
        Storage::disk('public')->assertMissing($archivo);
        $this->assertDatabaseHas('exportacion', ['cosecha_id' => $c->id, 'recibido_el' => null, 'llegada' => null, 'puntaje_comprador' => null]);
        $this->assertSame(1, Auditoria::where('accion', 'deshacer_recibido')->count());
        // y la cooperativa puede seguir cargando el viaje
        $this->etapa($c, 'en_transito', -16.5, -68.15)->assertStatus(201);

        $this->recibir($c)->assertStatus(200);
        $this->travel(3)->days();
        $deshacer()->assertStatus(422);
        $this->assertNotNull($c->exportacion()->first()->recibido_el);
    }

    public function test_con_problemas_deja_un_solo_reclamo_aunque_cambie_el_puntaje(): void
    {
        $c = $this->vender(self::HAMBURGO);
        $mal = ['llegada' => 'con_problemas', 'comentario' => 'Un saco mojado.'];
        $this->recibir($c, $mal)->assertStatus(200);
        $this->recibir($c, $mal + ['puntaje' => 81])->assertStatus(200);
        $this->assertSame(1, Reclamo::count());
        $this->recibir($c, ['comentario' => 'Fueron dos sacos.'] + $mal)->assertStatus(200);
        $this->assertSame(2, Reclamo::count());

        $tipos = $this->campana($this->admin)->pluck('tipo');
        $this->assertContains('reclamo_pendiente', $tipos);
        $this->assertNotContains('entrega_confirmada', $tipos);
        $this->assertTrue(Envio::sole()->confirmado);
    }

    private function subir(string $ruta, ?UploadedFile $foto = null)
    {
        return $this->post($ruta, ['foto' => $foto ?? UploadedFile::fake()->image('sacos.jpg', 800, 600)], ['Accept' => 'application/json']);
    }

    public function test_las_fotos_las_ve_solo_quien_corresponde(): void
    {
        $c = $this->vender(self::HAMBURGO);
        $otro = $this->comprador('Otro');
        $ruta = "/api/comprador/compras/{$c->id}/fotos";

        $this->actingAs($this->anna, 'sanctum');
        $this->subir($ruta)->assertStatus(422)->assertJsonPath('message', 'Primero dinos que ya te llegó.');
        $this->recibir($c)->assertStatus(200);
        $foto = $this->subir($ruta)->assertStatus(201)->assertJsonMissingPath('archivo')->json('id');
        $this->actingAs($otro, 'sanctum');
        $this->subir($ruta)->assertStatus(404);

        $this->actingAs($this->admin, 'sanctum');
        $cooperativa = $this->subir("/api/administrador/lotes/{$c->id}/fotos-entrega")->assertStatus(201)->json('id');

        // El comprador ve todas las de su compra; otro comprador, ninguna
        $this->actingAs($this->anna, 'sanctum')->get("/api/comprador/fotos-entrega/{$cooperativa}")->assertStatus(200)->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertCount(2, $this->getJson('/api/comprador/compras')->json('0.fotos_entrega'));
        $this->actingAs($otro, 'sanctum')->getJson("/api/comprador/fotos-entrega/{$foto}")->assertStatus(404);
        $this->getJson("/api/administrador/fotos-entrega/{$foto}")->assertStatus(403);

        // El productor ve las del comprador en su lote; otro productor no
        $this->actingAs($this->productor, 'sanctum')->get("/api/productor/fotos-entrega/{$foto}")->assertStatus(200);
        $this->getJson("/api/productor/fotos-entrega/{$cooperativa}")->assertStatus(404);
        $this->assertSame([$foto], array_column($this->getJson('/api/productor/compradores')->json('0.exportado.fotos'), 'id'));
        $this->actingAs(User::factory()->create(), 'sanctum')->getJson("/api/productor/fotos-entrega/{$foto}")->assertStatus(404);

        // La pagina publica no las nombra
        $this->app['auth']->forgetGuards();
        $this->assertStringNotContainsString('fotos_entrega', $this->getJson("/api/trazabilidad/{$c->codigo_trazabilidad}")->getContent());
        $this->getJson("/api/comprador/fotos-entrega/{$foto}")->assertStatus(401);

        // La cooperativa no puede borrar la prueba del comprador, ni el comprador la de ella
        $this->actingAs($this->admin, 'sanctum')->deleteJson("/api/administrador/fotos-entrega/{$foto}")->assertStatus(404);
        $this->actingAs($this->anna, 'sanctum')->deleteJson("/api/comprador/fotos-entrega/{$cooperativa}")->assertStatus(404);
        $archivo = FotoEntrega::find($foto)->archivo;
        $this->deleteJson("/api/comprador/fotos-entrega/{$foto}")->assertStatus(200);
        Storage::disk('public')->assertMissing($archivo);
        $this->actingAs($this->admin, 'sanctum')->deleteJson("/api/administrador/fotos-entrega/{$cooperativa}")->assertStatus(200);
    }

    public function test_solo_acepta_fotos_de_verdad_y_hasta_cuatro(): void
    {
        $c = $this->vender(self::HAMBURGO);
        $ruta = "/api/administrador/lotes/{$c->id}/fotos-entrega";
        $this->actingAs($this->admin, 'sanctum');

        $this->subir($ruta, UploadedFile::fake()->create('virus.exe', 10))->assertStatus(422);
        $this->subir($ruta, UploadedFile::fake()->create('factura.pdf', 10, 'application/pdf'))->assertStatus(422);
        // Un programa con nombre de foto
        $this->subir($ruta, UploadedFile::fake()->createWithContent('foto.jpg', '<?php echo 1;'))->assertStatus(422);
        $this->subir($ruta, UploadedFile::fake()->image('grande.jpg', 600, 600)->size(6000))->assertStatus(422)->assertJsonPath('message', 'La foto pesa más de 5 MB.');
        $this->postJson($ruta)->assertStatus(422)->assertJsonPath('message', 'Elige una foto.');
        $this->assertSame(0, FotoEntrega::count());

        foreach (['a.jpg', 'b.png', 'c.webp', 'd.jpg'] as $nombre) {
            $this->subir($ruta, UploadedFile::fake()->image($nombre, 300, 300))->assertStatus(201);
        }
        $this->subir($ruta)->assertStatus(422)->assertJsonPath('message', 'Ya hay 4 fotos: es el máximo.');

        // Al borrar el lote no quedan archivos sueltos
        $c->delete();
        $this->assertSame([], Storage::disk('public')->allFiles('documentos_privados/entregas'));
    }

    public function test_el_chofer_manda_la_foto_con_su_enlace_y_la_cooperativa_se_entera(): void
    {
        $c = $this->vender(self::BUENOS_AIRES);
        $token = $this->actingAs($this->admin, 'sanctum')->postJson("/api/administrador/lotes/{$c->id}/enlace-chofer")->json('token');
        $this->app['auth']->forgetGuards();

        $this->subir('/api/chofer/' . str_repeat('x', 40) . '/fotos')->assertStatus(404);
        $this->subir("/api/chofer/{$token}/fotos")->assertStatus(201)->assertJsonPath('subida_por', 'chofer');
        $this->getJson("/api/chofer/{$token}")->assertJsonPath('fotos', 1);

        // No lo entrega solo: avisa para que alguien lo confirme
        $this->assertSame(0, Envio::count());
        $this->assertContains('foto_chofer', $this->campana($this->admin)->pluck('tipo'));
        $this->recibir($c)->assertStatus(200);
        $this->assertNotContains('foto_chofer', $this->campana($this->admin)->pluck('tipo'));
    }

    public function test_el_gps_de_la_vuelta_del_chofer_no_entra_en_el_viaje(): void
    {
        $c = $this->vender(self::HAMBURGO);
        $punto = fn (float $lat, float $lng, int $hace) => PosicionEnvio::insert(['cosecha_id' => $c->id, 'lat' => $lat, 'lng' => $lng, 'registrado_en' => now()->subHours($hace), 'created_at' => now()]);
        $punto(-16.5, -68.15, 30);
        $punto(-17.9, -69.0, 26);
        $punto(-18.47, -70.31, 20); // llego al puerto de Arica
        $punto(-17.9, -69.0, 10);   // y se volvio a La Paz sin apagar el celular
        $punto(-16.5, -68.15, 5);

        $this->recibir($c)->assertStatus(200);
        $tramos = Envio::sole()->tramos;
        $this->assertSame([['camion', 'gps'], ['barco', 'maritima']], array_map(fn ($t) => [$t['medio'], $t['fuente']], $tramos));
        $this->assertEqualsWithDelta(-18.47, end($tramos[0]['geometria'])[0], 0.01);
    }

    public function test_quitar_el_cafe_de_ejemplo_borra_tambien_sus_fotos(): void
    {
        CafeDeEjemplo::cargar();
        $lote = Cosecha::where('codigo_trazabilidad', 'EJEMPLO-01')->sole();
        $this->actingAs($this->admin, 'sanctum')->putJson("/api/administrador/lotes/{$lote->id}/autorizar-exportacion", self::HAMBURGO + ['comprador' => 'Prueba'])->assertStatus(200);
        $this->subir("/api/administrador/lotes/{$lote->id}/fotos-entrega")->assertStatus(201);

        CafeDeEjemplo::quitar();
        $this->assertSame(0, FotoEntrega::count());
        $this->assertSame([], Storage::disk('public')->allFiles('documentos_privados/entregas'));
    }
}
