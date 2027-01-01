<?php

namespace Tests\Feature\Seguridad;

use App\Models\Cosecha;
use App\Models\EtapaProcesamiento;
use App\Models\PedidoCompra;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\Apoyo\MundoCafe;
use Tests\TestCase;

/**
 * Lo que el verificador firmo y lo que el comprador compro no cambia por
 * detras: ese es el sentido de la trazabilidad.
 */
class IntegridadLotesTest extends TestCase
{
    use MundoCafe, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->armarMundo();
    }

    private function foto(string $lote): array
    {
        $c = Cosecha::with(['inventario', 'verificacion', 'etapasProcesamiento', 'controlesCalidad', 'parcela'])->find($this->m["lote_{$lote}"]->id);

        return json_decode(json_encode($c), true) ?? [];
    }

    public function test_un_lote_verificado_o_vendido_no_cambia_ni_se_borra(): void
    {
        foreach (['verificado', 'exportado', 'entregado'] as $clave) {
            $lote = $this->m["lote_{$clave}"];
            $etapa = EtapaProcesamiento::create(['cosecha_id' => $lote->id, 'etapa' => 'secado', 'fecha' => now()->subDays(20)->toDateString(), 'responsable' => 'Ana']);
            $control = $lote->controlesCalidad()->create(['fecha' => now()->subDays(10)->toDateString(), 'humedad' => 11, 'puntaje_taza' => 84]);
            $antes = $this->foto($clave);
            $datosEtapa = ['cosecha_id' => $lote->id, 'etapa' => 'secado', 'fecha' => now()->subDays(2)->toDateString(), 'responsable' => 'Otro'];
            $datosControl = ['cosecha_id' => $lote->id, 'fecha' => now()->subDays(2)->toDateString(), 'humedad' => 5, 'puntaje_taza' => 99];
            foreach ([
                ['PUT', "/cosechas/{$lote->id}", ['fecha' => now()->subDays(40)->toDateString(), 'cantidad' => 9000, 'variedad_cafe' => 'Geisha']],
                ['DELETE', "/cosechas/{$lote->id}", []],
                ['PUT', "/etapas-procesamiento/{$etapa->id}", $datosEtapa],
                ['DELETE', "/etapas-procesamiento/{$etapa->id}", []],
                ['PUT', "/control-calidad/{$control->id}", $datosControl],
                ['DELETE', "/control-calidad/{$control->id}", []],
                ['POST', '/control-calidad', $datosControl],
            ] as [$metodo, $ruta, $datos]) {
                $r = $this->pedir('ana', $metodo, $ruta, $datos);
                $this->assertSame(422, $r->getStatusCode(), "{$clave}: {$metodo} {$ruta}");
            }
            $this->assertSame($antes, $this->foto($clave), $clave);
        }
    }

    public function test_una_etapa_se_registra_una_sola_vez_por_lote(): void
    {
        $lote = $this->m['lote_nuevo'];
        $ayer = now()->subDay()->toDateString();
        $datos = fn (string $etapa) => ['cosecha_id' => $lote->id, 'etapa' => $etapa, 'fecha' => $ayer, 'responsable' => 'Ana'];
        EtapaProcesamiento::where('cosecha_id', $lote->id)->delete();

        $this->pedir('ana', 'POST', '/etapas-procesamiento', $datos('secado'))->assertStatus(201);
        $this->pedir('ana', 'POST', '/etapas-procesamiento', $datos('secado'))->assertStatus(422);
        $otra = $this->pedir('ana', 'POST', '/etapas-procesamiento', $datos('lavado'))->assertStatus(201)->json('id');
        $this->pedir('ana', 'PUT', "/etapas-procesamiento/{$otra}", $datos('secado'))->assertStatus(422);
        $this->pedir('ana', 'PUT', "/etapas-procesamiento/{$otra}", $datos('lavado'))->assertOk();
        $this->assertSame(2, EtapaProcesamiento::where('cosecha_id', $lote->id)->count());
    }

    public function test_la_parcela_de_un_lote_verificado_no_se_muda(): void
    {
        $p = $this->m['parcela'];
        $igual = ['nombre_parcela' => $p->nombre_parcela, 'ubicacion' => $p->ubicacion, 'poligono' => $p->poligono, 'tamano_terreno' => 2, 'origen_manual' => true,
            'altitud_msnm' => 1500, 'comunidad' => 'Santa Fe', 'municipio' => 'Caranavi', 'provincia' => 'Caranavi', 'departamento' => 'La Paz'];
        $this->pedir('ana', 'PUT', "/parcelas/{$p->id}", ['nombre_parcela' => 'Santa Rosa Alta'] + $igual)->assertOk();
        foreach (['ubicacion' => '-10.5, -66.0', 'tamano_terreno' => 50, 'municipio' => 'Coroico', 'altitud_msnm' => 2000, 'poligono' => [[-10.5, -66], [-10.5, -65.9], [-10.6, -65.9]]] as $campo => $valor) {
            $this->assertSame(422, $this->pedir('ana', 'PUT', "/parcelas/{$p->id}", [$campo => $valor] + $igual)->getStatusCode(), $campo);
        }
        $this->assertSame('-15.83, -67.56', $p->fresh()->ubicacion);
        $this->pedir('ana', 'DELETE', "/parcelas/{$p->id}")->assertStatus(422);
    }

    public function test_el_verificador_puede_destrabar_un_lote_para_corregirlo_pero_no_uno_vendido(): void
    {
        $lote = $this->m['lote_verificado'];
        $ruta = "/verificador/solicitudes/{$lote->verificacion->id}";
        $this->pedir('vera', 'PUT', $ruta, ['estado' => 'observado'])->assertStatus(422); // tiene que decir que corregir
        $this->pedir('vera', 'PUT', $ruta, ['estado' => 'observado', 'observaciones' => 'El peso esta mal'])->assertOk();
        $this->pedir('ana', 'PUT', "/cosechas/{$lote->id}", ['fecha' => now()->subDays(40)->toDateString(), 'cantidad' => 800, 'variedad_cafe' => 'Typica'])->assertOk();

        $vendido = $this->m['lote_exportado'];
        $this->pedir('vera', 'PUT', "/verificador/solicitudes/{$vendido->verificacion->id}", ['estado' => 'rechazado', 'observaciones' => 'No'])->assertStatus(422);
        $this->assertSame('verificado', $vendido->verificacion->fresh()->estado);
    }

    public function test_el_verificador_no_aprueba_algo_distinto_de_lo_que_miro(): void
    {
        $lote = $this->m['lote_pendiente'];
        $ruta = "/verificador/solicitudes/{$lote->verificacion->id}";
        $huella = $this->pedir('vera', 'GET', $ruta)->assertOk()->json('huella');
        $this->assertNotEmpty($huella);

        $this->pedir('ana', 'PUT', "/cosechas/{$lote->id}", ['fecha' => $lote->fecha, 'cantidad' => 5000, 'variedad_cafe' => 'Geisha'])->assertOk();
        $this->pedir('vera', 'PUT', $ruta, ['estado' => 'verificado', 'huella' => $huella])->assertStatus(409)->assertJsonPath('cambio', true);
        $this->assertSame('pendiente', $lote->verificacion->fresh()->estado);

        $nueva = $this->pedir('vera', 'GET', $ruta)->json('huella');
        $this->assertNotSame($huella, $nueva);
        $this->pedir('vera', 'PUT', $ruta, ['estado' => 'verificado', 'huella' => $nueva])->assertOk();
    }

    public function test_el_cafe_que_salio_del_almacen_no_vuelve_a_aparecer(): void
    {
        $lote = $this->m['lote_nuevo'];
        $inventario = "/inventario/{$lote->inventario->id}";
        $queda = fn () => (float) $lote->inventario->fresh()->cantidad_disponible;

        $this->pedir('ana', 'POST', "{$inventario}/salida", ['cantidad' => 900])->assertOk();
        $this->assertSame(20.0, $queda());
        foreach ([21, 20.01, -5, 0] as $mal) {
            $this->assertSame(422, $this->pedir('ana', 'POST', "{$inventario}/salida", ['cantidad' => $mal])->getStatusCode(), (string) $mal);
        }
        $this->pedir('ana', 'PUT', $inventario, ['estado' => 'terminado'])->assertOk();
        $this->assertSame(20.0, $queda());

        // Corregir los kilos mueve el inventario, sin devolver lo que ya salio
        $datos = ['fecha' => $lote->fecha, 'variedad_cafe' => 'Typica'];
        $this->pedir('ana', 'PUT', "/cosechas/{$lote->id}", $datos + ['cantidad' => 1000])->assertOk();
        $this->assertSame(100.0, $queda());
        $this->pedir('ana', 'PUT', "/cosechas/{$lote->id}", $datos + ['cantidad' => 800])->assertStatus(422);
        $this->assertSame(100.0, $queda());
    }

    public function test_un_lote_no_se_exporta_dos_veces_ni_sin_verificar(): void
    {
        $autorizar = $this->formularios()['autorizar exportacion'];
        foreach (['nuevo', 'pendiente', 'observado', 'rechazado', 'exportado', 'entregado'] as $clave) {
            $r = $this->pedir('admin', 'PUT', "/administrador/lotes/{$this->m["lote_{$clave}"]->id}/autorizar-exportacion", $autorizar[3]);
            $this->assertSame(422, $r->getStatusCode(), $clave);
        }
        $this->pedir(...$autorizar)->assertOk();
        $this->pedir(...$autorizar)->assertStatus(422);
    }

    public function test_un_pedido_no_se_pasa_de_lo_que_hay_ni_se_acepta_lo_que_ya_no_esta_verificado(): void
    {
        $codigo = $this->m['lote_verificado']->codigo_trazabilidad; // 920 kg = 20 quintales
        $this->pedir('dario', 'POST', '/comprador/pedidos', ['codigo' => $codigo, 'cantidad_qq' => 21])->assertStatus(422);
        $this->pedir('dario', 'POST', '/comprador/pedidos', ['codigo' => $codigo, 'cantidad_qq' => 20, 'tipo' => null])->assertCreated();
        $this->pedir('dario', 'POST', '/comprador/pedidos', ['codigo' => $codigo, 'cantidad_qq' => 1])->assertStatus(422);
        $this->assertSame(1, PedidoCompra::where('comprador_id', $this->m['c_dario']->id)->count());

        $pedido = $this->m['pedido'];
        $this->pedir('admin', 'PUT', "/administrador/pedidos/{$pedido->id}/responder", ['accion' => 'ofertar', 'precio' => 300, 'cantidad_oferta_qq' => 30])->assertStatus(422);
        $this->m['lote_verificado']->verificacion->update(['estado' => 'observado']);
        $this->pedir('carla', 'PUT', "/comprador/pedidos/{$pedido->id}/aceptar")->assertStatus(422);
        $this->assertSame('ofertado', $pedido->fresh()->estado);
    }

    public function test_la_pagina_publica_no_cuenta_lo_que_el_verificador_le_escribio_al_productor(): void
    {
        $r = $this->pedir(null, 'GET', "/trazabilidad/{$this->m['lote_verificado']->codigo_trazabilidad}")->assertOk();
        $this->assertStringNotContainsString('Nota del verificador', $r->getContent());
        foreach (['"stock_minimo"', '"verificador_id"', 'CI-SECRETO', 'Calle Secreta'] as $privado) {
            $this->assertStringNotContainsString($privado, $r->getContent());
        }
    }
}
