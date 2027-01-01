<?php

namespace Tests\Feature\Seguridad;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Apoyo\MundoCafe;
use Tests\TestCase;

/**
 * Recorre TODAS las rutas del sistema, una por una: quien puede entrar y quien
 * no, y que cada formulario funcione con datos buenos. Una ruta nueva que se
 * olvide de pedir sesion o de cerrar el paso a los otros roles no pasa.
 */
class TodasLasRutasTest extends TestCase
{
    use MundoCafe, RefreshDatabase;

    /** Lo unico que se abre sin cuenta. Agregar algo aqui es una decision, no un descuido. */
    private const PUBLICAS = [
        'POST register', 'POST login', 'POST password/olvide', 'GET cambios', 'GET auth/google/redirect', 'GET auth/google/callback',
        'GET trazabilidad/{codigo}', 'GET catalogo', 'GET catalogo/filtros', 'POST trazabilidad/{codigo}/reclamos', 'GET trazabilidad/{codigo}/seguimiento',
        'GET trazabilidad/{codigo}/documentos/{id}', 'GET trazabilidad/{codigo}/certificaciones/{id}',
        'GET chofer/{token}', 'POST chofer/{token}/aceptar', 'POST chofer/{token}/posiciones', 'POST chofer/{token}/fotos',
    ];

    /** Lo que usan los cuatro roles. */
    private const COMUNES = [
        'GET me', 'PUT me', 'PUT me/preferencias', 'PUT me/password', 'GET me/resumen', 'GET notificaciones', 'POST logout', 'GET configuracion', 'GET catalogos/variedades-cafe',
    ];

    private const QUIEN_ES = ['productor' => 'ana', 'comprador' => 'carla', 'verificador' => 'vera', 'administrador' => 'admin'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->armarMundo();
    }

    /** @return array<string, \Illuminate\Routing\Route> "GET parcelas/{id}" => ruta */
    private function rutas(): array
    {
        $todas = [];
        foreach (Route::getRoutes() as $ruta) {
            if (! str_starts_with($ruta->uri(), 'api/') || in_array($ruta->uri(), ['api/documentation', 'api/oauth2-callback'], true)) {
                continue;
            }
            foreach (array_diff($ruta->methods(), ['HEAD', 'PATCH']) as $metodo) {
                $todas["{$metodo} " . substr($ruta->uri(), 4)] = $ruta;
            }
        }
        $this->assertGreaterThan(100, count($todas));

        return $todas;
    }

    private function direccion(string $uri): string
    {
        return '/' . preg_replace('/\{[^}]+\}/', '1', $uri);
    }

    public function test_sin_cuenta_no_se_abre_ninguna_ruta_privada(): void
    {
        $rutas = $this->rutas();
        $this->assertSame([], array_diff(self::PUBLICAS, array_keys($rutas)), 'Hay rutas publicas en la lista que ya no existen');

        foreach (array_diff(array_keys($rutas), self::PUBLICAS) as $clave) {
            [$metodo, $uri] = explode(' ', $clave, 2);
            $this->assertSame(401, $this->pedir(null, $metodo, $this->direccion($uri))->getStatusCode(), "{$clave} se abre sin iniciar sesion");
        }
    }

    public function test_cada_rol_entra_solo_a_lo_suyo(): void
    {
        foreach (array_diff_key($this->rutas(), array_flip([...self::PUBLICAS, ...self::COMUNES])) as $clave => $ruta) {
            $guardias = array_values(array_filter($ruta->gatherMiddleware(), fn ($g) => is_string($g) && str_starts_with($g, 'rol:')));
            $this->assertCount(1, $guardias, "{$clave} no dice de que rol es");
            $dueno = substr($guardias[0], 4);
            [$metodo, $uri] = explode(' ', $clave, 2);
            // Lo que dice la direccion tiene que coincidir con el guardia
            foreach (self::QUIEN_ES as $rol => $quien) {
                if (str_starts_with($uri, "{$rol}/")) {
                    $this->assertSame($rol, $dueno, "{$clave} la puede usar el {$dueno}");
                }
                if ($rol !== $dueno) {
                    $this->assertSame(403, $this->pedir($quien, $metodo, $this->direccion($uri))->getStatusCode(), "El {$rol} puede usar {$clave}");
                }
            }
        }
    }

    public function test_cada_formulario_y_cada_boton_funciona_con_datos_buenos(): void
    {
        $usadas = [];
        foreach ($this->formularios() as $nombre => [$quien, $metodo, $ruta, $datos]) {
            DB::beginTransaction();
            $r = $this->pedir($quien, $metodo, $ruta, $datos);
            DB::rollBack();
            $this->assertLessThan(300, $r->getStatusCode(), "{$nombre}: " . substr((string) $r->getContent(), 0, 300));
            $usadas[] = $this->patron($metodo, $ruta);
        }
        $faltan = array_filter(array_keys($this->rutas()), fn ($c) => ! str_starts_with($c, 'GET ') && ! in_array($c, $usadas, true));
        $this->assertSame([], array_values($faltan), 'A estas rutas les falta un ejemplo en MundoCafe::formularios()');
    }

    public function test_cada_lectura_funciona(): void
    {
        $usadas = [];
        foreach ($this->lecturas() as [$quien, $ruta, $filtros]) {
            foreach ($filtros ? [[], $filtros] : [[]] as $f) {
                $r = $this->pedir($quien, 'GET', $ruta . ($f ? '?' . http_build_query($f) : ''));
                // El clima depende de otra pagina (aqui esta "caida"): avisa, pero no se rompe
                $esperado = str_ends_with($ruta, '/clima') ? 502 : ($ruta === '/administrador/archivo' && ! $f ? 422 : 200);
                $this->assertSame($esperado, $r->getStatusCode(), "{$quien} {$ruta} " . json_encode($f) . ': ' . substr((string) $r->getContent(), 0, 300));
            }
            $usadas[] = $this->patron('GET', $ruta);
        }
        $faltan = array_filter(array_keys($this->rutas()), fn ($c) => str_starts_with($c, 'GET ') && ! in_array($c, $usadas, true));
        // Google y el documento publico tienen sus propias pruebas
        $this->assertSame(['GET auth/google/redirect', 'GET auth/google/callback', 'GET trazabilidad/{codigo}/documentos/{id}'], array_values($faltan), 'A estas rutas les falta su ejemplo en MundoCafe::lecturas()');
    }

    private function patron(string $metodo, string $ruta): string
    {
        $peticion = \Illuminate\Http\Request::create("/api{$ruta}", $metodo);

        return "{$metodo} " . substr(Route::getRoutes()->match($peticion)->uri(), 4);
    }
}
