<?php

namespace Tests\Feature;

use App\Mail\AvisoComprador;
use App\Models\AvisoCafeLote;
use App\Models\Comprador;
use App\Models\ControlCalidad;
use App\Models\Cosecha;
use App\Models\Parcela;
use App\Models\PedidoCompra;
use App\Models\Productor;
use App\Models\Reclamo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Lo que le faltaba al comprador: la oferta con precio que puede aceptar,
 * pedir una muestra, decir como le llego el cafe, reclamar desde su cuenta,
 * bajar la ubicacion de la parcela (EUDR), avisos de cafe nuevo, el idioma
 * ingles y los correos. Y el productor ve el interes por su cafe.
 */
class CompradorOfertasTest extends TestCase
{
    use RefreshDatabase;

    private const DESTINO = [
        'pais_destino' => 'Alemania', 'ciudad_destino' => 'Hamburgo', 'medio_transporte' => 'barco',
        'lat_destino' => 53.5511, 'lng_destino' => 9.9937,
    ];

    private function lote(array $parcela = [], array $cosecha = [], bool $verificado = true): Cosecha
    {
        $usuario = User::factory()->create();
        $productor = Productor::create([
            'usuario_id' => $usuario->id, 'nombre_completo' => 'Juana Quispe',
            'ci' => '7654321 LP', 'telefono' => '22223333', 'direccion' => 'Calle Secreta 9',
        ]);
        $p = Parcela::create($parcela + ['productor_id' => $productor->id, 'nombre_parcela' => 'Santa Rosa', 'tamano_terreno' => 2,
            'ubicacion' => '-16.40, -67.52', 'departamento' => 'La Paz', 'municipio' => 'Caranavi', 'altitud_msnm' => 1600]);
        $lote = Cosecha::create($cosecha + ['parcela_id' => $p->id, 'fecha' => now()->subDays(30)->toDateString(), 'cantidad' => 920, 'variedad_cafe' => 'Geisha']);
        if ($verificado) {
            $lote->verificacion()->create(['estado' => 'verificado', 'fecha_solicitud' => now(), 'fecha_resolucion' => now()]);
        }

        return $lote;
    }

    private function comprador(array $datos = []): User
    {
        $usuario = User::factory()->comprador()->create();
        Comprador::create(['usuario_id' => $usuario->id, 'empresa' => 'Rösterei Nord', 'pais' => 'Alemania'] + $datos);

        return $usuario;
    }

    private function enviadoA(string $email, string $titulo): void
    {
        Mail::assertSent(AvisoComprador::class, fn (AvisoComprador $m) => $m->hasTo($email) && $m->titulo === $titulo);
    }

