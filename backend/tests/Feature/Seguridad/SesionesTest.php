<?php

namespace Tests\Feature\Seguridad;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as UsuarioDeGoogle;
use Mockery;
use Tests\Apoyo\MundoCafe;
use Tests\TestCase;

/** Entrar, salir y quedarse afuera: claves, sesiones, Google y limites de intentos. */
class SesionesTest extends TestCase
{
    use MundoCafe, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->armarMundo();
    }

    private function conToken(string $token, string $ruta = '/api/me')
    {
        $this->app['auth']->forgetGuards();

        return $this->getJson($ruta, ['Authorization' => "Bearer {$token}"]);
    }

    private function entrar(string $correo, string $clave, array $cabeceras = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/login', ['email' => $correo, 'password' => $clave], $cabeceras);
    }

    private function google(array $datos): void
    {
        $persona = (new UsuarioDeGoogle())->setRaw($datos)->map(['id' => $datos['sub'] ?? null, 'email' => $datos['email'] ?? null, 'name' => $datos['name'] ?? 'Alguien']);
        $proveedor = Mockery::mock(GoogleProvider::class);
        $proveedor->shouldReceive('stateless')->andReturnSelf();
        $proveedor->shouldReceive('user')->andReturn($persona);
        Socialite::shouldReceive('driver')->with('google')->andReturn($proveedor);
    }

    public function test_salir_apaga_solo_esa_sesion(): void
    {
        $uno = $this->m['ana']->createToken('uno')->plainTextToken;
        $dos = $this->m['ana']->createToken('dos')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/logout', [], ['Authorization' => "Bearer {$uno}"])->assertOk();

        $this->conToken($uno)->assertUnauthorized();
        $this->conToken($dos)->assertOk();
    }

    public function test_la_sesion_vence_sola_y_un_token_inventado_no_sirve(): void
    {
        $token = $this->m['ana']->createToken('x')->plainTextToken;
        foreach (['', 'x', '1|x', "{$token}x", '999999|' . explode('|', $token)[1], str_repeat('a', 5000)] as $falso) {
            $this->conToken($falso)->assertUnauthorized();
        }
        $this->conToken($token)->assertOk();

        $this->travel(8)->days();
        $this->conToken($token)->assertUnauthorized();
    }

    public function test_desactivar_cambiar_rol_o_clave_cierra_las_sesiones_de_esa_persona(): void
    {
        $pasos = [
            'desactivar' => ['PUT', "/administrador/usuarios/{$this->m['beto']->id}/desactivar", [], 'beto'],
            'cambiar el rol' => ['PUT', "/administrador/usuarios/{$this->m['admin2']->id}/rol", ['rol' => 'verificador'], 'admin2'],
            'clave temporal' => ['PUT', "/administrador/usuarios/{$this->m['vera']->id}/password", ['password' => 'temporal99', 'password_admin' => self::CLAVE], 'vera'],
        ];
        foreach ($pasos as $que => [$metodo, $ruta, $datos, $quien]) {
            $token = $this->m[$quien]->createToken('abierta')->plainTextToken;
            $this->conToken($token)->assertOk();
            $this->pedir('admin', $metodo, $ruta, $datos)->assertOk();
            $this->assertSame(401, $this->conToken($token)->getStatusCode(), $que);
        }
    }

    public function test_quien_cambia_su_clave_cierra_los_demas_equipos_y_la_vieja_no_sirve(): void
    {
        $otro = $this->m['ana']->createToken('otro celular')->plainTextToken;
        $this->pedir('ana', 'PUT', '/me/password', ['password_actual' => 'equivocada1', 'password_nueva' => 'otraClave9', 'password_nueva_confirmation' => 'otraClave9'])->assertStatus(422);
        $this->pedir('ana', 'PUT', '/me/password', ['password_actual' => self::CLAVE, 'password_nueva' => 'otraClave9', 'password_nueva_confirmation' => 'otraClave9'])->assertOk();

        $this->conToken($otro)->assertUnauthorized();
        $this->entrar('ana@prueba.test', self::CLAVE)->assertUnauthorized();
        $this->entrar('ana@prueba.test', 'otraClave9')->assertOk();
    }

    public function test_con_clave_temporal_no_se_hace_nada_hasta_crear_la_propia(): void
    {
        $this->pedir('admin', 'PUT', "/administrador/usuarios/{$this->m['ana']->id}/password", ['password' => 'temporal99', 'password_admin' => self::CLAVE])->assertOk();
        $token = $this->entrar('ana@prueba.test', 'temporal99')->assertOk()->json('token');
        $this->conToken($token, '/api/parcelas')->assertForbidden();
        $this->conToken($token)->assertOk();
    }

    public function test_la_respuesta_no_delata_que_correos_tienen_cuenta(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $existe = $this->entrar('ana@prueba.test', 'mala12345');
        $noExiste = $this->entrar('nadie@prueba.test', 'mala12345');
        $pendiente = $this->entrar('pendiente@prueba.test', 'mala12345');
        $this->assertSame([401, 401, 401], [$existe->getStatusCode(), $noExiste->getStatusCode(), $pendiente->getStatusCode()]);
        $this->assertSame($existe->getContent(), $noExiste->getContent());
        $this->assertSame($existe->getContent(), $pendiente->getContent());

        $a = $this->postJson('/api/password/olvide', ['email' => 'ana@prueba.test'])->assertOk();
        $b = $this->postJson('/api/password/olvide', ['email' => 'nadie@prueba.test'])->assertOk();
        $this->assertSame($a->getContent(), $b->getContent());
    }

    public function test_quien_prueba_claves_despacio_tambien_se_frena_sin_dejar_afuera_a_la_duena(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['app.en_railway' => true]);
        for ($i = 0; $i < 10; $i++) {
            $this->entrar('ana@prueba.test', "mala{$i}", ['X-Real-IP' => '200.1.1.1'])->assertUnauthorized();
        }
        // Ya ni con la clave buena, y da igual que escriba el correo con mayusculas
        $this->entrar('ana@prueba.test', self::CLAVE, ['X-Real-IP' => '200.1.1.1'])->assertStatus(429);
        $this->entrar('ANA@prueba.test', self::CLAVE, ['X-Real-IP' => '200.1.1.1'])->assertStatus(429);
        // La dueña, desde su casa, entra igual
        $this->entrar('ana@prueba.test', self::CLAVE, ['X-Real-IP' => '190.2.2.2'])->assertOk();

        $this->travel(16)->minutes();
        $this->entrar('ana@prueba.test', self::CLAVE, ['X-Real-IP' => '200.1.1.1'])->assertOk();
    }

    public function test_en_la_nube_cada_visitante_tiene_su_propio_limite(): void
    {
        config(['app.en_railway' => true]);
        $de = fn (string $ip, string $falsa = '9.9.9.9') => $this->entrar('nadie@prueba.test', 'mala12345', ['X-Real-IP' => $ip, 'X-Forwarded-For' => $falsa])->getStatusCode();

        for ($i = 0; $i < 6; $i++) {
            $this->assertSame(401, $de('200.1.1.1', "9.9.9.{$i}")); // inventar otra direccion no le da mas intentos
        }
        $this->assertSame(429, $de('200.1.1.1', '8.8.8.8'));
        $this->assertSame(401, $de('200.1.1.2', '8.8.8.8')); // otra persona no paga por el
    }

    public function test_google_sin_correo_comprobado_no_entra(): void
    {
        foreach ([['sub' => 'g1', 'email' => 'ana@prueba.test', 'email_verified' => false], ['sub' => 'g1', 'email' => ''], ['sub' => '', 'email' => 'x@prueba.test']] as $datos) {
            $this->google($datos);
            $this->get('/api/auth/google/callback')->assertRedirectContains('google_error=sin_correo');
        }
        $this->assertNull($this->m['ana']->fresh()->google_id);
    }

    public function test_google_le_devuelve_su_cuenta_a_la_duena_del_correo(): void
    {
        // Otra persona creo la cuenta antes, con el correo de Carla y su propia clave
        $intruso = $this->m['carla']->createToken('intruso')->plainTextToken;
        $this->google(['sub' => 'g-carla', 'email' => 'carla@prueba.test', 'email_verified' => true]);
        $this->get('/api/auth/google/callback')->assertRedirectContains('/#/auth/google/callback?token=')->assertRedirectContains('clave=vieja');

        $this->conToken($intruso)->assertUnauthorized();
        $this->entrar('carla@prueba.test', self::CLAVE)->assertUnauthorized();

        // Ya con Google, puede crear su clave sin que le pidan una que no tiene
        $this->m['carla'] = $this->m['carla']->fresh();
        $this->pedir('carla', 'PUT', '/me/password', ['password_actual' => '', 'password_nueva' => 'propia123', 'password_nueva_confirmation' => 'propia123'])->assertOk();
        $this->entrar('carla@prueba.test', 'propia123')->assertOk();

        // La segunda vez que entra con Google su clave nueva sigue sirviendo
        $this->google(['sub' => 'g-carla', 'email' => 'carla@prueba.test', 'email_verified' => true]);
        $this->assertStringNotContainsString('clave=vieja', $this->get('/api/auth/google/callback')->headers->get('Location'));
        $this->entrar('carla@prueba.test', 'propia123')->assertOk();
    }

    public function test_google_no_le_quita_la_clave_a_quien_acepto_el_administrador(): void
    {
        $this->google(['sub' => 'g-ana', 'email' => 'ana@prueba.test', 'email_verified' => true]);
        $this->assertStringNotContainsString('clave=vieja', $this->get('/api/auth/google/callback')->headers->get('Location'));
        $this->entrar('ana@prueba.test', self::CLAVE)->assertOk();
        $this->assertSame('productor', $this->m['ana']->fresh()->rol);
    }

    public function test_el_administrador_no_se_puede_dejar_afuera_a_si_mismo(): void
    {
        $yo = $this->m['admin']->id;
        foreach ([['PUT', 'rechazar'], ['PUT', 'desactivar'], ['DELETE', '']] as [$metodo, $que]) {
            $r = $this->pedir('admin', $metodo, rtrim("/administrador/usuarios/{$yo}/{$que}", '/'));
            $this->assertContains($r->getStatusCode(), [403, 422], $que);
        }
        $this->assertSame(['administrador', 'aprobado'], [User::find($yo)->rol, User::find($yo)->estado]);
    }

    public function test_aceptar_y_rechazar_es_solo_para_solicitudes(): void
    {
        $beto = $this->m['beto'];
        $this->pedir('admin', 'PUT', "/administrador/usuarios/{$beto->id}/rechazar")->assertStatus(422);
        $this->pedir('admin', 'PUT', "/administrador/usuarios/{$beto->id}/aprobar")->assertStatus(422);
        $this->pedir('admin', 'PUT', "/administrador/usuarios/{$this->m['nuevo_usuario']->id}/reactivar")->assertStatus(422);
        $this->assertSame('aprobado', $beto->fresh()->estado);
        $this->assertSame('pendiente', $this->m['nuevo_usuario']->fresh()->estado);
    }

    public function test_todas_las_respuestas_llevan_las_cabeceras_de_seguridad(): void
    {
        foreach (['/api/catalogo', '/api/me', '/api/no-existe', '/up'] as $ruta) {
            $r = $this->getJson($ruta);
            $this->assertSame(['nosniff', 'DENY'], [$r->headers->get('X-Content-Type-Options'), $r->headers->get('X-Frame-Options')], $ruta);
        }
    }
}
