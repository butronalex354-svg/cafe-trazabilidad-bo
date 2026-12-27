<?php

namespace Tests\Feature;

use App\Models\Certificacion;
use App\Models\Cosecha;
use App\Models\Parcela;
use App\Models\Productor;
use App\Models\SolicitudPassword;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Lo propio del cafe boliviano: origen exacto de la parcela, beneficio y
 * pesos del grano, cata SCA, documentos de exportacion, certificaciones,
 * revision de deforestacion, precio al productor y "¿Olvidaste tu contraseña?".
 */
class CafeBolivianoTest extends TestCase
{
    use RefreshDatabase;

    private function productor(): array
    {
        $usuario = User::factory()->create();
        $productor = Productor::create([
            'usuario_id' => $usuario->id, 'nombre_completo' => $usuario->nombre,
            'ci' => '1234567', 'telefono' => '22223333', 'whatsapp' => '71234567', 'direccion' => 'Calle Falsa 123',
        ]);

        return [$usuario, $productor];
    }

    private function lote(Productor $productor, array $parcela = []): Cosecha
    {
        $p = Parcela::create(['productor_id' => $productor->id, 'nombre_parcela' => 'Santa Rosa', 'tamano_terreno' => 2] + $parcela);

        return Cosecha::create(['parcela_id' => $p->id, 'fecha' => now()->subDays(20)->toDateString(), 'cantidad' => 1000, 'variedad_cafe' => 'Caturra']);
    }

    public function test_la_parcela_completa_sola_su_altitud_y_municipio_y_se_puede_corregir_a_mano(): void
    {
        config(['rutas.servicios_externos' => true]);
        Http::fake([
            'api.open-meteo.com/v1/elevation*' => Http::response(['elevation' => [1423.4]]),
            'nominatim.openstreetmap.org/reverse*' => Http::response(['address' => [
                'village' => 'Chuchumpaya', 'city' => 'Municipio Chulumani', 'county' => 'Provincia Sud Yungas', 'state' => 'La Paz', 'country' => 'Bolivia',
            ]]),
        ]);
        [$usuario] = $this->productor();

        $r = $this->actingAs($usuario, 'sanctum')->postJson('/api/parcelas', [
            'nombre_parcela' => 'Santa Rosa', 'ubicacion' => '-16.3985, -67.5215', 'tamano_terreno' => 2,
            'municipio' => 'Esto no se toma', // sin origen_manual, lo pone el sistema
        ])->assertStatus(201);
        $r->assertJsonPath('altitud_msnm', 1423)
            ->assertJsonPath('comunidad', 'Chuchumpaya')
            ->assertJsonPath('municipio', 'Chulumani')
            ->assertJsonPath('provincia', 'Sud Yungas')
            ->assertJsonPath('departamento', 'La Paz');

        // Corregido a mano: se respeta y no se vuelve a calcular
        $id = $r->json('id');
        $this->actingAs($usuario, 'sanctum')->putJson("/api/parcelas/{$id}", [
            'nombre_parcela' => 'Santa Rosa', 'ubicacion' => '-16.3985, -67.5215', 'origen_manual' => true,
            'altitud_msnm' => 1500, 'comunidad' => 'Lecasi', 'municipio' => 'Chulumani', 'provincia' => 'Sud Yungas', 'departamento' => 'La Paz',
        ])->assertStatus(200)->assertJsonPath('altitud_msnm', 1500)->assertJsonPath('comunidad', 'Lecasi');
    }

