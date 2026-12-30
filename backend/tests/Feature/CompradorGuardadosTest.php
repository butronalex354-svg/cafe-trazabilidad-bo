<?php

namespace Tests\Feature;

use App\Models\AvisoCafe;
use App\Models\Certificacion;
use App\Models\Comprador;
use App\Models\ControlCalidad;
use App\Models\Cosecha;
use App\Models\Parcela;
use App\Models\PedidoCompra;
use App\Models\Productor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lo nuevo del comprador: "Guardados" (corazon), "Productores" (quien cultiva
 * el cafe, sin sus datos privados), cambiar un aviso y el cafe de ejemplo.
 */
class CompradorGuardadosTest extends TestCase
{
    use RefreshDatabase;

    private function productor(string $nombre = 'Juana Quispe'): Productor
    {
        return Productor::create([
            'usuario_id' => User::factory()->create()->id, 'nombre_completo' => $nombre,
            'ci' => '7654321 LP', 'telefono' => '22223333', 'whatsapp' => '71234567', 'direccion' => 'Calle Secreta 9',
        ]);
    }

    private function lote(Productor $productor, array $cosecha = [], array $parcela = [], ?float $puntaje = null, string $estado = 'verificado'): Cosecha
    {
        $p = Parcela::create($parcela + ['productor_id' => $productor->id, 'nombre_parcela' => 'Santa Rosa', 'tamano_terreno' => 2.5,
            'ubicacion' => '-16.40321, -67.52478', 'departamento' => 'La Paz', 'municipio' => 'Caranavi', 'altitud_msnm' => 1600]);
        $lote = Cosecha::create($cosecha + ['parcela_id' => $p->id, 'fecha' => now()->subDays(30)->toDateString(), 'cantidad' => 920, 'variedad_cafe' => 'Geisha', 'tipo_proceso' => 'lavado']);
        if ($puntaje !== null) {
            ControlCalidad::create(['cosecha_id' => $lote->id, 'fecha' => now()->toDateString(), 'humedad' => 11, 'puntaje_taza' => $puntaje]);
        }
        $lote->verificacion()->create(['estado' => $estado, 'fecha_solicitud' => now(), 'fecha_resolucion' => now()]);

        return $lote;
    }

    private function comprador(): User
    {
        $usuario = User::factory()->comprador()->create();
        Comprador::create(['usuario_id' => $usuario->id, 'empresa' => 'Rösterei Nord', 'pais' => 'Alemania']);

        return $usuario;
    }

    public function test_guarda_un_cafe_con_el_corazon_y_lo_quita(): void
    {
        $lote = $this->lote($this->productor(), puntaje: 86.5);
        $otro = $this->lote($this->productor('Pedro Mamani'));
        $anna = $this->comprador();
        $kenji = $this->comprador();

        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/guardados', ['codigo' => $lote->codigo_trazabilidad])
            ->assertStatus(201)->assertJsonPath('lote.codigo', $lote->codigo_trazabilidad)->assertJsonPath('lote.puntaje_taza', 86.5);
        // Tocar dos veces no lo repite
        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/guardados', ['codigo' => $lote->codigo_trazabilidad])->assertStatus(201);
        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/guardados', ['codigo' => $otro->codigo_trazabilidad])->assertStatus(201);
        $this->assertDatabaseCount('cafe_guardado', 2);

        // El ultimo guardado primero, y sin nada privado
        $r = $this->actingAs($anna, 'sanctum')->getJson('/api/comprador/guardados')->assertStatus(200)->assertJsonCount(2);
        $this->assertSame([$otro->codigo_trazabilidad, $lote->codigo_trazabilidad], collect($r->json())->pluck('codigo')->all());
        $this->assertSinDatosPrivados($r->getContent());

        // Cada comprador ve solo los suyos, y no quita los de otro
        $this->actingAs($kenji, 'sanctum')->getJson('/api/comprador/guardados')->assertStatus(200)->assertJsonCount(0);
        $this->actingAs($kenji, 'sanctum')->deleteJson("/api/comprador/guardados/{$lote->codigo_trazabilidad}")->assertStatus(200);
        $this->assertDatabaseCount('cafe_guardado', 2);

        $this->actingAs($anna, 'sanctum')->deleteJson("/api/comprador/guardados/{$lote->codigo_trazabilidad}")->assertStatus(200);
        $this->actingAs($anna, 'sanctum')->getJson('/api/comprador/guardados')->assertJsonCount(1);
    }

