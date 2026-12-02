<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Cosecha;
use App\Models\Diagnostico;
use App\Models\Parcela;
use App\Models\Productor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArchivoTest extends TestCase
{
    use RefreshDatabase;

    private function hoy(): string
    {
        return now(config('app.zona_local'))->toDateString();
    }

    private function datosDeHoy(): User
    {
        $administrador = User::factory()->administrador()->create(['password' => 'admin12345']);
        $usuario = User::factory()->create();
        $productor = Productor::create(['usuario_id' => $usuario->id, 'nombre_completo' => 'Juana Quispe']);
        $parcela = Parcela::create(['productor_id' => $productor->id, 'nombre_parcela' => 'La Loma', 'tamano_terreno' => 1]);
        Cosecha::create(['parcela_id' => $parcela->id, 'fecha' => $this->hoy(), 'cantidad' => 60, 'variedad_cafe' => 'Typica']);
        Diagnostico::create(['parcela_id' => $parcela->id, 'imagen_url' => 'x.jpg', 'fecha' => $this->hoy(), 'resultado' => 'sana', 'confianza' => 91.5]);
        Auditoria::registrar($administrador->id, $usuario->id, 'aprobar_usuario', 'Aprobó una cuenta de prueba.');

        return $administrador;
    }

    public function test_el_archivo_muestra_todo_lo_que_se_hizo_en_el_periodo(): void
    {
        $administrador = $this->datosDeHoy();

        $r = $this->actingAs($administrador, 'sanctum')
            ->getJson('/api/administrador/archivo?desde='.$this->hoy().'&hasta='.$this->hoy())
            ->assertStatus(200);
        $this->assertSame(1, $r->json('resumen.lotes'));
        $this->assertSame(1, $r->json('resumen.diagnosticos'));
        $this->assertGreaterThanOrEqual(1, $r->json('resumen.acciones'));
        $this->assertSame('Juana Quispe', $r->json('lotes.0.productor'));

        // un año que ya paso: no hay nada
        $this->actingAs($administrador, 'sanctum')
            ->getJson('/api/administrador/archivo?desde=2020-01-01&hasta=2020-12-31')
            ->assertStatus(200)->assertJsonPath('resumen.lotes', 0)->assertJsonPath('resumen.diagnosticos', 0);
    }

    public function test_el_archivo_valida_las_fechas_y_es_solo_del_administrador(): void
    {
        $administrador = User::factory()->administrador()->create();
        $productor = User::factory()->create();

        $this->actingAs($administrador, 'sanctum')
            ->getJson('/api/administrador/archivo?desde=2026-12-10&hasta=2026-12-01')
            ->assertStatus(422);

        $this->actingAs($productor, 'sanctum')
            ->getJson('/api/administrador/archivo?desde=2026-12-01&hasta=2026-12-01')
            ->assertStatus(403);
    }

    public function test_la_copia_de_seguridad_pide_la_contrasena_y_trae_toda_la_base_sin_las_sesiones(): void
    {
        $administrador = $this->datosDeHoy();
        $administrador->createToken('compu');

        $this->actingAs($administrador, 'sanctum')
            ->postJson('/api/administrador/respaldo', ['password_admin' => 'adivinando1'])
            ->assertStatus(422);

        $r = $this->actingAs($administrador, 'sanctum')
            ->post('/api/administrador/respaldo', ['password_admin' => 'admin12345'], ['Accept' => 'application/json']);
        $r->assertStatus(200);
        $sql = $r->streamedContent();
        $this->assertStringContainsString('CREATE TABLE `usuario`', $sql);
        $this->assertStringContainsString('INSERT INTO `cosecha`', $sql);
        $this->assertStringContainsString('Juana Quispe', $sql);
        $this->assertStringNotContainsString('`personal_access_tokens`', $sql);
        $this->assertDatabaseHas('auditoria', ['usuario_id' => $administrador->id, 'accion' => 'descargar_respaldo']);
    }
}