    public function test_beneficio_guarda_el_tipo_y_no_acepta_pesos_imposibles(): void
    {
        [$usuario, $productor] = $this->productor();
        $lote = $this->lote($productor);

        // El pergamino no puede pesar mas que la cereza, ni el oro mas que el pergamino
        $this->actingAs($usuario, 'sanctum')->putJson("/api/cosechas/{$lote->id}/beneficio", ['kg_pergamino' => 1200])->assertStatus(422);
        $this->actingAs($usuario, 'sanctum')->putJson("/api/cosechas/{$lote->id}/beneficio", ['kg_pergamino' => 200, 'kg_oro' => 250])->assertStatus(422);
        $this->actingAs($usuario, 'sanctum')->putJson("/api/cosechas/{$lote->id}/beneficio", ['tipo_proceso' => 'tostado'])->assertStatus(422);

        $this->actingAs($usuario, 'sanctum')->putJson("/api/cosechas/{$lote->id}/beneficio", [
            'tipo_proceso' => 'lavado', 'kg_pergamino' => 200, 'kg_oro' => 160,
        ])->assertStatus(200)->assertJsonPath('tipo_proceso', 'lavado')->assertJsonPath('kg_oro', 160);

        // Lote ajeno: no se encuentra
        [$otro] = $this->productor();
        $this->actingAs($otro, 'sanctum')->putJson("/api/cosechas/{$lote->id}/beneficio", ['tipo_proceso' => 'natural'])->assertStatus(404);
    }

    public function test_trillado_es_una_etapa_del_beneficio(): void
    {
        [$usuario, $productor] = $this->productor();
        $lote = $this->lote($productor);

        $this->actingAs($usuario, 'sanctum')->postJson('/api/etapas-procesamiento', [
            'cosecha_id' => $lote->id, 'etapa' => 'trillado', 'fecha' => now(config('app.zona_local'))->toDateString(), 'responsable' => 'Juan Mamani',
        ])->assertStatus(201);
    }

    public function test_control_de_calidad_guarda_la_cata_sca(): void
    {
        [$usuario, $productor] = $this->productor();
        $lote = $this->lote($productor);
        $base = ['cosecha_id' => $lote->id, 'fecha' => now(config('app.zona_local'))->toDateString(), 'humedad' => 11, 'defectos' => 3, 'clasificacion' => 'exportacion'];

        $this->actingAs($usuario, 'sanctum')->postJson('/api/control-calidad', $base + ['puntaje_taza' => 104])->assertStatus(422);
        $this->actingAs($usuario, 'sanctum')->postJson('/api/control-calidad', $base + ['criba' => 25])->assertStatus(422);

        $this->actingAs($usuario, 'sanctum')->postJson('/api/control-calidad', $base + [
            'puntaje_taza' => 86.25, 'notas_cata' => 'Chocolate, cítricos, panela', 'criba' => 16,
        ])->assertStatus(201)->assertJsonPath('notas_cata', 'Chocolate, cítricos, panela');

        $this->app['auth']->forgetGuards();
        $this->getJson("/api/trazabilidad/{$lote->codigo_trazabilidad}")
            ->assertJsonPath('controles_calidad.0.puntaje_taza', 86.25)
            ->assertJsonPath('controles_calidad.0.criba', 16);
    }

