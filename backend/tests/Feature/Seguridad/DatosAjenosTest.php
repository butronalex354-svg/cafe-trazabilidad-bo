<?php

namespace Tests\Feature\Seguridad;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\Apoyo\MundoCafe;
use Tests\TestCase;

/**
 * Nadie ve ni toca lo de otro: las mismas pantallas y botones de Ana y de
 * Carla, usados por Beto y por Dario (mismo rol, otra persona).
 */
class DatosAjenosTest extends TestCase
{
    use MundoCafe, RefreshDatabase;

    private const EL_OTRO = ['ana' => 'beto', 'carla' => 'dario'];

    /** Estas no llevan nada ajeno: cada uno crea lo suyo. */
    private const PROPIAS = ['mi cuenta de comprador', 'mis preferencias', 'mi contrasena', 'salir', 'mi perfil', 'crear parcela', 'subir certificacion', 'idioma', 'crear aviso', 'guardar cafe', 'quitar guardado'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->armarMundo();
    }

    private function fotografiaDeLaBase(): string
    {
        $tablas = ['parcela', 'cosecha', 'inventario', 'verificacion', 'controlcalidad', 'etapaprocesamiento', 'observacion', 'diagnostico', 'alerta', 'certificacion', 'productor',
            'comprador', 'pedido_compra', 'aviso_cafe', 'cafe_guardado', 'reclamo', 'exportacion', 'envio', 'foto_entrega', 'documento_exportacion', 'usuario'];

        return json_encode(array_map(fn ($t) => DB::table($t)->orderBy('id')->get(), $tablas));
    }

    public function test_no_se_puede_cambiar_ni_borrar_lo_de_otra_persona(): void
    {
        $antes = $this->fotografiaDeLaBase();
        $probadas = 0;
        foreach ($this->formularios() as $nombre => [$quien, $metodo, $ruta, $datos]) {
            if (! isset(self::EL_OTRO[$quien]) || in_array($nombre, self::PROPIAS, true)) {
                continue;
            }
            $otro = self::EL_OTRO[$quien];
            $r = $this->pedir($otro, $metodo, $ruta, $datos);
            $this->assertContains($r->getStatusCode(), [403, 404, 422], "{$otro} pudo usar \"{$nombre}\" con lo de {$quien}: " . substr((string) $r->getContent(), 0, 300));
            $this->assertSame($antes, $this->fotografiaDeLaBase(), "{$otro} cambio algo de {$quien} con \"{$nombre}\"");
            $probadas++;
        }
        $this->assertGreaterThan(30, $probadas);
    }

