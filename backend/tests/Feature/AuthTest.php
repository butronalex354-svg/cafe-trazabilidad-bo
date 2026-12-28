<?php

namespace Tests\Feature;

use App\Mail\AvisoComprador;
use App\Models\Comprador;
use App\Models\Productor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as UsuarioDeGoogle;
use Mockery;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_registro_crea_productor_pendiente_sin_token(): void
    {
        $response = $this->postJson('/api/register', [
            'nombre' => 'Juan Mamani',
            'email' => 'juan@cafe.bo',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'ci' => '1234567 LP',
            'telefono' => '70000000',
            'direccion' => 'Caranavi, La Paz',
        ]);

        $response->assertStatus(201)->assertJsonMissing(['token']);

        $usuario = User::where('email', 'juan@cafe.bo')->first();
        $this->assertNotNull($usuario);
        $this->assertSame('pendiente', $usuario->estado);
        $this->assertSame('productor', $usuario->rol);
        $this->assertNotNull($usuario->productor);
    }

    public function test_solicitud_de_verificador_queda_pendiente_y_avisa_al_administrador(): void
    {
        Mail::fake();
        User::factory()->create(['rol' => 'administrador', 'email' => 'admin@cafe.bo']);

        $response = $this->postJson('/api/register', [
            'trabajo' => 'verificador',
            'nombre' => 'Rosa Quispe',
            'email' => 'rosa@cafe.bo',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'telefono' => '71111111',
            'acreditacion' => 'Catadora Q Grader',
            'entidad_verificadora' => 'Laboratorio de Café UMSA',
        ]);

        $response->assertStatus(201)->assertJsonMissing(['token']);

        $usuario = User::where('email', 'rosa@cafe.bo')->first();
        $this->assertSame('verificador', $usuario->rol);
        $this->assertSame('pendiente', $usuario->estado);
        $this->assertSame('Catadora Q Grader', $usuario->acreditacion);

        // No puede entrar hasta que el Administrador la acepte
        $this->postJson('/api/login', ['email' => 'rosa@cafe.bo', 'password' => 'password123'])->assertStatus(403);

        // Al administrador le llega el correo de la solicitud
        Mail::assertSent(AvisoComprador::class, fn ($m) => $m->hasTo('admin@cafe.bo') && str_contains($m->texto, 'Verificador'));
    }

    public function test_solicitud_de_verificador_pide_su_experiencia(): void
    {
        $this->postJson('/api/register', [
            'trabajo' => 'verificador',
            'nombre' => 'Rosa Quispe',
            'email' => 'rosa@cafe.bo',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'telefono' => '71111111',
        ])->assertStatus(422)->assertJsonValidationErrors('acreditacion');

        $this->assertDatabaseMissing('usuario', ['email' => 'rosa@cafe.bo']);
    }

    public function test_al_aceptar_la_solicitud_le_llega_un_correo_y_ya_puede_entrar(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['rol' => 'administrador']);
        $pendiente = User::factory()->pendiente()->create(['rol' => 'verificador', 'email' => 'rosa@cafe.bo', 'password' => 'password123']);

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/administrador/usuarios/{$pendiente->id}/aprobar")
            ->assertOk();

        Mail::assertSent(AvisoComprador::class, fn ($m) => $m->hasTo('rosa@cafe.bo') && str_contains($m->titulo, 'Aceptaron'));
        $this->assertSame('aprobado', $pendiente->fresh()->estado);
    }

    public function test_login_bloqueado_mientras_la_cuenta_esta_pendiente(): void
    {
        User::factory()->pendiente()->create(['email' => 'pendiente@cafe.bo', 'password' => 'password123']);

        $response = $this->postJson('/api/login', [
            'email' => 'pendiente@cafe.bo',
            'password' => 'password123',
        ]);

        $response->assertStatus(403);
    }

    public function test_login_bloqueado_si_la_cuenta_esta_rechazada_o_desactivada(): void
    {
        User::factory()->rechazado()->create(['email' => 'rechazado@cafe.bo', 'password' => 'password123']);
        User::factory()->desactivado()->create(['email' => 'desactivado@cafe.bo', 'password' => 'password123']);

        $this->postJson('/api/login', ['email' => 'rechazado@cafe.bo', 'password' => 'password123'])
            ->assertStatus(403);

        $this->postJson('/api/login', ['email' => 'desactivado@cafe.bo', 'password' => 'password123'])
            ->assertStatus(403);
    }

    public function test_login_exitoso_devuelve_token_para_cuenta_aprobada(): void
    {
        User::factory()->create(['email' => 'productor@cafe.bo', 'password' => 'password123']);

        $response = $this->postJson('/api/login', [
            'email' => 'productor@cafe.bo',
            'password' => 'password123',
        ]);

        $response->assertStatus(200)->assertJsonStructure(['token', 'user' => ['id', 'rol']]);
    }

    public function test_login_rechaza_password_incorrecta(): void
    {
        User::factory()->create(['email' => 'productor@cafe.bo', 'password' => 'password123']);

        $this->postJson('/api/login', [
            'email' => 'productor@cafe.bo',
            'password' => 'otra-password',
        ])->assertStatus(401);
    }

    public function test_login_se_bloquea_despues_de_6_intentos_por_minuto(): void
    {
        User::factory()->create(['email' => 'productor@cafe.bo', 'password' => 'password123']);

        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/login', ['email' => 'productor@cafe.bo', 'password' => 'mala'])
                ->assertStatus(401);
        }

        $this->postJson('/api/login', ['email' => 'productor@cafe.bo', 'password' => 'password123'])
            ->assertStatus(429);
    }

    public function test_login_normal_no_explota_si_la_cuenta_no_tiene_password_google(): void
    {
        User::factory()->create(['email' => 'solo_google@cafe.bo', 'password' => null, 'google_id' => '123456789']);

        $this->postJson('/api/login', [
            'email' => 'solo_google@cafe.bo',
            'password' => 'cualquiera123',
        ])->assertStatus(401);
    }

    public function test_registro_rechaza_password_debil(): void
    {
        $response = $this->postJson('/api/register', [
            'nombre' => 'Juan Mamani',
            'email' => 'juan@cafe.bo',
            'password' => 'sololetras',
            'password_confirmation' => 'sololetras',
            'ci' => '1234567 LP',
            'telefono' => '70000000',
            'direccion' => 'Caranavi, La Paz',
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors('password');
    }

    private function simularGoogle(string $id, string $email, string $nombre): void
    {
        $usuarioGoogle = (new UsuarioDeGoogle())->map(['id' => $id, 'email' => $email, 'name' => $nombre]);
        $proveedor = Mockery::mock(GoogleProvider::class);
        $proveedor->shouldReceive('stateless')->andReturnSelf();
        $proveedor->shouldReceive('user')->andReturn($usuarioGoogle);
        Socialite::shouldReceive('driver')->with('google')->andReturn($proveedor);
    }

    public function test_google_con_cuenta_nueva_entra_directo_como_comprador(): void
    {
        $this->simularGoogle('g-111', 'ana.compradora@gmail.com', 'Ana Quispe');

        $respuesta = $this->get('/api/auth/google/callback');

        $respuesta->assertRedirectContains('/#/auth/google/callback?token=');
        $usuario = User::where('email', 'ana.compradora@gmail.com')->firstOrFail();
        $this->assertSame('comprador', $usuario->rol);
        $this->assertSame('aprobado', $usuario->estado);
        $this->assertTrue(Comprador::where('usuario_id', $usuario->id)->exists());
        $this->assertFalse(Productor::where('usuario_id', $usuario->id)->exists());
    }

    public function test_arreglo_pasa_a_comprador_solo_las_cuentas_google_que_quedaron_pendientes(): void
    {
        // Creada por el error: entro con Google y quedo como productor pendiente, sin datos.
        $porError = User::factory()->pendiente()->create(['password' => null, 'google_id' => 'g-222']);
        Productor::create(['usuario_id' => $porError->id, 'nombre_completo' => $porError->nombre]);

        // Solicitud de trabajo de verdad: tiene contraseña y sus datos; no se toca.
        $solicitud = User::factory()->pendiente()->create();
        Productor::create(['usuario_id' => $solicitud->id, 'nombre_completo' => $solicitud->nombre, 'ci' => '7654321 LP', 'telefono' => '70000000']);

        (require database_path('migrations/2026_12_28_000001_cuentas_google_pendientes_a_comprador.php'))->up();

        $porError->refresh();
        $this->assertSame('comprador', $porError->rol);
        $this->assertSame('aprobado', $porError->estado);
        $this->assertTrue(Comprador::where('usuario_id', $porError->id)->exists());
        $this->assertFalse(Productor::where('usuario_id', $porError->id)->exists());

        $solicitud->refresh();
        $this->assertSame('productor', $solicitud->rol);
        $this->assertSame('pendiente', $solicitud->estado);
        $this->assertTrue(Productor::where('usuario_id', $solicitud->id)->exists());
    }
}