    public function test_solo_se_guarda_cafe_verificado_y_solo_el_comprador(): void
    {
        $pendiente = $this->lote($this->productor(), estado: 'pendiente');
        $anna = $this->comprador();

        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/guardados', ['codigo' => $pendiente->codigo_trazabilidad])->assertStatus(404);
        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/guardados', [])->assertStatus(422);
        $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/comprador/guardados')->assertStatus(403);
        $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/comprador/productores')->assertStatus(403);

        // Si a un lote guardado le quitan la verificacion, deja de verse
        $lote = $this->lote($this->productor());
        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/guardados', ['codigo' => $lote->codigo_trazabilidad])->assertStatus(201);
        $lote->verificacion->update(['estado' => 'observado']);
        $this->actingAs($anna, 'sanctum')->getJson('/api/comprador/guardados')->assertStatus(200)->assertJsonCount(0);
    }

    public function test_productores_muestra_quien_cultiva_el_cafe_sin_sus_datos_privados(): void
    {
        $juana = $this->productor();
        Certificacion::create(['productor_id' => $juana->id, 'tipo' => 'organico', 'entidad' => 'BOLICERT', 'vence_el' => now()->addYear()->toDateString()]);
        Certificacion::create(['productor_id' => $juana->id, 'tipo' => 'comercio_justo', 'entidad' => 'FLOCERT', 'vence_el' => now()->subDay()->toDateString()]);
        $this->lote($juana, puntaje: 84);
        $mejor = $this->lote($juana, ['variedad_cafe' => 'Typica'], ['municipio' => 'Coroico', 'altitud_msnm' => 1700], 88);
        // Sin cafe verificado no aparece; vendido aparece despues
        $this->lote($this->productor('Sin Verificar'), estado: 'pendiente');
        $vendido = $this->lote($this->productor('Pedro Mamani'), puntaje: 92);
        $vendido->inventario->update(['estado' => 'exportado', 'cantidad_disponible' => 0]);

        $r = $this->actingAs($this->comprador(), 'sanctum')->getJson('/api/comprador/productores')->assertStatus(200)->assertJsonCount(2);
        $this->assertSame(['Juana Quispe', 'Pedro Mamani'], collect($r->json())->pluck('nombre')->all());

        $p = $r->json('0');
        $this->assertSame($juana->id, $p['id']);
        $this->assertEquals(88, $p['mejor_puntaje']);
        $this->assertSame(2, $p['disponibles']);
        $this->assertEquals(1840, $p['kg_disponibles']);
        $this->assertSame(['organico'], collect($p['certificaciones'])->pluck('tipo')->all());
        $this->assertEqualsCanonicalizing(['Caranavi', 'Coroico'], collect($p['parcelas'])->pluck('municipio')->all());
        $this->assertEquals(2.5, $p['parcelas'][0]['hectareas']);
        $this->assertContains($mejor->codigo_trazabilidad, collect($p['lotes'])->pluck('codigo'));
        $this->assertSame(0, $r->json('1.disponibles'));

        $this->assertSinDatosPrivados($r->getContent());
    }