    public function test_no_se_puede_ver_lo_de_otra_persona(): void
    {
        $secretos = ['CI-SECRETO-ana', 'Calle Secreta de ana', 'Nota secreta de Ana', 'Mensaje secreto de Carla', 'Casa secreta de Carla', 'Reclamo secreto', 'carla@prueba.test', 'ana@prueba.test', 'Chofer Secreto', 'PREC-777', str_repeat('a', 40)];
        foreach ($this->lecturas() as [$quien, $ruta, $filtros]) {
            if (! isset(self::EL_OTRO[$quien])) {
                continue;
            }
            $r = $this->pedir(self::EL_OTRO[$quien], 'GET', $ruta . ($filtros ? '?' . http_build_query($filtros) : ''));
            $conNumero = preg_match('#/\d+#', $ruta);
            $this->assertContains($r->getStatusCode(), $conNumero ? [404] : [200], "GET {$ruta}");
            $texto = json_encode(json_decode((string) $r->getContent()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            foreach ($secretos as $secreto) {
                $this->assertStringNotContainsString($secreto, $texto, 'A ' . self::EL_OTRO[$quien] . " se le ve \"{$secreto}\" en {$ruta}");
            }
        }
    }

    public function test_lo_publico_no_muestra_datos_privados_de_nadie(): void
    {
        $secretos = ['CI-SECRETO', 'Calle Secreta', '22223333', 'prueba.test', 'secreto de', 'secreta de', 'Reclamo secreto', 'Chofer Secreto', 'SEC-999', 'PREC-777', 'Empresa carla', str_repeat('a', 40), 'documentos_privados', 'password'];
        foreach (['verificado', 'exportado', 'entregado', 'nuevo', 'rechazado'] as $clave) {
            $codigo = $this->m["lote_{$clave}"]->codigo_trazabilidad;
            foreach (["/trazabilidad/{$codigo}", "/trazabilidad/{$codigo}/seguimiento", '/catalogo', '/catalogo?mapa=1', '/catalogo/filtros'] as $ruta) {
                $texto = json_encode($this->pedir(null, 'GET', $ruta)->assertOk()->json(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                foreach ($secretos as $secreto) {
                    $this->assertStringNotContainsString($secreto, $texto, "Sin cuenta se ve \"{$secreto}\" en {$ruta} ({$clave})");
                }
            }
        }
        // El papel que no se marco como publico no se baja con el QR
        $codigo = $this->m['lote_exportado']->codigo_trazabilidad;
        $this->pedir(null, 'GET', "/trazabilidad/{$codigo}/documentos/{$this->m['documento']->id}")->assertStatus(404);
        // Ni aunque se pida con el codigo de otro lote
        $this->m['documento']->update(['publico' => true]);
        $this->pedir(null, 'GET', "/trazabilidad/{$this->m['lote_verificado']->codigo_trazabilidad}/documentos/{$this->m['documento']->id}")->assertStatus(404);
        $this->pedir(null, 'GET', "/trazabilidad/{$codigo}/documentos/{$this->m['documento']->id}")->assertOk();
    }

    public function test_ninguna_respuesta_trae_contrasenas_ni_tokens_ni_rutas_de_archivos(): void
    {
        $clave = $this->m['admin']->fresh()->getAuthPassword();
        foreach ($this->lecturas() as [$quien, $ruta]) {
            $r = $this->pedir($quien, 'GET', $ruta);
            $texto = str_replace('\\/', '/', (string) $r->getContent());
            $this->assertStringNotContainsString($clave, $texto, $ruta);
            $this->assertDoesNotMatchRegularExpression('/"(password|google_id|remember_token|archivo)"\s*:/', $texto, "{$ruta} muestra un campo interno");
            $this->assertStringNotContainsString('documentos_privados', $texto, $ruta);
            if (! str_ends_with($ruta, '/enlace-chofer')) {
                $this->assertDoesNotMatchRegularExpression('/"(token_chofer|token)"\s*:/', $texto, "{$ruta} muestra un token");
            }
        }
    }

    public function test_no_se_puede_mandar_campos_de_mas_para_ganar_permisos(): void
    {
        $extra = ['id' => 999, 'rol' => 'administrador', 'estado' => 'aprobado', 'google_id' => 'x', 'email' => 'hacker@prueba.test', 'password' => 'hacker12345', 'usuario_id' => $this->m['admin']->id, 'productor_id' => $this->m['p_ana']->id,
            'verificador_id' => $this->m['vera']->id, 'deforestacion' => 'sin_deforestacion', 'ph_suelo' => 6, 'codigo_trazabilidad' => 'FALSO-1', 'rendimiento_kg_ha' => 1, 'comprador_id' => $this->m['c_carla']->id, 'precio' => 1, 'puntaje_comprador' => 100];

        $this->pedir('beto', 'PUT', '/me', ['nombre' => 'Beto', 'telefono' => '71234567'] + $extra)->assertOk();
        $this->pedir('beto', 'PUT', '/me/preferencias', ['notificar_plagas' => true, 'notificar_stock' => true] + $extra)->assertOk();
        $this->pedir('beto', 'PUT', '/productor/perfil', ['nombre_completo' => 'Beto', 'ci' => '1', 'telefono' => '71234567', 'direccion' => 'X'] + $extra)->assertOk();
        $beto = $this->m['beto']->fresh();
        $this->assertSame(['productor', 'aprobado', 'beto@prueba.test', null], [$beto->rol, $beto->estado, $beto->email, $beto->google_id]);
        $this->assertTrue(password_verify(self::CLAVE, $beto->password));
        $this->assertSame($beto->id, (int) $this->m['p_beto']->fresh()->usuario_id);

        $parcela = $this->pedir('beto', 'POST', '/parcelas', ['nombre_parcela' => 'Nueva'] + $extra)->assertStatus(201);
        $this->assertDatabaseHas('parcela', ['id' => $parcela->json('id'), 'productor_id' => $this->m['p_beto']->id, 'deforestacion' => null, 'ph_suelo' => null, 'verificador_id' => null]);
        $lote = $this->pedir('beto', 'POST', '/cosechas', ['parcela_id' => $this->m['parcela_beto']->id, 'fecha' => now()->subDay()->toDateString(), 'cantidad' => 10, 'variedad_cafe' => 'Typica'] + $extra)->assertStatus(201);
        $this->assertStringStartsWith('LOTE-', $lote->json('codigo_trazabilidad'));

        // Registrarse pidiendo ser administrador no sirve
        foreach ([['tipo' => 'comprador', 'pais' => 'Chile'], ['ci' => '1', 'direccion' => 'X'], ['trabajo' => 'verificador', 'acreditacion' => 'Q'], ['trabajo' => 'administrador', 'ci' => '1', 'direccion' => 'X']] as $i => $d) {
            $this->pedir(null, 'POST', '/register', $d + ['nombre' => 'X', 'email' => "x{$i}@prueba.test", 'password' => 'cafe12345', 'password_confirmation' => 'cafe12345', 'telefono' => '71234567', 'rol' => 'administrador', 'estado' => 'aprobado'])->assertStatus(201);
        }
        $this->assertSame(2, \App\Models\User::where('rol', 'administrador')->count());

        $pedido = $this->pedir('dario', 'POST', '/comprador/pedidos', ['codigo' => $this->m['lote_verificado']->codigo_trazabilidad, 'cantidad_qq' => 1] + $extra)->assertStatus(201);
        $this->assertDatabaseHas('pedido_compra', ['id' => $pedido->json('pedido.id'), 'comprador_id' => $this->m['c_dario']->id, 'estado' => 'pendiente', 'precio' => null]);
    }
}
