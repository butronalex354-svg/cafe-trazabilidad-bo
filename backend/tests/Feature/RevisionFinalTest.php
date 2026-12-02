<?php

namespace Tests\Feature;

use App\Models\Alerta;
use App\Models\Auditoria;
use App\Models\Cosecha;
use App\Models\Parcela;
use App\Models\Productor;
use App\Models\Reclamo;
use App\Models\User;
use App\Models\Verificacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lo que se agregó para la evaluación final: mensajes en español,
 * transacciones, duración de las etapas (RF11), campana de
 * notificaciones con datos reales y cambio de rol (RF25).
 */
class RevisionFinalTest extends TestCase
{
    use RefreshDatabase;

    private function productorConLote(): array
    {
        $usuario = User::factory()->create();
        $productor = Productor::create(['usuario_id' => $usuario->id, 'nombre_completo' => $usuario->nombre]);
        $parcela = Parcela::create(['productor_id' => $productor->id, 'nombre_parcela' => 'Santa Rosa', 'tamano_terreno' => 2]);
        $cosecha = Cosecha::create(['parcela_id' => $parcela->id, 'fecha' => '2026-11-20', 'cantidad' => 300, 'variedad_cafe' => 'Typica']);

        return [$usuario, $productor, $parcela, $cosecha];
    }

    public function test_los_errores_salen_en_espanol_y_claros(): void
    {
        // Sin sesión: en español
        $this->getJson('/api/parcelas')->assertStatus(401)
            ->assertJsonPath('message', 'Tu sesión terminó o no iniciaste sesión. Vuelve a entrar.');

        [$usuario] = $this->productorConLote();

        $this->actingAs($usuario, 'sanctum')->postJson('/api/parcelas', [])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Falta el nombre de la parcela.');

        $this->actingAs($usuario, 'sanctum')->postJson('/api/cosechas', ['parcela_id' => 1, 'fecha' => '2026-11-01', 'cantidad' => 'mucho', 'variedad_cafe' => 'Caturra'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'La cantidad debe ser un número.');

        // Algo que no existe: en español y sin nombres internos
        $admin = User::factory()->administrador()->create();
        $this->actingAs($admin, 'sanctum')->putJson('/api/administrador/reclamos/999999/atender')
            ->assertStatus(404)
            ->assertJsonPath('message', 'No se encontró lo que buscas.');
    }

    public function test_demasiados_intentos_de_login_avisan_en_espanol(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/login', ['email' => 'nadie@cafe.bo', 'password' => 'algo12345']);
        }

        $this->postJson('/api/login', ['email' => 'nadie@cafe.bo', 'password' => 'algo12345'])
            ->assertStatus(429)
            ->assertJsonPath('message', 'Hiciste demasiados intentos seguidos. Espera un minuto y vuelve a intentar.');
    }

    public function test_el_registro_es_todo_o_nada(): void
    {
        // Si falla al guardar el registro de productor, tampoco queda la cuenta
        Productor::creating(fn () => throw new \RuntimeException('falla simulada'));

        $this->withoutExceptionHandling();
        try {
            $this->postJson('/api/register', [
                'nombre' => 'Rosa Mamani', 'email' => 'rosa@cafe.bo',
                'password' => 'Cafe2026abc', 'password_confirmation' => 'Cafe2026abc',
                'ci' => '1234567', 'telefono' => '71234567', 'direccion' => 'Chulumani',
            ]);
            $this->fail('Debía fallar');
        } catch (\RuntimeException) {
            // esperado
        }

        $this->assertDatabaseMissing('usuario', ['email' => 'rosa@cafe.bo']);
    }

    public function test_la_etapa_guarda_su_duracion(): void
    {
        [$usuario, , , $cosecha] = $this->productorConLote();

        $this->actingAs($usuario, 'sanctum')->postJson('/api/etapas-procesamiento', [
            'cosecha_id' => $cosecha->id, 'etapa' => 'fermentacion', 'fecha' => '2026-11-21',
            'duracion_horas' => 24, 'responsable' => 'Juan',
        ])->assertStatus(201)->assertJsonPath('duracion_horas', 24);

        $this->actingAs($usuario, 'sanctum')->postJson('/api/etapas-procesamiento', [
            'cosecha_id' => $cosecha->id, 'etapa' => 'secado', 'fecha' => '2026-11-22',
            'duracion_horas' => -3, 'responsable' => 'Juan',
        ])->assertStatus(422)->assertJsonValidationErrors('duracion_horas');

        $this->assertSame(
            "Registró la etapa Fermentación del lote {$cosecha->codigo_trazabilidad} con fecha 21/11/2026 (duró 24 h).",
            Auditoria::where('accion', 'crear_etapaprocesamiento')->latest('id')->value('descripcion')
        );

        // La página pública del QR también la muestra
        $this->getJson("/api/trazabilidad/{$cosecha->codigo_trazabilidad}")
            ->assertJsonPath('etapas_procesamiento.0.duracion_horas', '24.0');
    }

