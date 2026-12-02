<?php

namespace Tests\Feature;

use App\Models\Cosecha;
use App\Models\Parcela;
use App\Models\Productor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class FechasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // 3 de diciembre a las 02:00 en UTC = 2 de diciembre a las 22:00 en Bolivia.
        // "Hoy" tiene que ser el 2 (hora de Bolivia), no el 3.
        Carbon::setTestNow(Carbon::parse('2026-12-03 02:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function productorConLote(string $fechaCosecha = '2026-11-20'): array
    {
        $usuario = User::factory()->create();
        $productor = Productor::create(['usuario_id' => $usuario->id, 'nombre_completo' => $usuario->nombre]);
        $parcela = Parcela::create(['productor_id' => $productor->id, 'nombre_parcela' => 'Santa Rosa', 'tamano_terreno' => 2]);
        $cosecha = Cosecha::create(['parcela_id' => $parcela->id, 'fecha' => $fechaCosecha, 'cantidad' => 300, 'variedad_cafe' => 'Typica']);

        return [$usuario, $parcela, $cosecha];
    }

    public function test_etapa_no_puede_ser_futura_ni_anterior_a_la_cosecha(): void
    {
        [$usuario, , $cosecha] = $this->productorConLote('2026-11-20');
        $etapa = ['cosecha_id' => $cosecha->id, 'etapa' => 'despulpado', 'responsable' => 'Juan'];

        // Futura (el 3 todavia no llego en Bolivia aunque en UTC ya sea el 3)
        $this->actingAs($usuario, 'sanctum')
            ->postJson('/api/etapas-procesamiento', $etapa + ['fecha' => '2026-12-03'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'La fecha no puede ser futura: hoy es 02/12/2026.');

        // Antes de la cosecha
        $this->actingAs($usuario, 'sanctum')
            ->postJson('/api/etapas-procesamiento', $etapa + ['fecha' => '2026-11-19'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'La fecha no puede ser anterior a la cosecha del lote (20/11/2026).');

        // El mismo dia de la cosecha y hoy si se aceptan
        $this->actingAs($usuario, 'sanctum')
            ->postJson('/api/etapas-procesamiento', $etapa + ['fecha' => '2026-11-20'])
            ->assertStatus(201);
        $id = $this->actingAs($usuario, 'sanctum')
            ->postJson('/api/etapas-procesamiento', ['etapa' => 'fermentacion', 'fecha' => '2026-12-02'] + $etapa)
            ->assertStatus(201)->json('id');

        // Al editar tambien se revisa
        $this->actingAs($usuario, 'sanctum')
            ->putJson("/api/etapas-procesamiento/{$id}", ['etapa' => 'fermentacion', 'fecha' => '2026-12-27'] + $etapa)
            ->assertStatus(422)
            ->assertJsonValidationErrors('fecha');
    }

    public function test_control_de_calidad_no_puede_ser_futuro_ni_anterior_a_la_cosecha(): void
    {
        [$usuario, , $cosecha] = $this->productorConLote('2026-11-20');

        $this->actingAs($usuario, 'sanctum')
            ->postJson('/api/control-calidad', ['cosecha_id' => $cosecha->id, 'fecha' => '2026-12-10'])
            ->assertStatus(422)->assertJsonValidationErrors('fecha');

        $this->actingAs($usuario, 'sanctum')
            ->postJson('/api/control-calidad', ['cosecha_id' => $cosecha->id, 'fecha' => '2026-11-01'])
            ->assertStatus(422)->assertJsonValidationErrors('fecha');

        $this->actingAs($usuario, 'sanctum')
            ->postJson('/api/control-calidad', ['cosecha_id' => $cosecha->id, 'fecha' => '2026-11-25', 'humedad' => 11.5])
            ->assertStatus(201);
    }

    public function test_cosecha_y_observacion_no_pueden_ser_futuras(): void
    {
        [$usuario, $parcela, $cosecha] = $this->productorConLote('2026-11-20');

        $this->actingAs($usuario, 'sanctum')
            ->postJson('/api/cosechas', ['parcela_id' => $parcela->id, 'fecha' => '2026-12-05', 'cantidad' => 50, 'variedad_cafe' => 'Caturra'])
            ->assertStatus(422)->assertJsonValidationErrors('fecha');

        $this->actingAs($usuario, 'sanctum')
            ->postJson('/api/observaciones', ['parcela_id' => $parcela->id, 'fecha' => '2026-12-05', 'nota' => 'Floracion'])
            ->assertStatus(422)->assertJsonValidationErrors('fecha');

        $this->actingAs($usuario, 'sanctum')
            ->postJson('/api/observaciones', ['parcela_id' => $parcela->id, 'fecha' => '2026-12-02', 'nota' => 'Floracion'])
            ->assertStatus(201);

        // La cosecha no se puede mover despues de su procesamiento
        $this->actingAs($usuario, 'sanctum')
            ->postJson('/api/etapas-procesamiento', ['cosecha_id' => $cosecha->id, 'etapa' => 'despulpado', 'fecha' => '2026-11-22', 'responsable' => 'Juan'])
            ->assertStatus(201);

        $this->actingAs($usuario, 'sanctum')
            ->putJson("/api/cosechas/{$cosecha->id}", ['fecha' => '2026-11-25', 'cantidad' => 300, 'variedad_cafe' => 'Typica'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'La cosecha no puede ser posterior a lo ya registrado del lote (procesamiento o calidad desde el 22/11/2026).');

        $this->actingAs($usuario, 'sanctum')
            ->putJson("/api/cosechas/{$cosecha->id}", ['fecha' => '2026-11-21', 'cantidad' => 300, 'variedad_cafe' => 'Typica'])
            ->assertStatus(200);
    }

    public function test_no_se_puede_mover_una_etapa_a_un_lote_ajeno(): void
    {
        [$usuario, , $cosecha] = $this->productorConLote();
        [, , $ajena] = $this->productorConLote();

        $id = $this->actingAs($usuario, 'sanctum')
            ->postJson('/api/etapas-procesamiento', ['cosecha_id' => $cosecha->id, 'etapa' => 'secado', 'fecha' => '2026-11-28', 'responsable' => 'Ana'])
            ->assertStatus(201)->json('id');

        $this->actingAs($usuario, 'sanctum')
            ->putJson("/api/etapas-procesamiento/{$id}", ['cosecha_id' => $ajena->id, 'etapa' => 'secado', 'fecha' => '2026-11-28', 'responsable' => 'Ana'])
            ->assertStatus(422);

        $this->assertDatabaseHas('etapaprocesamiento', ['id' => $id, 'cosecha_id' => $cosecha->id]);
    }
}