    private function exportarA(Cosecha $lote, User $comprador, User $admin): void
    {
        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/lotes/{$lote->id}/autorizar-exportacion", self::DESTINO + [
            'comprador_id' => $comprador->comprador->id,
        ])->assertStatus(200);
    }

    public function test_la_cooperativa_manda_una_oferta_con_precio_y_el_comprador_la_acepta(): void
    {
        Mail::fake();
        $lote = $this->lote();
        $anna = $this->comprador();
        $otro = $this->comprador(['empresa' => 'Café Tokio', 'pais' => 'Japón']);
        $admin = User::factory()->administrador()->create();

        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/pedidos', ['codigo' => $lote->codigo_trazabilidad, 'cantidad_qq' => 10])->assertStatus(201);
        $this->actingAs($otro, 'sanctum')->postJson('/api/comprador/pedidos', ['codigo' => $lote->codigo_trazabilidad])->assertStatus(201);
        $id = PedidoCompra::where('comprador_id', $anna->comprador->id)->value('id');

        // Sin precio no hay oferta
        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/pedidos/{$id}/responder", ['accion' => 'ofertar'])
            ->assertStatus(422)->assertJsonPath('message', 'Escribe el precio de la oferta.');
        // No puede vencer antes de hoy
        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/pedidos/{$id}/responder", [
            'accion' => 'ofertar', 'precio' => 230, 'oferta_valida_hasta' => now()->subDays(2)->toDateString(),
        ])->assertStatus(422);

        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/pedidos/{$id}/responder", [
            'accion' => 'ofertar', 'precio' => 230, 'moneda' => 'USD', 'unidad_precio' => 'qq', 'entrega' => 'FOB', 'lugar_entrega' => 'Arica',
            'fecha_embarque' => now()->addMonth()->toDateString(), 'oferta_valida_hasta' => now()->addWeek()->toDateString(),
            'respuesta' => 'Incluye los sacos de yute.',
        ])->assertStatus(200)->assertJsonPath('pedido.estado', 'ofertado');
        $this->enviadoA($anna->email, 'Tienes una oferta por tu café');

        $mio = $this->actingAs($anna, 'sanctum')->getJson('/api/comprador/pedidos')->json('0');
        $this->assertSame('ofertado', $mio['estado']);
        $this->assertEquals(230, $mio['oferta']['precio']);
        $this->assertSame('FOB', $mio['oferta']['entrega']);
        $this->assertEquals(10, $mio['oferta']['cantidad_qq']); // si no la cambia, la que pidio
        $this->assertFalse($mio['oferta']['vencida']);
        $campana = collect($this->actingAs($anna, 'sanctum')->getJson('/api/notificaciones')->json('items'));
        $this->assertContains('pedido_ofertado', $campana->pluck('tipo'));
        $this->assertStringContainsString('USD 230 por quintal (46 kg), FOB Arica', $campana->firstWhere('tipo', 'pedido_ofertado')['texto']);

        // Otro comprador no puede aceptar la oferta de Anna
        $this->actingAs($otro, 'sanctum')->putJson("/api/comprador/pedidos/{$id}/aceptar")->assertStatus(404);

        $this->actingAs($anna, 'sanctum')->putJson("/api/comprador/pedidos/{$id}/aceptar")->assertStatus(200)->assertJsonPath('pedido.estado', 'aceptado');
        $this->actingAs($anna, 'sanctum')->putJson("/api/comprador/pedidos/{$id}/aceptar")->assertStatus(422);
        $this->enviadoA($admin->email, 'Un comprador aceptó tu oferta');

        // El administrador lo ve en la campana y en la lista para exportar
        $this->assertContains('oferta_aceptada', collect($this->actingAs($admin, 'sanctum')->getJson('/api/notificaciones')->json('items'))->pluck('tipo'));
        $lotes = $this->actingAs($admin, 'sanctum')->getJson('/api/administrador/lotes-para-exportar')->json();
        $this->assertSame(1, $lotes[0]['ofertas_aceptadas']);
        $this->assertSame(2, $lotes[0]['pedidos_abiertos']);

        // Se lo vende: el pedido de Anna queda vendido y al otro le avisa
        $this->exportarA($lote, $anna, $admin);
        $this->assertSame('vendido', PedidoCompra::find($id)->estado);
        $this->enviadoA($anna->email, '¡El café es tuyo!');
        $this->enviadoA($otro->email, 'Ese lote ya se vendió');
    }

    public function test_la_oferta_vencida_no_se_acepta_y_el_comprador_puede_decir_que_no(): void
    {
        $lote = $this->lote();
        $anna = $this->comprador();
        $admin = User::factory()->administrador()->create();

        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/pedidos', ['codigo' => $lote->codigo_trazabilidad])->assertStatus(201);
        $pedido = PedidoCompra::first();
        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/pedidos/{$pedido->id}/responder", ['accion' => 'ofertar', 'precio' => 5.2, 'unidad_precio' => 'kg'])
            ->assertStatus(200);

        $pedido->update(['oferta_valida_hasta' => now()->subDays(3)->toDateString()]);
        $this->actingAs($anna, 'sanctum')->putJson("/api/comprador/pedidos/{$pedido->id}/aceptar")->assertStatus(422);
        $this->assertTrue($this->actingAs($anna, 'sanctum')->getJson('/api/comprador/pedidos')->json('0.oferta.vencida'));

        // "No me conviene": se cierra con su motivo
        $this->actingAs($anna, 'sanctum')->putJson("/api/comprador/pedidos/{$pedido->id}/cancelar", ['motivo' => 'Muy caro para nosotros'])->assertStatus(200);
        $this->assertDatabaseHas('pedido_compra', ['id' => $pedido->id, 'estado' => 'cancelado', 'motivo_comprador' => 'Muy caro para nosotros']);
    }

    public function test_el_comprador_pide_una_muestra_y_anota_su_puntaje(): void
    {
        Mail::fake();
        $lote = $this->lote();
        $anna = $this->comprador();
        $admin = User::factory()->administrador()->create();

        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/pedidos', ['codigo' => $lote->codigo_trazabilidad, 'tipo' => 'muestra'])
            ->assertStatus(422)->assertJsonPath('message', 'Escribe a dónde te mandamos la muestra.');
        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/pedidos', [
            'codigo' => $lote->codigo_trazabilidad, 'tipo' => 'muestra', 'direccion_envio' => 'Speicherstadt 12, 20457 Hamburgo',
        ])->assertStatus(201)->assertJsonPath('pedido.tipo', 'muestra');
        // Dos muestras del mismo lote no, pero si puede pedir comprarlo
        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/pedidos', ['codigo' => $lote->codigo_trazabilidad, 'tipo' => 'muestra', 'direccion_envio' => 'X'])->assertStatus(422);
        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/pedidos', ['codigo' => $lote->codigo_trazabilidad])->assertStatus(201);

        $muestra = PedidoCompra::where('tipo', 'muestra')->first();
        $this->assertContains('pedido_muestra', collect($this->actingAs($admin, 'sanctum')->getJson('/api/notificaciones')->json('items'))->pluck('tipo'));

        // A una muestra no se le hace oferta; todavia no llego, no se marca como recibida
        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/pedidos/{$muestra->id}/responder", ['accion' => 'ofertar', 'precio' => 10])->assertStatus(422);
        $this->actingAs($anna, 'sanctum')->putJson("/api/comprador/pedidos/{$muestra->id}/muestra-recibida")->assertStatus(422);

        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/pedidos/{$muestra->id}/responder", ['accion' => 'enviar', 'respuesta' => 'Va por DHL, guía 123456.'])
            ->assertStatus(200)->assertJsonPath('pedido.estado', 'enviada');
        $this->enviadoA($anna->email, 'Tu muestra va en camino');
        // Ya enviada no se cancela
        $this->actingAs($anna, 'sanctum')->putJson("/api/comprador/pedidos/{$muestra->id}/cancelar")->assertStatus(422);

        $this->actingAs($anna, 'sanctum')->putJson("/api/comprador/pedidos/{$muestra->id}/muestra-recibida", ['puntaje' => 120])->assertStatus(422);
        $this->actingAs($anna, 'sanctum')->putJson("/api/comprador/pedidos/{$muestra->id}/muestra-recibida", ['puntaje' => 86.5, 'notas' => 'Floral, acidez brillante'])
            ->assertStatus(200)->assertJsonPath('pedido.estado', 'recibida');

        $todos = collect($this->actingAs($admin, 'sanctum')->getJson('/api/administrador/pedidos?estado=todos')->json());
        $this->assertEquals(86.5, $todos->firstWhere('tipo', 'muestra')['puntaje_comprador']);

        // El productor ve el interes y el puntaje, sin los datos del comprador
        $productor = User::find($lote->parcela->productor->usuario_id);
        $interes = $this->actingAs($productor, 'sanctum')->getJson('/api/productor/compradores')->assertStatus(200)->json('0');
        $this->assertSame(1, $interes['pedidos']);
        $this->assertSame(1, $interes['muestras']);
        $this->assertEquals([86.5], $interes['puntajes_muestras']);
        $this->assertSame(['Alemania'], $interes['paises']);
        $json = json_encode($this->actingAs($productor, 'sanctum')->getJson('/api/productor/compradores')->json());
        $this->assertStringNotContainsString('Rösterei', $json);
        $this->assertStringNotContainsString($anna->email, $json);
        $this->assertContains('interes_comprador', collect($this->actingAs($productor, 'sanctum')->getJson('/api/notificaciones')->json('items'))->pluck('tipo'));
        // Otro productor no ve nada
        $this->assertCount(0, $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/productor/compradores')->json());
    }

    public function test_el_comprador_dice_como_le_llego_y_reclama_desde_su_cuenta(): void
    {
        Mail::fake();
        $lote = $this->lote();
        $anna = $this->comprador();
        $otro = $this->comprador(['empresa' => 'Café Tokio']);
        $admin = User::factory()->administrador()->create();
        $this->exportarA($lote, $anna, $admin);

        $this->actingAs($otro, 'sanctum')->putJson("/api/comprador/compras/{$lote->id}/recibido", ['llegada' => 'bien'])->assertStatus(404);
        $this->actingAs($anna, 'sanctum')->putJson("/api/comprador/compras/{$lote->id}/recibido", ['llegada' => 'con_problemas'])
            ->assertStatus(422)->assertJsonPath('message', 'Cuéntanos qué problema tuvo.');
        $this->actingAs($anna, 'sanctum')->putJson("/api/comprador/compras/{$lote->id}/recibido", [
            'llegada' => 'con_problemas', 'puntaje' => 82, 'comentario' => 'Dos sacos llegaron mojados.',
        ])->assertStatus(200);
        $this->assertDatabaseHas('reclamo', ['cosecha_id' => $lote->id, 'comprador_id' => $anna->comprador->id, 'mensaje' => 'Dos sacos llegaron mojados.']);

        // Lo corrige: en realidad llego bien
        $this->actingAs($anna, 'sanctum')->putJson("/api/comprador/compras/{$lote->id}/recibido", ['llegada' => 'bien', 'puntaje' => 87])->assertStatus(200);
        $this->assertDatabaseHas('exportacion', ['cosecha_id' => $lote->id, 'llegada' => 'bien', 'puntaje_comprador' => 87]);

        // La pagina publica del QR no muestra lo que dijo el comprador
        $publico = json_encode($this->getJson("/api/trazabilidad/{$lote->codigo_trazabilidad}")->assertStatus(200)->json('exportacion'));
        $this->assertStringNotContainsString('llegada', $publico);
        $this->assertStringNotContainsString('comprador_id', $publico);

        // El productor si lo ve
        $productor = User::find($lote->parcela->productor->usuario_id);
        $interes = $this->actingAs($productor, 'sanctum')->getJson('/api/productor/compradores')->json('0');
        $this->assertSame('Hamburgo', $interes['exportado']['ciudad']);
        $this->assertEquals(87, $interes['exportado']['puntaje_comprador']);
        $this->assertContains('cafe_recibido', collect($this->actingAs($productor, 'sanctum')->getJson('/api/notificaciones')->json('items'))->pluck('tipo'));

        // Reclamo aparte y la respuesta de la cooperativa
        $this->actingAs($anna, 'sanctum')->postJson("/api/comprador/compras/{$lote->id}/reclamos", ['mensaje' => ''])->assertStatus(422);
        $this->actingAs($anna, 'sanctum')->postJson("/api/comprador/compras/{$lote->id}/reclamos", ['mensaje' => 'Falta el certificado de origen.'])->assertStatus(201);
        $this->actingAs($otro, 'sanctum')->postJson("/api/comprador/compras/{$lote->id}/reclamos", ['mensaje' => 'X'])->assertStatus(404);

        $reclamo = Reclamo::where('mensaje', 'Falta el certificado de origen.')->first();
        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/reclamos/{$reclamo->id}/atender", ['respuesta' => 'Ya lo subimos a tus documentos.'])
            ->assertStatus(200)
            // vuelve con su lote y su cuenta, para que la lista no los pierda
            ->assertJsonPath('reclamo.comprador.empresa', 'Rösterei Nord')
            ->assertJsonPath('reclamo.cosecha.codigo_trazabilidad', $lote->codigo_trazabilidad);
        $this->enviadoA($anna->email, 'La cooperativa respondió tu reclamo');
        $this->assertSame('Rösterei Nord', $this->actingAs($admin, 'sanctum')->getJson('/api/administrador/reclamos')->json('0.comprador.empresa'));

        $compra = $this->actingAs($anna, 'sanctum')->getJson('/api/comprador/compras')->json('0');
        $this->assertCount(2, $compra['reclamos']);
        $this->assertSame('Ya lo subimos a tus documentos.', collect($compra['reclamos'])->firstWhere('mensaje', 'Falta el certificado de origen.')['respuesta']);
        $this->assertContains('reclamo_respondido', collect($this->actingAs($anna, 'sanctum')->getJson('/api/notificaciones')->json('items'))->pluck('tipo'));
        // Los reclamos de otros compradores del mismo lote no se le muestran
        Reclamo::create(['cosecha_id' => $lote->id, 'mensaje' => 'Reclamo de alguien sin cuenta', 'estado' => 'pendiente', 'created_at' => now()]);
        $this->assertCount(2, $this->actingAs($anna, 'sanctum')->getJson('/api/comprador/compras')->json('0.reclamos'));
    }

    public function test_el_comprador_baja_la_ubicacion_de_la_parcela_para_la_eudr(): void
    {
        $admin = User::factory()->administrador()->create();
        $anna = $this->comprador();
        $otro = $this->comprador(['empresa' => 'Café Tokio']);

        // Con borde dibujado: poligono (GeoJSON va con longitud primero y cerrado)
        $conBorde = $this->lote(['poligono' => [[-16.40, -67.52], [-16.41, -67.52], [-16.41, -67.53]], 'deforestacion' => 'sin_deforestacion']);
        $this->exportarA($conBorde, $anna, $admin);

        $r = $this->actingAs($anna, 'sanctum')->get("/api/comprador/compras/{$conBorde->id}/parcela")->assertStatus(200);
        $this->assertStringContainsString('application/geo+json', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('.geojson', $r->headers->get('Content-Disposition'));
        $g = json_decode($r->getContent(), true);
        $this->assertSame('FeatureCollection', $g['type']);
        $f = $g['features'][0];
        $this->assertSame('Polygon', $f['geometry']['type']);
        $anillo = $f['geometry']['coordinates'][0];
        $this->assertEquals([-67.52, -16.40], $anillo[0]);
        $this->assertEquals($anillo[0], $anillo[count($anillo) - 1]);
        $this->assertSame('BO', $f['properties']['ProducerCountry']);
        $this->assertSame('Juana Quispe', $f['properties']['ProducerName']);
        $this->assertSame($conBorde->codigo_trazabilidad, $f['properties']['Lot']);
        $this->assertEquals(2, $f['properties']['Area']);
        $this->assertSame('sin_deforestacion', $f['properties']['DeforestationCheck']);
        $this->assertStringNotContainsString('7654321', $r->getContent());

        $this->actingAs($otro, 'sanctum')->get("/api/comprador/compras/{$conBorde->id}/parcela")->assertStatus(404);

        // Sin borde: el punto de la parcela
        $soloPunto = $this->lote();
        $this->exportarA($soloPunto, $anna, $admin);
        $g = json_decode($this->actingAs($anna, 'sanctum')->get("/api/comprador/compras/{$soloPunto->id}/parcela")->assertStatus(200)->getContent(), true);
        $this->assertSame(['type' => 'Point', 'coordinates' => [-67.52, -16.4]], $g['features'][0]['geometry']);

        // Sin ubicacion: no hay archivo
        $sinUbicacion = $this->lote(['ubicacion' => null]);
        $this->exportarA($sinUbicacion, $anna, $admin);
        $this->actingAs($anna, 'sanctum')->get("/api/comprador/compras/{$sinUbicacion->id}/parcela")->assertStatus(422);
    }

    public function test_avisame_cuando_haya_cafe_asi(): void
    {
        Mail::fake();
        $anna = $this->comprador();
        $kenji = $this->comprador(['empresa' => 'Café Tokio']);

        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/avisos', [])->assertStatus(422);
        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/avisos', ['departamento' => 'La Paz', 'puntaje_min' => 85])->assertStatus(201);
        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/avisos', ['puntaje_min' => 85, 'departamento' => 'La Paz'])->assertStatus(422); // repetido
        $this->actingAs($kenji, 'sanctum')->postJson('/api/comprador/avisos', ['puntaje_min' => 90])->assertStatus(201);

        // Un lote de La Paz con 87 puntos que recien se verifica
        $lote = $this->lote([], [], verificado: false);
        ControlCalidad::create(['cosecha_id' => $lote->id, 'fecha' => now()->toDateString(), 'humedad' => 11, 'puntaje_taza' => 87]);
        $v = $lote->verificacion()->create(['estado' => 'pendiente', 'fecha_solicitud' => now()]);
        $this->assertSame(0, AvisoCafeLote::count());
        $v->update(['estado' => 'verificado', 'fecha_resolucion' => now()]);

        // A Anna le coincide; a Kenji (90 o mas) no
        $this->assertSame(1, AvisoCafeLote::count());
        $this->enviadoA($anna->email, 'Hay café nuevo como el que buscas');
        Mail::assertNotSent(AvisoComprador::class, fn (AvisoComprador $m) => $m->hasTo($kenji->email));
        $campana = collect($this->actingAs($anna, 'sanctum')->getJson('/api/notificaciones')->json('items'));
        $this->assertSame("/trazabilidad/{$lote->codigo_trazabilidad}", $campana->firstWhere('tipo', 'cafe_nuevo')['ruta']);

        // Verificarlo otra vez no repite el aviso
        $v->update(['estado' => 'observado']);
        $v->update(['estado' => 'verificado']);
        $this->assertSame(1, AvisoCafeLote::count());

        // De Cochabamba no coincide
        $otro = $this->lote(['departamento' => 'Cochabamba'], [], verificado: false);
        ControlCalidad::create(['cosecha_id' => $otro->id, 'fecha' => now()->toDateString(), 'humedad' => 11, 'puntaje_taza' => 92]);
        $otro->verificacion()->create(['estado' => 'verificado', 'fecha_solicitud' => now(), 'fecha_resolucion' => now()]);
        $this->assertSame(1, AvisoCafeLote::where('aviso_cafe_id', $anna->comprador->avisos()->value('id'))->count());
        $this->enviadoA($kenji->email, 'Hay café nuevo como el que buscas'); // a Kenji si: 92 puntos

        $avisos = $this->actingAs($anna, 'sanctum')->getJson('/api/comprador/avisos')->json();
        $this->assertSame(1, $avisos[0]['lotes_count']);
        $this->actingAs($kenji, 'sanctum')->deleteJson("/api/comprador/avisos/{$avisos[0]['id']}")->assertStatus(404);
        $this->actingAs($anna, 'sanctum')->deleteJson("/api/comprador/avisos/{$avisos[0]['id']}")->assertStatus(200);
        $this->assertCount(0, $this->actingAs($anna, 'sanctum')->getJson('/api/comprador/avisos')->json());
    }

    public function test_el_comprador_en_ingles_recibe_todo_en_ingles(): void
    {
        Mail::fake();
        $lote = $this->lote();
        $admin = User::factory()->administrador()->create();

        // Se registra con la pantalla en ingles: su cuenta queda en ingles
        $token = $this->withHeader('X-Idioma', 'en')->postJson('/api/register', [
            'tipo' => 'comprador', 'nombre' => 'Mia Brown', 'email' => 'mia@roasters.co.uk',
            'password' => 'cafe12345', 'password_confirmation' => 'cafe12345', 'pais' => 'Reino Unido',
        ])->assertStatus(201)->json('token');
        $mia = User::where('email', 'mia@roasters.co.uk')->first();
        $this->assertSame('en', $mia->comprador->idioma);

        $this->withToken($token)->withHeader('X-Idioma', 'en')
            ->postJson('/api/comprador/pedidos', ['codigo' => $lote->codigo_trazabilidad])
            ->assertStatus(201)->assertJsonPath('message', 'Done: your request reached the cooperative. We will let you know when they reply.');
        $this->withToken($token)->withHeader('X-Idioma', 'en')
            ->postJson('/api/comprador/pedidos', ['codigo' => $lote->codigo_trazabilidad])
            ->assertStatus(422)->assertJsonPath('message', 'You already requested this lot. See the reply in "My requests".');

        $id = PedidoCompra::value('id');
        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/pedidos/{$id}/responder", [
            'accion' => 'ofertar', 'precio' => 4.5, 'moneda' => 'USD', 'unidad_precio' => 'lb', 'entrega' => 'CIF', 'lugar_entrega' => 'Felixstowe',
        ])->assertStatus(200);
        $this->enviadoA('mia@roasters.co.uk', 'You have an offer for your coffee');

        $item = collect($this->actingAs($mia, 'sanctum')->getJson('/api/notificaciones')->json('items'))->firstWhere('tipo', 'pedido_ofertado');
        $this->assertSame('You have an offer for your coffee', $item['titulo']);
        $this->assertStringContainsString('USD 4.50 per lb, CIF Felixstowe', $item['texto']);

        // Puede volver al espanol
        $this->actingAs($mia, 'sanctum')->putJson('/api/comprador/idioma', ['idioma' => 'es'])->assertStatus(200);
        $this->actingAs($mia, 'sanctum')->putJson('/api/comprador/idioma', ['idioma' => 'fr'])->assertStatus(422);
        $this->assertSame('es', $mia->comprador->fresh()->idioma);
        $this->assertSame('es', $this->actingAs($mia, 'sanctum')->getJson('/api/me/resumen')->json('trabajo.idioma'));
    }

    public function test_login_y_registro_en_ingles_y_oferta_que_vence_hoy_en_bolivia(): void
    {
        $this->withHeader('X-Idioma', 'en')->postJson('/api/login', ['email' => 'nadie@cafe.bo', 'password' => 'mal12345'])
            ->assertStatus(401)->assertJsonPath('message', 'Wrong email or password.');
        $this->withHeader('X-Idioma', 'es')->postJson('/api/login', ['email' => 'nadie@cafe.bo', 'password' => 'mal12345'])
            ->assertStatus(401)->assertJsonPath('message', 'Credenciales incorrectas.');

        User::factory()->comprador()->create(['email' => 'ya@roast.de']);
        $this->withHeader('X-Idioma', 'en')->postJson('/api/register', [
            'tipo' => 'comprador', 'nombre' => 'Ben', 'email' => 'ya@roast.de', 'password' => 'clave12345',
            'password_confirmation' => 'clave12345', 'pais' => 'Alemania',
        ])->assertStatus(422)->assertJsonPath('message', 'That email already has an account. Please sign in.');

        // "Hoy" para la validez de la oferta es el día de Bolivia, aunque en UTC ya sea mañana
        $lote = $this->lote();
        $anna = $this->comprador();
        $admin = User::factory()->administrador()->create();
        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/pedidos', ['codigo' => $lote->codigo_trazabilidad, 'cantidad_qq' => 10])->assertStatus(201);
        $id = PedidoCompra::where('comprador_id', $anna->comprador->id)->value('id');
        $this->travelTo(now('America/La_Paz')->setTime(22, 30)->utc());
        $hoyBolivia = now(config('app.zona_local'))->toDateString();
        $this->assertNotSame($hoyBolivia, now()->toDateString());
        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/pedidos/{$id}/responder", [
            'accion' => 'ofertar', 'precio' => 230, 'oferta_valida_hasta' => $hoyBolivia,
        ])->assertStatus(200)->assertJsonPath('pedido.oferta.vencida', false);
        $this->travelBack();
    }
}
