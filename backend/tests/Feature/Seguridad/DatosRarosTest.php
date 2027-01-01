<?php

namespace Tests\Feature\Seguridad;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Apoyo\MundoCafe;
use Tests\TestCase;

/**
 * Cada campo de cada formulario recibe basura: listas, numeros gigantes, textos
 * enormes, codigo malicioso, fechas que no existen, letras rotas. El sistema
 * puede aceptar o rechazar, pero nunca romperse (error 500) ni ejecutar nada.
 */
class DatosRarosTest extends TestCase
{
    use MundoCafe, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->armarMundo();
    }

    /** @return array<string, mixed> */
    private static function basura(): array
    {
        return [
            'nada' => null, 'vacio' => '', 'espacios' => '   ', 'lista vacia' => [], 'lista' => ['x'], 'lista de listas' => [['a' => ['b' => 1]]], 'objeto' => ['lat' => 1],
            'verdadero' => true, 'negativo' => -1, 'cero' => 0, 'decimal' => 1.23456789, 'grande' => 99999999, 'gigante' => 999999999999999, 'enorme' => '1e308', 'infinito' => '1e400', 'numero raro' => '1e5', 'NaN' => 'NaN',
            'texto' => 'texto', 'largo' => str_repeat('x', 256), 'larguisimo' => str_repeat('ñ', 70000), 'emoji' => str_repeat('😀', 60), 'nulo escondido' => "abc\0def", 'control' => "\x01\x02\x1b[31m",
            'sql' => "' OR 1=1; DROP TABLE usuario; -- ", 'html' => '<script>alert(1)</script>', 'plantilla' => '{{7*7}} ${7*7} :lote :attribute', 'comodines' => '%_%\\',
            'fecha cero' => '0000-00-00', 'fecha falsa' => '2026-02-31', 'fecha lejana' => '9999-12-31', 'fecha antigua' => '0001-01-01', 'fecha corrida' => '+1 year', 'direccion' => 'javascript:alert(1)', 'subir carpeta' => '../../.env',
        ];
    }

    private static function mensaje($r): string
    {
        return substr((string) (json_decode((string) $r->getContent(), true)['message'] ?? ''), 0, 160);
    }

    /** El 502 del clima no es una falla: avisa que el servicio de afuera no contesto */
    private static function seRompio($r): bool
    {
        return $r->getStatusCode() >= 500 && ! ($r->getStatusCode() === 502 && str_contains(self::mensaje($r), 'clima'));
    }

    public static function roles(): array
    {
        return ['sin cuenta' => [null], 'productor' => ['ana'], 'verificador' => ['vera'], 'administrador' => ['admin'], 'comprador' => ['compradores']];
    }

    #[DataProvider('roles')]
    public function test_ningun_formulario_se_rompe_con_basura(?string $rol): void
    {
        $fallas = [];
        $veces = 0;
        $usuarios = DB::table('usuario')->count();
        foreach ($this->formularios() as $nombre => [$quien, $metodo, $ruta, $datos]) {
            if (($rol === 'compradores' ? in_array($quien, ['carla', 'dario'], true) : $quien === $rol) === false) {
                continue;
            }
            foreach (array_keys($datos) as $campo) {
                foreach (self::basura() as $tipo => $valor) {
                    DB::beginTransaction();
                    $r = $this->pedir($quien, $metodo, $ruta, array_merge($datos, [$campo => $valor]));
                    if ($r->getStatusCode() >= 500) {
                        $fallas[] = "{$nombre}.{$campo} con \"{$tipo}\": " . self::mensaje($r);
                    }
                    DB::rollBack();
                    $veces++;
                }
            }
            // Todo el formulario vacio, y el formulario entero que no es un formulario
            foreach ([[], ['x' => ['y']], array_map(fn () => ['x'], $datos)] as $todo) {
                DB::beginTransaction();
                $r = $this->pedir($quien, $metodo, $ruta, $todo);
                if ($r->getStatusCode() >= 500) {
                    $fallas[] = "{$nombre} con todo " . json_encode($todo) . ': ' . self::mensaje($r);
                }
                DB::rollBack();
            }
        }
        $this->assertGreaterThan(50, $veces);
        $this->assertSame([], $fallas, count($fallas) . " de {$veces} rompieron el sistema");
        $this->assertSame($usuarios, DB::table('usuario')->count());
    }

    public function test_ningun_filtro_ni_numero_de_la_direccion_rompe_el_sistema(): void
    {
        $fallas = [];
        foreach ($this->lecturas() as [$quien, $ruta, $filtros]) {
            foreach (array_keys($filtros) as $campo) {
                foreach (self::basura() as $tipo => $valor) {
                    if ($valor === null || $tipo === 'larguisimo') {
                        continue; // no cabe en una direccion
                    }
                    $r = $this->pedir($quien, 'GET', $ruta . '?' . http_build_query(array_merge($filtros, [$campo => $valor])));
                    if (self::seRompio($r)) {
                        $fallas[] = "{$ruta} ?{$campo} con \"{$tipo}\": " . self::mensaje($r);
                    }
                }
            }
        }
        foreach (Route::getRoutes() as $r) {
            if (! str_starts_with($r->uri(), 'api/') || ! str_contains($r->uri(), '{') || in_array($r->uri(), ['api/documentation', 'api/oauth2-callback'], true)) {
                continue;
            }
            $rol = collect($r->gatherMiddleware())->first(fn ($g) => is_string($g) && str_starts_with($g, 'rol:'));
            $quien = ['rol:productor' => 'ana', 'rol:comprador' => 'carla', 'rol:verificador' => 'vera', 'rol:administrador' => 'admin'][$rol] ?? null;
            foreach (['0', '-1', 'abc', '1.5', '99999999999999999999999', '1%20OR%201=1', '%F0%9F%98%80', '%00', '%C3%28', '..%2f..%2f.env'] as $malo) {
                $metodo = $r->methods()[0];
                $x = $this->pedir($quien, $metodo, '/' . preg_replace('/\{[^}]+\}/', $malo, substr($r->uri(), 4)));
                if (self::seRompio($x)) {
                    $fallas[] = "{$metodo} {$r->uri()} con {$malo}: " . self::mensaje($x);
                }
            }
        }
        $this->assertSame([], $fallas);
    }

    public function test_letras_rotas_y_json_roto_no_rompen_el_sistema(): void
    {
        $fallas = [];
        foreach ($this->formularios() as $nombre => [$quien, $metodo, $ruta, $datos]) {
            $cabeceras = ['HTTP_ACCEPT' => 'application/json'] + ($quien ? ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->m[$quien]->createToken('x')->plainTextToken] : []);
            $this->app['auth']->forgetGuards();
            $textos = array_filter($datos, fn ($v) => ! is_array($v) && ! $v instanceof UploadedFile);
            DB::beginTransaction();
            $r1 = $this->call($metodo, "/api{$ruta}", array_map(fn () => "roto \xC3\x28 \xff", $textos), [], [], $cabeceras);
            DB::rollBack();
            DB::beginTransaction();
            $r2 = $this->call($metodo, "/api{$ruta}", [], [], [], $cabeceras + ['CONTENT_TYPE' => 'application/json'], '{"nombre": [');
            DB::rollBack();
            foreach (['letras rotas' => $r1, 'json roto' => $r2] as $que => $r) {
                if ($r->getStatusCode() >= 500) {
                    $fallas[] = "{$nombre} con {$que}: " . self::mensaje($r);
                }
            }
        }
        $this->assertSame([], $fallas);
    }
}
