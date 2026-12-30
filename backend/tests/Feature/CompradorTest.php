<?php

namespace Tests\Feature;

use App\Models\Certificacion;
use App\Models\Comprador;
use App\Models\ControlCalidad;
use App\Models\Cosecha;
use App\Models\DocumentoExportacion;
use App\Models\Parcela;
use App\Models\PedidoCompra;
use App\Models\Productor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * El comprador (cliente): se registra solo, ve el catalogo publico del cafe
 * verificado sin tener ningun codigo, pide un lote, el Administrador le
 * contesta o se lo vende, y lo sigue en "Mis compras".
 */
class CompradorTest extends TestCase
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
            'ci' => '7654321 LP', 'telefono' => '22223333', 'whatsapp' => '71234567', 'direccion' => 'Calle Secreta 9',
        ]);
        // Lo que se pase reemplaza a lo de por defecto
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

    public function test_el_comprador_se_registra_solo_y_entra_al_momento(): void
    {
        $r = $this->postJson('/api/register', [
            'tipo' => 'comprador', 'nombre' => 'Anna Weber', 'email' => 'anna@roesterei.de',
            'password' => 'cafe12345', 'password_confirmation' => 'cafe12345',
            'empresa' => 'Rösterei Nord', 'pais' => 'Alemania', 'ciudad' => 'Hamburgo', 'telefono' => '+49 151 2345678',
        ])->assertStatus(201)
            ->assertJsonPath('user.rol', 'comprador')
            ->assertJsonStructure(['token']);

        $this->assertDatabaseHas('usuario', ['email' => 'anna@roesterei.de', 'rol' => 'comprador', 'estado' => 'aprobado']);
        $this->assertDatabaseHas('comprador', ['empresa' => 'Rösterei Nord', 'pais' => 'Alemania', 'ciudad' => 'Hamburgo']);

        // Con ese token ya usa su cuenta
        $this->withToken($r->json('token'))->getJson('/api/comprador/pedidos')->assertStatus(200);

        // Sin pais no se puede
        $this->postJson('/api/register', [
            'tipo' => 'comprador', 'nombre' => 'X', 'email' => 'x@y.com', 'password' => 'cafe12345', 'password_confirmation' => 'cafe12345',
        ])->assertStatus(422)->assertJsonPath('message', 'Elige tu país.');

        // El productor sigue igual: queda pendiente y sin token
        $this->postJson('/api/register', [
            'nombre' => 'Pedro', 'email' => 'pedro@cafe.bo', 'password' => 'cafe12345', 'password_confirmation' => 'cafe12345',
            'ci' => '123', 'telefono' => '70000000', 'direccion' => 'Caranavi',
        ])->assertStatus(201)->assertJsonMissingPath('token');
        $this->assertDatabaseHas('usuario', ['email' => 'pedro@cafe.bo', 'rol' => 'productor', 'estado' => 'pendiente']);
    }

    public function test_el_catalogo_es_publico_y_solo_muestra_cafe_verificado_sin_datos_privados(): void
    {
        $bueno = $this->lote(['ubicacion' => '-16.40321, -67.52478'], ['tipo_proceso' => 'lavado']);
        ControlCalidad::create(['cosecha_id' => $bueno->id, 'fecha' => now()->toDateString(), 'humedad' => 11, 'puntaje_taza' => 86.5, 'notas_cata' => 'Jazmín y durazno']);
        Certificacion::create(['productor_id' => $bueno->parcela->productor_id, 'tipo' => 'organico', 'entidad' => 'BOLICERT', 'vence_el' => now()->addYear()->toDateString()]);
        Certificacion::create(['productor_id' => $bueno->parcela->productor_id, 'tipo' => 'comercio_justo', 'entidad' => 'FLOCERT', 'vence_el' => now()->subDay()->toDateString()]);
        $this->lote(['departamento' => 'Cochabamba', 'altitud_msnm' => 1200], ['variedad_cafe' => 'Catuaí', 'tipo_proceso' => 'natural']);
        $sinVerificar = $this->lote([], ['variedad_cafe' => 'Typica'], verificado: false);

        $r = $this->getJson('/api/catalogo')->assertStatus(200)->assertJsonPath('total', 2);
        $this->assertNotContains($sinVerificar->codigo_trazabilidad, collect($r->json('items'))->pluck('codigo'));

        $tarjeta = collect($r->json('items'))->firstWhere('codigo', $bueno->codigo_trazabilidad);
        $this->assertSame(86.5, $tarjeta['puntaje_taza']);
        $this->assertSame('Caranavi', $tarjeta['origen']['municipio']);
        $this->assertTrue($tarjeta['disponible']);
        // Solo la certificacion vigente
        $this->assertSame(['organico'], collect($tarjeta['certificaciones'])->pluck('tipo')->all());
        // Para el pin del mapa: solo el punto aproximado (a 2 decimales), nunca el exacto
        $this->assertSame('-16.4, -67.52', $tarjeta['origen']['ubicacion']);
        // Nada privado del productor ni las coordenadas exactas
        $texto = json_encode($r->json());
        foreach (['7654321', 'Calle Secreta', '22223333', '-16.403', '-67.524', 'Santa Rosa'] as $privado) {
            $this->assertStringNotContainsString($privado, $texto);
        }

        // Filtros
        $this->getJson('/api/catalogo?departamento=Cochabamba')->assertJsonPath('total', 1)->assertJsonPath('items.0.variedad', 'Catuaí');
        $this->getJson('/api/catalogo?proceso=lavado')->assertJsonPath('total', 1);
        $this->getJson('/api/catalogo?altitud_min=1500')->assertJsonPath('total', 1);
        $this->getJson('/api/catalogo?puntaje_min=85')->assertJsonPath('total', 1);
        $this->getJson('/api/catalogo?certificacion=organico')->assertJsonPath('total', 1);
        $this->getJson('/api/catalogo?certificacion=comercio_justo')->assertJsonPath('total', 0);
        $this->getJson('/api/catalogo?buscar=caranavi')->assertJsonPath('total', 2);
        $this->getJson('/api/catalogo?buscar=cochabamba')->assertJsonPath('total', 1);
        $this->getJson('/api/catalogo?buscar=Juana')->assertJsonPath('total', 2);
        $this->getJson('/api/catalogo?proceso=tostado')->assertStatus(422);

        // El mapa pide todos los lotes de una vez, sin paginas
        $this->getJson('/api/catalogo?mapa=1')->assertStatus(200)->assertJsonPath('total', 2)->assertJsonCount(2, 'items');

        $f = $this->getJson('/api/catalogo/filtros')->assertStatus(200);
        $this->assertEqualsCanonicalizing(['Cochabamba', 'La Paz'], $f->json('departamentos'));
        $f->assertJsonPath('resumen.lotes', 2)->assertJsonPath('resumen.disponibles', 2);
    }

    public function test_el_comprador_pide_un_lote_y_el_administrador_le_contesta(): void
    {
        $lote = $this->lote();
        $sinVerificar = $this->lote([], [], verificado: false);
        $anna = $this->comprador();
        $admin = User::factory()->administrador()->create();

        // Sin cuenta no se puede pedir
        $this->postJson('/api/comprador/pedidos', ['codigo' => $lote->codigo_trazabilidad])->assertStatus(401);
        // Un productor tampoco
        $this->actingAs(User::factory()->create(), 'sanctum')->postJson('/api/comprador/pedidos', ['codigo' => $lote->codigo_trazabilidad])->assertStatus(403);

        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/pedidos', ['codigo' => $sinVerificar->codigo_trazabilidad])->assertStatus(422);
        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/pedidos', ['codigo' => 'LOTE-NO-EXISTE'])->assertStatus(404);
        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/pedidos', [
            'codigo' => $lote->codigo_trazabilidad, 'cantidad_qq' => 10, 'mensaje' => '¿Precio FOB?',
        ])->assertStatus(201)->assertJsonPath('pedido.estado', 'pendiente');
        // El mismo lote dos veces no
        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/pedidos', ['codigo' => $lote->codigo_trazabilidad])->assertStatus(422);

        // Al administrador le llega a la campana
        $n = $this->actingAs($admin, 'sanctum')->getJson('/api/notificaciones')->json('items');
        $this->assertContains('pedido_compra', collect($n)->pluck('tipo'));

        $pedidos = $this->actingAs($admin, 'sanctum')->getJson('/api/administrador/pedidos')->assertStatus(200)->json();
        $this->assertSame('Rösterei Nord', $pedidos[0]['comprador']['empresa']);
        $id = $pedidos[0]['id'];

        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/pedidos/{$id}/responder", [])->assertStatus(422);
        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/pedidos/{$id}/responder", ['respuesta' => 'Sí, 1500 Bs el quintal.'])->assertStatus(200);

        $mio = $this->actingAs($anna, 'sanctum')->getJson('/api/comprador/pedidos')->json('0');
        $this->assertSame('respondido', $mio['estado']);
        $this->assertSame('Sí, 1500 Bs el quintal.', $mio['respuesta']);
        $n = $this->actingAs($anna, 'sanctum')->getJson('/api/notificaciones')->json('items');
        $this->assertContains('pedido_respondido', collect($n)->pluck('tipo'));

        // Lo cancela
        $this->actingAs($anna, 'sanctum')->putJson("/api/comprador/pedidos/{$id}/cancelar")->assertStatus(200);
        $this->actingAs($anna, 'sanctum')->putJson("/api/comprador/pedidos/{$id}/cancelar")->assertStatus(422);
        // Otro comprador no puede tocar pedidos ajenos
        $this->actingAs($this->comprador(), 'sanctum')->putJson("/api/comprador/pedidos/{$id}/cancelar")->assertStatus(404);
    }

    public function test_al_venderle_el_lote_lo_sigue_en_mis_compras_con_todos_sus_documentos(): void
    {
        Storage::fake('public');
        $lote = $this->lote();
        $anna = $this->comprador();
        $otro = $this->comprador(['empresa' => 'Café Tokio']);
        $admin = User::factory()->administrador()->create();

        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/pedidos', ['codigo' => $lote->codigo_trazabilidad])->assertStatus(201);
        $this->actingAs($otro, 'sanctum')->postJson('/api/comprador/pedidos', ['codigo' => $lote->codigo_trazabilidad])->assertStatus(201);

        // Lo exporta eligiendo la cuenta de Anna (sin escribir el nombre)
        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/lotes/{$lote->id}/autorizar-exportacion", self::DESTINO + [
            'comprador_id' => $anna->comprador->id,
        ])->assertStatus(200)->assertJsonPath('exportacion.comprador', 'Rösterei Nord');

        $this->assertSame('vendido', PedidoCompra::where('comprador_id', $anna->comprador->id)->value('estado'));
        $this->assertSame('cerrado', PedidoCompra::where('comprador_id', $otro->comprador->id)->value('estado'));
        // Ya no se puede pedir
        $this->actingAs($this->comprador(), 'sanctum')->postJson('/api/comprador/pedidos', ['codigo' => $lote->codigo_trazabilidad])
            ->assertStatus(422)->assertJsonPath('message', 'Este lote ya se vendió.');

        // Un documento que NO es publico: Anna si lo baja, los demas no
        Storage::disk('public')->put('documentos/aduana.pdf', '%PDF-1.4 prueba');
        $doc = DocumentoExportacion::create([
            'cosecha_id' => $lote->id, 'tipo' => 'declaracion_aduana', 'entidad' => 'Aduana Nacional',
            'archivo' => 'documentos/aduana.pdf', 'nombre_archivo' => 'aduana.pdf', 'publico' => false,
        ]);

        $compras = $this->actingAs($anna, 'sanctum')->getJson('/api/comprador/compras')->assertStatus(200)->json();
        $this->assertCount(1, $compras);
        $this->assertSame($lote->codigo_trazabilidad, $compras[0]['codigo_trazabilidad']);
        $this->assertCount(1, $compras[0]['documentos']);
        $this->assertStringNotContainsString('7654321', json_encode($compras));

        $this->actingAs($anna, 'sanctum')->get("/api/comprador/compras/{$lote->id}/documentos/{$doc->id}")->assertStatus(200);
        $this->actingAs($otro, 'sanctum')->get("/api/comprador/compras/{$lote->id}/documentos/{$doc->id}")->assertStatus(404);
        $this->get("/api/trazabilidad/{$lote->codigo_trazabilidad}/documentos/{$doc->id}")->assertStatus(404);
        $this->assertCount(0, $this->actingAs($otro, 'sanctum')->getJson('/api/comprador/compras')->json());

        // Avisos del envio en su campana
        $this->actingAs($admin, 'sanctum')->postJson("/api/administrador/lotes/{$lote->id}/envio", [
            'estado' => 'en_transito', 'fecha' => now()->toDateString(), 'lugar' => 'Puerto de Arica',
        ])->assertStatus(201);
        $tipos = collect($this->actingAs($anna, 'sanctum')->getJson('/api/notificaciones')->json('items'))->pluck('tipo');
        $this->assertContains('envio_en_transito', $tipos);
        $this->assertContains('pedido_vendido', $tipos);

        // Un comprador con compras no se puede borrar
        $this->actingAs($admin, 'sanctum')->deleteJson("/api/administrador/usuarios/{$anna->id}")->assertStatus(422);
    }

    public function test_el_administrador_puede_indicar_el_comprador_de_un_lote_ya_exportado(): void
    {
        $lote = $this->lote();
        $anna = $this->comprador();
        $admin = User::factory()->administrador()->create();

        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/lotes/{$lote->id}/comprador", ['comprador_id' => $anna->comprador->id])
            ->assertStatus(422); // todavia no se exporto

        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/lotes/{$lote->id}/autorizar-exportacion", self::DESTINO + ['comprador' => 'Cliente sin cuenta'])
            ->assertStatus(200);
        $this->assertCount(0, $this->actingAs($anna, 'sanctum')->getJson('/api/comprador/compras')->json());

        $lista = $this->actingAs($admin, 'sanctum')->getJson('/api/administrador/compradores')->assertStatus(200)->json();
        $this->assertSame('Rösterei Nord', $lista[0]['nombre_mostrar']);

        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/lotes/{$lote->id}/comprador", ['comprador_id' => $anna->comprador->id])
            ->assertStatus(200);
        $this->assertCount(1, $this->actingAs($anna, 'sanctum')->getJson('/api/comprador/compras')->json());
        $this->assertDatabaseHas('exportacion', ['cosecha_id' => $lote->id, 'comprador' => 'Rösterei Nord']);

        // El comprador no entra a lo del administrador ni a lo del productor
        $this->actingAs($anna, 'sanctum')->getJson('/api/administrador/pedidos')->assertStatus(403);
        $this->actingAs($anna, 'sanctum')->getJson('/api/parcelas')->assertStatus(403);
        // Y su cuenta no cambia de rol
        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/usuarios/{$anna->id}/rol", ['rol' => 'productor'])->assertStatus(422);
    }

    public function test_ajustes_del_comprador(): void
    {
        $anna = User::factory()->comprador()->create(['telefono' => '+49 151 2345678']);
        Comprador::create(['usuario_id' => $anna->id]);

        // Le falta el pais
        $this->actingAs($anna, 'sanctum')->getJson('/api/me/resumen')->assertJsonPath('faltantes', ['pais']);

        $this->actingAs($anna, 'sanctum')->putJson('/api/me', [
            'nombre' => $anna->nombre, 'email' => $anna->email, 'telefono' => '+49 151 2345678',
            'empresa' => 'Rösterei Nord', 'pais' => 'Alemania',
        ])->assertStatus(200);

        $this->actingAs($anna, 'sanctum')->getJson('/api/me/resumen')
            ->assertJsonPath('faltantes', [])
            ->assertJsonPath('trabajo.empresa', 'Rösterei Nord')
            ->assertJsonPath('trabajo.pais', 'Alemania')
            ->assertJsonPath('trabajo.compras', 0);
    }

    public function test_mirar_el_catalogo_no_gasta_los_intentos_del_login(): void
    {
        $usuario = $this->comprador();

        // Alguien mira el café un buen rato (más de 6 consultas en un minuto)...
        for ($i = 0; $i < 10; $i++) {
            $this->getJson('/api/catalogo')->assertStatus(200);
        }

        // ...y después igual puede entrar: cada ruta tiene su propio contador
        $this->postJson('/api/login', ['email' => $usuario->email, 'password' => 'password123'])->assertStatus(200);

        // El login sigue protegido contra fuerza bruta
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['email' => $usuario->email, 'password' => 'mala-clave-1']);
        }
        $this->postJson('/api/login', ['email' => $usuario->email, 'password' => 'password123'])->assertStatus(429);
    }
}