    public function test_documentos_de_exportacion_solo_los_publicos_se_descargan_desde_el_qr(): void
    {
        Storage::fake('public');
        [, $productor] = $this->productor();
        $lote = $this->lote($productor);
        $admin = User::factory()->administrador()->create();

        $fito = $this->actingAs($admin, 'sanctum')->post("/api/administrador/lotes/{$lote->id}/documentos", [
            'tipo' => 'fitosanitario', 'numero' => 'FITO-2026-0001', 'fecha_emision' => now(config('app.zona_local'))->toDateString(), 'publico' => '1',
            'archivo' => UploadedFile::fake()->create('fitosanitario.pdf', 200, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(201);
        $fito->assertJsonPath('entidad', 'SENASAG'); // la entidad de cada documento se pone sola
        $this->assertArrayNotHasKey('archivo', $fito->json()); // la ruta del archivo nunca sale

        $aduana = $this->actingAs($admin, 'sanctum')->post("/api/administrador/lotes/{$lote->id}/documentos", [
            'tipo' => 'declaracion_aduana', 'archivo' => UploadedFile::fake()->create('dex.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(201);

        // Un ejecutable no se acepta
        $this->actingAs($admin, 'sanctum')->post("/api/administrador/lotes/{$lote->id}/documentos", [
            'tipo' => 'otro', 'nombre' => 'X', 'archivo' => UploadedFile::fake()->create('virus.exe', 10),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->app['auth']->forgetGuards();
        $codigo = $lote->codigo_trazabilidad;
        $this->getJson("/api/trazabilidad/{$codigo}")->assertJsonCount(2, 'documentos');
        $this->get("/api/trazabilidad/{$codigo}/documentos/{$fito->json('id')}")->assertStatus(200);
        $this->getJson("/api/trazabilidad/{$codigo}/documentos/{$aduana->json('id')}")->assertStatus(404);
        // El productor no puede usar las rutas del administrador
        [$usuario] = $this->productor();
        $this->actingAs($usuario, 'sanctum')->getJson("/api/administrador/documentos/{$aduana->json('id')}/archivo")->assertStatus(403);

        $this->actingAs($admin, 'sanctum')->deleteJson("/api/administrador/documentos/{$fito->json('id')}")->assertStatus(200);
        $this->assertDatabaseCount('documento_exportacion', 1);
    }

    public function test_certificaciones_del_productor_se_ven_en_el_qr_vigentes_o_vencidas(): void
    {
        Storage::fake('public');
        [$usuario, $productor] = $this->productor();
        $lote = $this->lote($productor);

        $this->actingAs($usuario, 'sanctum')->postJson('/api/productor/certificaciones', ['tipo' => 'organico'])->assertStatus(422);
        $organico = $this->actingAs($usuario, 'sanctum')->post('/api/productor/certificaciones', [
            'tipo' => 'organico', 'entidad' => 'BOLICERT', 'codigo' => 'BC-123', 'vence_el' => now()->addYear()->toDateString(),
            'archivo' => UploadedFile::fake()->create('organico.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(201);
        $organico->assertJsonPath('vigente', true)->assertJsonPath('tiene_archivo', true);
        $this->actingAs($usuario, 'sanctum')->postJson('/api/productor/certificaciones', [
            'tipo' => 'comercio_justo', 'entidad' => 'Fairtrade', 'vence_el' => now()->subMonth()->toDateString(),
        ])->assertStatus(201)->assertJsonPath('vigente', false);

        $this->app['auth']->forgetGuards();
        $qr = $this->getJson("/api/trazabilidad/{$lote->codigo_trazabilidad}")->assertStatus(200);
        $this->assertCount(2, $qr->json('parcela.productor.certificaciones'));
        $this->get("/api/trazabilidad/{$lote->codigo_trazabilidad}/certificaciones/{$organico->json('id')}")->assertStatus(200);

        // La certificacion de otro productor no se descarga desde este lote
        [, $otro] = $this->productor();
        $ajena = Certificacion::create(['productor_id' => $otro->id, 'tipo' => 'organico', 'entidad' => 'X', 'archivo' => 'certificaciones/x.pdf']);
        $this->getJson("/api/trazabilidad/{$lote->codigo_trazabilidad}/certificaciones/{$ajena->id}")->assertStatus(404);
    }

    public function test_la_pagina_del_qr_no_muestra_el_ci_ni_la_direccion_y_el_precio_solo_si_se_eligio(): void
    {
        [, $productor] = $this->productor();
        $lote = $this->lote($productor);
        $lote->verificacion()->create(['estado' => 'verificado', 'fecha_solicitud' => now()]);
        $admin = User::factory()->administrador()->create();
        $destino = ['pais_destino' => 'Chile', 'ciudad_destino' => 'Santiago', 'comprador' => 'Café Andes SpA', 'medio_transporte' => 'camion'];

        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/lotes/{$lote->id}/autorizar-exportacion", $destino + [
            'precio_productor_bs' => 1250, 'mostrar_precio' => false,
        ])->assertStatus(200);

        $this->app['auth']->forgetGuards();
        $qr = $this->getJson("/api/trazabilidad/{$lote->codigo_trazabilidad}")->assertStatus(200);
        $p = $qr->json('parcela.productor');
        $this->assertSame('71234567', $p['whatsapp']);
        foreach (['ci', 'direccion', 'telefono'] as $privado) {
            $this->assertArrayNotHasKey($privado, $p);
        }
        $this->assertArrayNotHasKey('precio_productor_bs', $qr->json('exportacion'));

        $lote->exportacion->update(['mostrar_precio' => true]);
        $this->getJson("/api/trazabilidad/{$lote->codigo_trazabilidad}")->assertJsonPath('exportacion.precio_productor_bs', 1250);
    }

    public function test_el_verificador_revisa_la_deforestacion_solo_con_el_borde_dibujado(): void
    {
        [$usuario, $productor] = $this->productor();
        $sinBorde = Parcela::create(['productor_id' => $productor->id, 'nombre_parcela' => 'Sin borde', 'ubicacion' => '-16.39, -67.52']);
        $conBorde = Parcela::create(['productor_id' => $productor->id, 'nombre_parcela' => 'Con borde', 'poligono' => [[-16.39, -67.52], [-16.39, -67.51], [-16.40, -67.51]]]);
        $verificador = User::factory()->verificador()->create();

        $this->actingAs($usuario, 'sanctum')->putJson("/api/verificador/parcelas/{$conBorde->id}/deforestacion", ['resultado' => 'sin_deforestacion'])->assertStatus(403);
        $this->actingAs($verificador, 'sanctum')->putJson("/api/verificador/parcelas/{$sinBorde->id}/deforestacion", ['resultado' => 'sin_deforestacion'])->assertStatus(422);
        $this->actingAs($verificador, 'sanctum')->putJson("/api/verificador/parcelas/{$conBorde->id}/deforestacion", ['resultado' => 'sin_deforestacion'])
            ->assertStatus(200)
            ->assertJsonPath('parcela.deforestacion', 'sin_deforestacion')
            ->assertJsonPath('parcela.deforestacion_revisada_por', $verificador->id);
    }

    public function test_olvide_mi_contrasena_avisa_al_administrador_sin_revelar_que_correos_existen(): void
    {
        $persona = User::factory()->create(['email' => 'juan@cafe.bo']);
        $admin = User::factory()->administrador()->create(['password' => 'Admin12345']);

        $existe = $this->postJson('/api/password/olvide', ['email' => 'juan@cafe.bo'])->assertStatus(200)->json('message');
        $noExiste = $this->postJson('/api/password/olvide', ['email' => 'nadie@cafe.bo'])->assertStatus(200)->json('message');
        $this->assertSame($existe, $noExiste);
        // Insistir no crea mas pedidos
        $this->postJson('/api/password/olvide', ['email' => 'juan@cafe.bo'])->assertStatus(200);
        $this->assertSame(1, SolicitudPassword::count());

        // Le aparece al administrador en la campana y en la lista de usuarios
        $this->actingAs($admin, 'sanctum')->getJson('/api/notificaciones')->assertJsonFragment(['tipo' => 'password_olvidada']);
        $usuarios = collect($this->actingAs($admin, 'sanctum')->getJson('/api/administrador/usuarios')->json());
        $this->assertNotNull($usuarios->firstWhere('id', $persona->id)['pidio_password']);

        // Al ponerle una contraseña temporal, el pedido queda atendido
        $this->actingAs($admin, 'sanctum')->putJson("/api/administrador/usuarios/{$persona->id}/password", [
            'password' => 'Temporal123', 'password_confirmation' => 'Temporal123', 'password_admin' => 'Admin12345',
        ])->assertStatus(200);
        $this->assertNotNull(SolicitudPassword::first()->atendida_el);
    }
}