    public function test_la_campana_muestra_lo_pendiente_de_cada_rol(): void
    {
        [$usuario, $productor, $parcela, $cosecha] = $this->productorConLote();

        // Productor: alerta sin leer y la decision del verificador
        Alerta::create(['tipo' => 'plaga', 'productor_id' => $productor->id, 'parcela_id' => $parcela->id, 'mensaje' => 'Posible roya en Santa Rosa', 'fecha' => now()->toDateString(), 'leida' => false]);
        Verificacion::create(['cosecha_id' => $cosecha->id, 'estado' => 'verificado', 'fecha_solicitud' => now()->subDay(), 'fecha_resolucion' => now()]);

        $r = $this->actingAs($usuario, 'sanctum')->getJson('/api/notificaciones')->assertStatus(200)->assertJsonPath('total', 2);
        $this->assertEqualsCanonicalizing(['alerta_plaga', 'verificacion_verificado'], array_column($r->json('items'), 'tipo'));

        // Si apaga el aviso de plagas, la alerta deja de salir en la campana
        $usuario->update(['notificar_plagas' => false]);
        $this->actingAs($usuario, 'sanctum')->getJson('/api/notificaciones')->assertJsonPath('total', 1);

        // Verificador: lotes esperando revisión
        $otro = Cosecha::create(['parcela_id' => $parcela->id, 'fecha' => '2026-11-21', 'cantidad' => 100, 'variedad_cafe' => 'Caturra']);
        Verificacion::create(['cosecha_id' => $otro->id, 'estado' => 'pendiente', 'fecha_solicitud' => now()]);
        $verificador = User::factory()->verificador()->create();
        $this->actingAs($verificador, 'sanctum')->getJson('/api/notificaciones')
            ->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.tipo', 'solicitud_pendiente')
            ->assertJsonPath('items.0.ruta', '/verificador/pendientes');

        // Administrador: cuenta por aprobar, reclamo, lote para exportar y copia atrasada
        User::factory()->pendiente()->create();
        Reclamo::create(['cosecha_id' => $cosecha->id, 'mensaje' => 'Llegó húmedo', 'estado' => 'pendiente', 'created_at' => now()]);
        $admin = User::factory()->administrador()->create();
        $tipos = array_column($this->actingAs($admin, 'sanctum')->getJson('/api/notificaciones')->json('items'), 'tipo');
        foreach (['cuenta_pendiente', 'reclamo_pendiente', 'lote_para_exportar', 'copia_atrasada'] as $tipo) {
            $this->assertContains($tipo, $tipos);
        }
    }

    public function test_el_administrador_cambia_el_rol_con_cuidado(): void
    {
        $admin = User::factory()->administrador()->create();
        $verificador = User::factory()->verificador()->create(['nombre' => 'Carlos Montes']);
        $verificador->createToken('sesion');

        // Verificador -> administrador: cambia, cierra su sesión y queda en la auditoría
        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/usuarios/{$verificador->id}/rol", ['rol' => 'administrador'])
            ->assertStatus(200);
        $this->assertSame('administrador', $verificador->fresh()->rol);
        $this->assertSame(0, $verificador->tokens()->count());
        $this->assertDatabaseHas('auditoria', ['accion' => 'cambiar_rol', 'usuario_afectado_id' => $verificador->id]);

        // A productor: se le crea su registro de productor
        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/usuarios/{$verificador->id}/rol", ['rol' => 'productor'])
            ->assertStatus(200);
        $this->assertNotNull($verificador->fresh()->productor);

        // No a sí mismo, no al mismo rol, no a un productor con parcelas
        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/usuarios/{$admin->id}/rol", ['rol' => 'productor'])
            ->assertStatus(422)->assertJsonPath('message', 'No puedes cambiar tu propio rol. Pídeselo a otro administrador.');
        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/usuarios/{$verificador->id}/rol", ['rol' => 'productor'])
            ->assertStatus(422);
        [$conParcelas] = $this->productorConLote();
        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/usuarios/{$conParcelas->id}/rol", ['rol' => 'verificador'])
            ->assertStatus(422);
        $this->assertSame('productor', $conParcelas->fresh()->rol);

        // Solo el administrador
        $this->actingAs($conParcelas, 'sanctum')->putJson("/api/administrador/usuarios/{$admin->id}/rol", ['rol' => 'productor'])
            ->assertStatus(403);
    }
}
