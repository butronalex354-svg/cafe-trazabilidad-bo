<?php

namespace Tests\Feature;

use App\Models\Cosecha;
use App\Models\Parcela;
use App\Models\Productor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VerificacionExportacionTest extends TestCase
{
    use RefreshDatabase;

    private function crearLote(): array
    {
        $usuarioProductor = User::factory()->create();
        $productor = Productor::create(['usuario_id' => $usuarioProductor->id, 'nombre_completo' => $usuarioProductor->nombre]);
        $parcela = Parcela::create(['productor_id' => $productor->id, 'nombre_parcela' => 'Parcela', 'tamano_terreno' => 1]);
        $cosecha = Cosecha::create([
            'parcela_id' => $parcela->id,
            'fecha' => now()->toDateString(),
            'cantidad' => 80,
            'variedad_cafe' => 'Caturra',
        ]);

        return [$usuarioProductor, $cosecha];
    }

    public function test_flujo_completo_solicitar_verificar_y_autorizar_exportacion(): void
    {
        [$usuarioProductor, $cosecha] = $this->crearLote();
        $verificador = User::factory()->verificador()->create();
        $administrador = User::factory()->administrador()->create();

        // El productor solicita verificacion de su lote.
        $this->actingAs($usuarioProductor, 'sanctum')
            ->postJson("/api/cosechas/{$cosecha->id}/solicitar-verificacion")
            ->assertStatus(201);

        $verificacion = $cosecha->verificacion()->first();
        $this->assertSame('pendiente', $verificacion->estado);

        // El verificador la aprueba.
        $this->actingAs($verificador, 'sanctum')
            ->putJson("/api/verificador/solicitudes/{$verificacion->id}", ['estado' => 'verificado'])
            ->assertStatus(200);

        // Ahora el administrador puede ver el lote listo para exportar y autorizarlo.
        $this->actingAs($administrador, 'sanctum')
            ->getJson('/api/administrador/lotes-para-exportar')
            ->assertStatus(200)
            ->assertJsonFragment(['id' => $cosecha->id]);

        // Sin decir a donde va, no se autoriza
        $this->actingAs($administrador, 'sanctum')
            ->putJson("/api/administrador/lotes/{$cosecha->id}/autorizar-exportacion")
            ->assertStatus(422);
        $this->assertDatabaseMissing('inventario', ['cosecha_id' => $cosecha->id, 'estado' => 'exportado']);

        $this->actingAs($administrador, 'sanctum')
            ->putJson("/api/administrador/lotes/{$cosecha->id}/autorizar-exportacion", self::DESTINO)
            ->assertStatus(200);

        $this->assertDatabaseHas('inventario', [
            'cosecha_id' => $cosecha->id,
            'estado' => 'exportado',
        ]);
        $this->assertDatabaseHas('exportacion', ['cosecha_id' => $cosecha->id, 'pais_destino' => 'Alemania', 'medio_transporte' => 'barco']);
    }

    private const DESTINO = [
        'pais_destino' => 'Alemania', 'ciudad_destino' => 'Hamburgo', 'comprador' => 'Tostaduría Ejemplo GmbH',
        'medio_transporte' => 'barco', 'numero_guia' => 'MSCU1234567',
        'enlace_seguimiento' => 'https://www.msc.com/track-a-shipment', 'lat_destino' => 53.5511, 'lng_destino' => 9.9937,
    ];

    private function loteExportado(): Cosecha
    {
        [$usuarioProductor, $cosecha] = $this->crearLote();
        $verificador = User::factory()->verificador()->create();
        $administrador = User::factory()->administrador()->create();
        $this->actingAs($usuarioProductor, 'sanctum')->postJson("/api/cosechas/{$cosecha->id}/solicitar-verificacion");
        $verificacion = $cosecha->verificacion()->first();
        $this->actingAs($verificador, 'sanctum')->putJson("/api/verificador/solicitudes/{$verificacion->id}", ['estado' => 'verificado']);
        $this->actingAs($administrador, 'sanctum')
            ->putJson("/api/administrador/lotes/{$cosecha->id}/autorizar-exportacion", self::DESTINO)->assertStatus(200);

        return $cosecha;
    }

    public function test_el_envio_guarda_el_lugar_y_el_punto_gps_y_la_pagina_publica_muestra_la_ruta_sin_el_comprador(): void
    {
        $cosecha = $this->loteExportado();
        $administrador = User::where('rol', 'administrador')->first();

        $this->actingAs($administrador, 'sanctum')->postJson("/api/administrador/lotes/{$cosecha->id}/envio", [
            'estado' => 'en_transito', 'fecha' => now()->toDateString(), 'lugar' => 'Puerto de Arica, Chile', 'lat' => -18.4783, 'lng' => -70.3126,
        ])->assertStatus(201);
        // si manda la latitud tiene que mandar la longitud
        $this->actingAs($administrador, 'sanctum')->postJson("/api/administrador/lotes/{$cosecha->id}/envio", [
            'estado' => 'en_aduana', 'fecha' => now()->toDateString(), 'lat' => -18.4783,
        ])->assertStatus(422);

        $this->app['auth']->forgetGuards();
        $publica = $this->getJson("/api/trazabilidad/{$cosecha->codigo_trazabilidad}")->assertStatus(200);
        $publica->assertJsonPath('exportacion.pais_destino', 'Alemania')
            ->assertJsonPath('exportacion.lat_destino', 53.5511)
            ->assertJsonPath('envios.0.lugar', 'Puerto de Arica, Chile')
            // el puerto, que es publico; el punto exacto que marco la cooperativa no sale
            ->assertJsonPath('envios.0.lat', -18.47382);
        $this->assertArrayNotHasKey('comprador', $publica->json('exportacion'));
    }

    public function test_el_enlace_de_seguimiento_tiene_que_ser_una_direccion_web(): void
    {
        [$usuarioProductor, $cosecha] = $this->crearLote();
        $verificador = User::factory()->verificador()->create();
        $administrador = User::factory()->administrador()->create();
        $this->actingAs($usuarioProductor, 'sanctum')->postJson("/api/cosechas/{$cosecha->id}/solicitar-verificacion");
        $verificacion = $cosecha->verificacion()->first();
        $this->actingAs($verificador, 'sanctum')->putJson("/api/verificador/solicitudes/{$verificacion->id}", ['estado' => 'verificado']);

        $this->actingAs($administrador, 'sanctum')
            ->putJson("/api/administrador/lotes/{$cosecha->id}/autorizar-exportacion", ['enlace_seguimiento' => 'javascript:alert(1)'] + self::DESTINO)
            ->assertStatus(422);
    }

    public function test_no_se_puede_exportar_un_lote_que_no_fue_verificado(): void
    {
        [, $cosecha] = $this->crearLote();
        $administrador = User::factory()->administrador()->create();

        $this->actingAs($administrador, 'sanctum')
            ->putJson("/api/administrador/lotes/{$cosecha->id}/autorizar-exportacion")
            ->assertStatus(422);
    }

    public function test_lote_rechazado_no_se_puede_reenviar_a_verificacion(): void
    {
        [$usuarioProductor, $cosecha] = $this->crearLote();
        $verificador = User::factory()->verificador()->create();

        $this->actingAs($usuarioProductor, 'sanctum')
            ->postJson("/api/cosechas/{$cosecha->id}/solicitar-verificacion")
            ->assertStatus(201);

        $verificacion = $cosecha->verificacion()->first();

        $this->actingAs($verificador, 'sanctum')
            ->putJson("/api/verificador/solicitudes/{$verificacion->id}", ['estado' => 'rechazado'])
            ->assertStatus(422); // tiene que decir por que

        $this->actingAs($verificador, 'sanctum')
            ->putJson("/api/verificador/solicitudes/{$verificacion->id}", ['estado' => 'rechazado', 'observaciones' => 'Los datos no son de este lote.'])
            ->assertStatus(200);

        $this->actingAs($usuarioProductor, 'sanctum')
            ->postJson("/api/cosechas/{$cosecha->id}/solicitar-verificacion")
            ->assertStatus(422);
    }

    public function test_solo_el_rol_verificador_puede_resolver_solicitudes(): void
    {
        [$usuarioProductor, $cosecha] = $this->crearLote();

        $this->actingAs($usuarioProductor, 'sanctum')
            ->postJson("/api/cosechas/{$cosecha->id}/solicitar-verificacion")
            ->assertStatus(201);

        $verificacion = $cosecha->verificacion()->first();

        // El propio productor (no es verificador) no puede resolver.
        $this->actingAs($usuarioProductor, 'sanctum')
            ->putJson("/api/verificador/solicitudes/{$verificacion->id}", ['estado' => 'verificado'])
            ->assertStatus(403);
    }

    public function test_solo_el_rol_administrador_puede_autorizar_exportacion(): void
    {
        [$usuarioProductor, $cosecha] = $this->crearLote();

        $this->actingAs($usuarioProductor, 'sanctum')
            ->putJson("/api/administrador/lotes/{$cosecha->id}/autorizar-exportacion")
            ->assertStatus(403);
    }
}
