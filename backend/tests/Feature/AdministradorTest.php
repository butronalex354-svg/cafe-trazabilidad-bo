<?php

namespace Tests\Feature;

use App\Models\Cosecha;
use App\Models\Parcela;
use App\Models\Productor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdministradorTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrador_puede_aprobar_una_cuenta_pendiente(): void
    {
        $administrador = User::factory()->administrador()->create();
        $pendiente = User::factory()->pendiente()->create();

        $this->actingAs($administrador, 'sanctum')
            ->putJson("/api/administrador/usuarios/{$pendiente->id}/aprobar")
            ->assertStatus(200);

        $this->assertDatabaseHas('usuario', ['id' => $pendiente->id, 'estado' => 'aprobado']);
    }

    public function test_cuenta_recien_aprobada_ya_puede_iniciar_sesion(): void
    {
        $administrador = User::factory()->administrador()->create();
        $pendiente = User::factory()->pendiente()->create(['email' => 'nuevo@cafe.bo', 'password' => 'password123']);

        $this->actingAs($administrador, 'sanctum')
            ->putJson("/api/administrador/usuarios/{$pendiente->id}/aprobar")
            ->assertStatus(200);

        $this->postJson('/api/login', ['email' => 'nuevo@cafe.bo', 'password' => 'password123'])
            ->assertStatus(200);
    }

    public function test_administrador_puede_crear_cuenta_de_verificador_ya_aprobada(): void
    {
        $administrador = User::factory()->administrador()->create();

        $response = $this->actingAs($administrador, 'sanctum')->postJson('/api/administrador/usuarios', [
            'nombre' => 'Ing. Verificadora',
            'email' => 'verificadora@cafe.bo',
            'password' => 'password123',
            'rol' => 'verificador',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('usuario', [
            'email' => 'verificadora@cafe.bo',
            'rol' => 'verificador',
            'estado' => 'aprobado',
        ]);
    }

    public function test_un_productor_no_puede_acceder_a_los_endpoints_de_administrador(): void
    {
        $productor = User::factory()->create();

        $this->actingAs($productor, 'sanctum')
            ->getJson('/api/administrador/usuarios')
            ->assertStatus(403);
    }

    public function test_administrador_pone_una_contrasena_temporal_y_la_persona_debe_crear_la_suya(): void
    {
        $administrador = User::factory()->administrador()->create(['password' => 'admin12345']);
        $productor = User::factory()->create(['email' => 'olvido@cafe.bo', 'password' => 'vieja12345']);
        $productor->createToken('celular');

        $this->actingAs($administrador, 'sanctum')
            ->putJson("/api/administrador/usuarios/{$productor->id}/password", ['password' => 'temporal123', 'password_admin' => 'admin12345'])
            ->assertStatus(200);

        // Las sesiones que tenia abiertas se cierran y queda marcada como temporal
        $this->assertSame(0, $productor->tokens()->count());
        $this->assertTrue($productor->fresh()->debe_cambiar_password);
        // Queda en la auditoria, sin la contraseña
        $this->assertDatabaseHas('auditoria', ['usuario_afectado_id' => $productor->id, 'accion' => 'restablecer_password']);
        $this->assertDatabaseMissing('auditoria', ['descripcion' => 'temporal123']);

        // Con la temporal entra (y el sistema avisa que debe cambiarla); con la vieja ya no
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/login', ['email' => 'olvido@cafe.bo', 'password' => 'vieja12345'])->assertStatus(401);
        $token = $this->postJson('/api/login', ['email' => 'olvido@cafe.bo', 'password' => 'temporal123'])
            ->assertStatus(200)->assertJsonPath('user.debe_cambiar_password', true)->json('token');

        // Hasta que cree la suya, no puede usar el resto del sistema
        $this->withToken($token)->getJson('/api/parcelas')->assertStatus(403)->assertJsonPath('debe_cambiar_password', true);
        $this->withToken($token)->getJson('/api/me')->assertStatus(200);
        // No puede quedarse con la temporal
        $this->withToken($token)->putJson('/api/me/password', ['password_nueva' => 'temporal123', 'password_nueva_confirmation' => 'temporal123'])->assertStatus(422);
        // Crea la suya (sin volver a escribir la temporal) y ya puede usar todo
        $this->withToken($token)->putJson('/api/me/password', ['password_nueva' => 'mia2026abc', 'password_nueva_confirmation' => 'mia2026abc'])
            ->assertStatus(200)->assertJsonPath('user.debe_cambiar_password', false);
        // el administrador lo ve: queda en la auditoria (sin la contraseña) y con su ultimo ingreso
        $this->assertDatabaseHas('auditoria', ['usuario_afectado_id' => $productor->id, 'accion' => 'crear_password_propia']);
        $this->assertDatabaseMissing('auditoria', ['descripcion' => 'mia2026abc']);
        $this->assertNotNull($productor->fresh()->ultimo_ingreso);
        $this->app['auth']->forgetGuards();
        $lista = $this->actingAs($administrador, 'sanctum')->getJson('/api/administrador/usuarios')->assertStatus(200);
        $fila = collect($lista->json())->firstWhere('id', $productor->id);
        $this->assertFalse($fila['debe_cambiar_password']);
        $this->assertNotNull($fila['ultimo_ingreso']);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/parcelas')->assertStatus(200);
    }

    public function test_restablecer_contrasena_pide_la_del_administrador_y_rechaza_claves_debiles_y_la_cuenta_propia(): void
    {
        $administrador = User::factory()->administrador()->create(['password' => 'admin12345']);
        $productor = User::factory()->create(['password' => 'vieja12345']);

        // sin confirmar, o con la contraseña del administrador equivocada: no cambia nada
        $this->actingAs($administrador, 'sanctum')
            ->putJson("/api/administrador/usuarios/{$productor->id}/password", ['password' => 'temporal123'])
            ->assertStatus(422);
        $this->actingAs($administrador, 'sanctum')
            ->putJson("/api/administrador/usuarios/{$productor->id}/password", ['password' => 'temporal123', 'password_admin' => 'adivinando1'])
            ->assertStatus(422)->assertJsonPath('message', 'Tu contraseña de administrador no es correcta.');
        $this->assertFalse((bool) $productor->fresh()->debe_cambiar_password);

        $this->actingAs($administrador, 'sanctum')
            ->putJson("/api/administrador/usuarios/{$productor->id}/password", ['password' => 'micaela', 'password_admin' => 'admin12345'])
            ->assertStatus(422);

        $this->actingAs($administrador, 'sanctum')
            ->putJson("/api/administrador/usuarios/{$administrador->id}/password", ['password' => 'otra12345', 'password_admin' => 'admin12345'])
            ->assertStatus(422);
    }

    public function test_la_cuenta_que_crea_el_administrador_empieza_con_contrasena_temporal(): void
    {
        $administrador = User::factory()->administrador()->create();

        $this->actingAs($administrador, 'sanctum')->postJson('/api/administrador/usuarios', [
            'nombre' => 'Compañero', 'email' => 'companero@cafe.bo', 'password' => 'inicial123', 'rol' => 'administrador',
        ])->assertStatus(201);

        $this->assertDatabaseHas('usuario', ['email' => 'companero@cafe.bo', 'debe_cambiar_password' => true]);
    }

    public function test_comando_de_emergencia_recupera_la_cuenta_de_un_administrador(): void
    {
        $administrador = User::factory()->administrador()->create(['email' => 'jefe@cafe.bo', 'password' => 'olvidada123']);
        $administrador->createToken('compu');
        $productor = User::factory()->create(['email' => 'prod@cafe.bo']);

        $this->artisan('admin:recuperar', ['email' => 'jefe@cafe.bo'])
            ->expectsOutputToContain('Contraseña temporal para jefe@cafe.bo')
            ->assertExitCode(0);
        $this->assertTrue($administrador->fresh()->debe_cambiar_password);
        $this->assertSame(0, $administrador->tokens()->count());
        $this->assertDatabaseHas('auditoria', ['usuario_afectado_id' => $administrador->id, 'accion' => 'recuperar_admin']);

        // no sirve para cuentas que no son de administrador
        $this->artisan('admin:recuperar', ['email' => 'prod@cafe.bo'])->assertExitCode(1);
    }

    public function test_administrador_elimina_una_cuenta_sin_datos_y_el_correo_queda_libre(): void
    {
        $administrador = User::factory()->administrador()->create();
        $vacio = User::factory()->pendiente()->create(['email' => 'mal.creada@cafe.bo']);
        $perfil = Productor::create(['usuario_id' => $vacio->id, 'nombre_completo' => $vacio->nombre]);

        $this->actingAs($administrador, 'sanctum')
            ->deleteJson("/api/administrador/usuarios/{$vacio->id}")
            ->assertStatus(200);

        $this->assertDatabaseMissing('usuario', ['id' => $vacio->id]);
        $this->assertDatabaseMissing('productor', ['id' => $perfil->id]);
        $this->assertDatabaseHas('auditoria', ['usuario_id' => $administrador->id, 'accion' => 'eliminar_usuario']);

        // El mismo correo se puede volver a registrar
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/register', [
            'nombre' => 'De Nuevo', 'email' => 'mal.creada@cafe.bo',
            'password' => 'nueva12345', 'password_confirmation' => 'nueva12345',
            'ci' => '1234567 LP', 'telefono' => '70000000', 'direccion' => 'Caranavi',
        ])->assertStatus(201);
    }

    public function test_no_se_elimina_un_productor_con_parcelas_y_lotes(): void
    {
        $administrador = User::factory()->administrador()->create();
        $productor = User::factory()->create(['nombre' => 'Micaela']);
        $perfil = Productor::create(['usuario_id' => $productor->id, 'nombre_completo' => 'Micaela']);
        $parcela = Parcela::create(['productor_id' => $perfil->id, 'nombre_parcela' => 'La Alta', 'tamano_terreno' => 1]);
        Cosecha::create(['parcela_id' => $parcela->id, 'fecha' => now()->toDateString(), 'cantidad' => 50, 'variedad_cafe' => 'Caturra']);

        $this->actingAs($administrador, 'sanctum')
            ->deleteJson("/api/administrador/usuarios/{$productor->id}")
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'No se puede eliminar a Micaela: tiene 1 parcela y 1 lote registrados. Desactiva la cuenta en su lugar, así sus registros (y los QR de sus lotes) siguen funcionando.']);

        $this->assertDatabaseHas('usuario', ['id' => $productor->id]);
        $this->assertDatabaseHas('parcela', ['id' => $parcela->id]);
    }

    public function test_no_se_elimina_la_cuenta_propia_ni_lo_puede_hacer_un_productor(): void
    {
        $administrador = User::factory()->administrador()->create();
        $productor = User::factory()->create();
        $otro = User::factory()->create();

        $this->actingAs($administrador, 'sanctum')
            ->deleteJson("/api/administrador/usuarios/{$administrador->id}")
            ->assertStatus(422);

        $this->actingAs($productor, 'sanctum')
            ->deleteJson("/api/administrador/usuarios/{$otro->id}")
            ->assertStatus(403);
        $this->assertDatabaseHas('usuario', ['id' => $otro->id]);
    }

    public function test_un_productor_no_puede_restablecer_contrasenas_ajenas(): void
    {
        $productor = User::factory()->create();
        $otro = User::factory()->create();

        $this->actingAs($productor, 'sanctum')
            ->putJson("/api/administrador/usuarios/{$otro->id}/password", ['password' => 'robada12345'])
            ->assertStatus(403);
    }

    public function test_un_verificador_no_puede_acceder_a_los_endpoints_de_administrador(): void
    {
        $verificador = User::factory()->verificador()->create();

        $this->actingAs($verificador, 'sanctum')
            ->getJson('/api/administrador/reportes')
            ->assertStatus(403);
    }
}
