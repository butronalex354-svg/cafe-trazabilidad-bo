<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Cosecha;
use App\Models\Parcela;
use App\Models\Productor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AuditoriaTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function productorConLote(): array
    {
        $usuario = User::factory()->create(['nombre' => 'Micaela']);
        $productor = Productor::create(['usuario_id' => $usuario->id, 'nombre_completo' => $usuario->nombre]);
        $parcela = Parcela::create(['productor_id' => $productor->id, 'nombre_parcela' => 'Santa Rosa', 'tamano_terreno' => 2]);
        $cosecha = Cosecha::create(['parcela_id' => $parcela->id, 'fecha' => '2026-11-20', 'cantidad' => 300, 'variedad_cafe' => 'Typica']);

        return [$usuario, $cosecha];
    }

    public function test_los_cambios_quedan_con_texto_claro_y_el_antes_y_despues(): void
    {
        [$usuario, $cosecha] = $this->productorConLote();
        $lote = $cosecha->codigo_trazabilidad;

        $id = $this->actingAs($usuario, 'sanctum')
            ->postJson('/api/etapas-procesamiento', ['cosecha_id' => $cosecha->id, 'etapa' => 'despulpado', 'fecha' => '2026-11-22', 'responsable' => 'Juan'])
            ->assertStatus(201)->json('id');

        $creada = Auditoria::where('accion', 'crear_etapaprocesamiento')->latest('id')->first();
        $this->assertSame("Registró la etapa Despulpado del lote {$lote} con fecha 22/11/2026.", $creada->descripcion);
        $this->assertSame($lote, $creada->datos['lote']);
        $this->assertContains(['campo' => 'Responsable', 'valor' => 'Juan'], $creada->datos['valores']);

        $this->actingAs($usuario, 'sanctum')
            ->putJson("/api/etapas-procesamiento/{$id}", ['cosecha_id' => $cosecha->id, 'etapa' => 'despulpado', 'fecha' => '2026-11-23', 'responsable' => 'Juan'])
            ->assertStatus(200);

        $editada = Auditoria::where('accion', 'actualizar_etapaprocesamiento')->latest('id')->first();
        $this->assertSame("Editó la etapa Despulpado del lote {$lote} (Fecha: 22/11/2026 → 23/11/2026).", $editada->descripcion);
        $this->assertSame([['campo' => 'Fecha', 'antes' => '22/11/2026', 'despues' => '23/11/2026']], $editada->datos['cambios']);
        $this->assertSame($usuario->id, $editada->usuario_id);

        // Nada de "Se creó el registro #9 en la tabla ..."
        $this->assertDatabaseMissing('auditoria', ['descripcion' => "Se creó el registro #{$id} en la tabla etapaprocesamiento."]);
    }

    public function test_el_administrador_busca_filtra_por_fechas_y_ve_de_a_20(): void
    {
        $admin = User::factory()->administrador()->create();
        $otro = User::factory()->create(['nombre' => 'Rosa Quispe', 'email' => 'rosa@cafe.bo']);

        // 25 acciones el 1 de diciembre (hora de Bolivia)
        Carbon::setTestNow(Carbon::parse('2026-12-01 15:00:00', 'UTC'));
        for ($i = 1; $i <= 25; $i++) {
            Auditoria::registrar($admin->id, $otro->id, 'aprobar_usuario', "Aprobó la cuenta número {$i}.");
        }
        // 2 de diciembre a las 23:30 en Bolivia = 3 de diciembre 03:30 en UTC: tiene que contar como el 2
        Carbon::setTestNow(Carbon::parse('2026-12-03 03:30:00', 'UTC'));
        Auditoria::registrar($admin->id, null, 'descargar_respaldo', 'Descargó una copia de seguridad completa de la base de datos (20 tablas).');
        Carbon::setTestNow();

        $pagina1 = $this->actingAs($admin, 'sanctum')->getJson('/api/administrador/auditoria')
            ->assertStatus(200)
            ->assertJsonPath('total', 26)
            ->assertJsonPath('hay_mas', true)
            ->assertJsonCount(20, 'registros');
        $this->assertSame('descargar_respaldo', $pagina1->json('registros.0.accion'));
        $this->assertSame('administrador', $pagina1->json('registros.0.usuario.rol'));

        $this->actingAs($admin, 'sanctum')->getJson('/api/administrador/auditoria?pagina=2')
            ->assertJsonCount(6, 'registros')
            ->assertJsonPath('hay_mas', false);

        // Buscar por texto y por el nombre de la persona afectada
        $this->actingAs($admin, 'sanctum')->getJson('/api/administrador/auditoria?buscar=copia de seguridad')
            ->assertJsonPath('total', 1);
        $this->actingAs($admin, 'sanctum')->getJson('/api/administrador/auditoria?buscar=Quispe')
            ->assertJsonPath('total', 25);

        // Rango de fechas en hora de Bolivia
        $this->actingAs($admin, 'sanctum')->getJson('/api/administrador/auditoria?desde=2026-12-02&hasta=2026-12-02')
            ->assertJsonPath('total', 1);
        $this->actingAs($admin, 'sanctum')->getJson('/api/administrador/auditoria?desde=2026-12-01&hasta=2026-12-01')
            ->assertJsonPath('total', 25);
        $this->actingAs($admin, 'sanctum')->getJson('/api/administrador/auditoria?desde=2026-12-05&hasta=2026-12-01')
            ->assertStatus(422);

        // Por tipo
        $this->actingAs($admin, 'sanctum')->getJson('/api/administrador/auditoria?tipo=respaldos')
            ->assertJsonPath('total', 1);
        $this->actingAs($admin, 'sanctum')->getJson('/api/administrador/auditoria?tipo=cuentas')
            ->assertJsonPath('total', 25);

        // Solo el administrador
        $this->actingAs($otro, 'sanctum')->getJson('/api/administrador/auditoria')->assertStatus(403);
    }

    public function test_las_entradas_viejas_se_muestran_con_texto_claro(): void
    {
        $admin = User::factory()->administrador()->create();
        [, $cosecha] = $this->productorConLote();
        $lote = $cosecha->codigo_trazabilidad;
        $etapa = $cosecha->etapasProcesamiento()->create(['etapa' => 'secado', 'fecha' => '2026-11-25', 'responsable' => 'Ana']);

        Auditoria::query()->delete();
        Auditoria::create(['accion' => 'crear_etapaprocesamiento', 'descripcion' => "Se creó el registro #{$etapa->id} en la tabla etapaprocesamiento.", 'created_at' => now()->subMinutes(3)]);
        Auditoria::create(['accion' => 'actualizar_etapaprocesamiento', 'descripcion' => "Se actualizaron los campos [fecha] del registro #{$etapa->id} en la tabla etapaprocesamiento.", 'created_at' => now()->subMinutes(2)]);
        Auditoria::create(['accion' => 'eliminar_controlcalidad', 'descripcion' => 'Se eliminó el registro #77 de la tabla controlcalidad.', 'created_at' => now()->subMinute()]);
        Auditoria::create(['accion' => 'agregar_estado_envio', 'descripcion' => "Actualizó el envío del lote {$lote} a \"listo_transporte\".", 'created_at' => now()]);

        $r = $this->actingAs($admin, 'sanctum')->getJson('/api/administrador/auditoria')->assertStatus(200);

        $this->assertSame("Actualizó el envío del lote {$lote} a \"Listo para transporte\".", $r->json('registros.0.descripcion'));
        $this->assertSame($lote, $r->json('registros.0.datos.lote'));
        $this->assertSame('Eliminó un control de calidad.', $r->json('registros.1.descripcion'));
        $this->assertSame("Editó la etapa Secado del lote {$lote} (cambió Fecha).", $r->json('registros.2.descripcion'));
        $this->assertSame("Registró la etapa Secado del lote {$lote}.", $r->json('registros.3.descripcion'));
        $this->assertSame($lote, $r->json('registros.3.datos.lote'));
    }
}