    public function test_cambia_un_aviso_y_deja_solo_los_lotes_que_todavia_calzan(): void
    {
        $anna = $this->comprador();
        $kenji = $this->comprador();
        $id = $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/avisos', ['departamento' => 'La Paz'])->assertStatus(201)->json('aviso.id');
        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/avisos', ['proceso' => 'honey'])->assertStatus(201);
        $this->lote($this->productor(), puntaje: 82);
        $this->lote($this->productor('Pedro Mamani'), puntaje: 88);
        $this->assertSame(2, AvisoCafe::find($id)->lotes()->count());

        $this->actingAs($anna, 'sanctum')->putJson("/api/comprador/avisos/{$id}", ['departamento' => 'La Paz', 'puntaje_min' => 85])
            ->assertStatus(200)->assertJsonPath('aviso.lotes_count', 1)->assertJsonPath('aviso.filtros.puntaje_min', 85);
        // Guardarlo igual esta bien; igual a otro suyo, vacio, o el de otra persona, no
        $this->actingAs($anna, 'sanctum')->putJson("/api/comprador/avisos/{$id}", ['departamento' => 'La Paz', 'puntaje_min' => 85])->assertStatus(200);
        $this->actingAs($anna, 'sanctum')->putJson("/api/comprador/avisos/{$id}", ['proceso' => 'honey'])->assertStatus(422);
        $this->actingAs($anna, 'sanctum')->putJson("/api/comprador/avisos/{$id}", [])->assertStatus(422);
        $this->actingAs($kenji, 'sanctum')->putJson("/api/comprador/avisos/{$id}", ['proceso' => 'natural'])->assertStatus(404);
    }

    public function test_el_cafe_de_ejemplo_se_carga_marcado_y_se_quita_entero_sin_tocar_lo_real(): void
    {
        $real = $this->lote($this->productor(), puntaje: 86);
        $anna = $this->comprador();
        AvisoCafe::create(['comprador_id' => $anna->comprador->id, 'filtros' => ['departamento' => 'La Paz'], 'activo' => true]);
        $usuarios = User::count();

        $this->artisan('ejemplos:cafe', ['accion' => 'cargar'])->assertExitCode(0);
        // Volver a cargarlo (cada arranque del servidor) no lo repite
        $this->artisan('ejemplos:cafe', ['accion' => 'cargar'])->assertExitCode(0);

        $items = collect($this->getJson('/api/catalogo')->assertStatus(200)->assertJsonPath('total', 8)->json('items'));
        $ejemplos = $items->where('codigo', '!=', $real->codigo_trazabilidad);
        $this->assertCount(7, $ejemplos);
        foreach ($ejemplos as $l) {
            $this->assertStringStartsWith('EJEMPLO-', $l['codigo']);
            $this->assertStringStartsWith('Ejemplo: ', $l['productor']);
        }
        // Sin telefono al que alguien pueda escribir, y sin avisarle a nadie de un cafe que no existe
        $this->getJson('/api/trazabilidad/EJEMPLO-01')->assertStatus(200)->assertJsonPath('parcela.productor.whatsapp', null);
        $this->assertDatabaseCount('aviso_cafe_lote', 0);

        // Alguien prueba pidiendo uno; al quitarlos se va todo, y lo real queda
        $this->actingAs($anna, 'sanctum')->postJson('/api/comprador/pedidos', ['codigo' => 'EJEMPLO-02', 'tipo' => 'compra', 'cantidad_qq' => 2])->assertStatus(201);
        $this->artisan('ejemplos:cafe', ['accion' => 'quitar'])->assertExitCode(0);
        $this->getJson('/api/catalogo')->assertJsonPath('total', 1)->assertJsonPath('items.0.codigo', $real->codigo_trazabilidad);
        $this->assertSame(0, PedidoCompra::count());
        $this->assertSame($usuarios, User::count());

        $this->artisan('ejemplos:cafe', ['accion' => 'otra'])->assertExitCode(1);
    }

    private function assertSinDatosPrivados(string $texto): void
    {
        foreach (['7654321', 'Calle Secreta', '22223333', '71234567', '-16.403', '-67.524', 'Santa Rosa'] as $privado) {
            $this->assertStringNotContainsString($privado, $texto);
        }
    }
}
