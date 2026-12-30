<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Cosecha;
use App\Models\Parcela;
use App\Models\Productor;
use App\Models\User;
use App\Models\Verificacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AjustesTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_productor_ve_su_cuenta_y_su_trabajo(): void
    {
        $usuario = User::factory()->create(['telefono' => '71234567']);
        $productor = Productor::create(['usuario_id' => $usuario->id, 'nombre_completo' => $usuario->nombre]);
        $parcela = Parcela::create(['productor_id' => $productor->id, 'nombre_parcela' => 'Santa Rosa', 'tamano_terreno' => 2]);
        $verificado = Cosecha::create(['parcela_id' => $parcela->id, 'fecha' => '2026-11-20', 'cantidad' => 300, 'variedad_cafe' => 'Typica']);
        Cosecha::create(['parcela_id' => $parcela->id, 'fecha' => '2026-11-21', 'cantidad' => 100, 'variedad_cafe' => 'Caturra']);
        Verificacion::create(['cosecha_id' => $verificado->id, 'estado' => 'verificado', 'fecha_solicitud' => now()]);

        // Lo de otro productor no cuenta
        $otro = Productor::create(['usuario_id' => User::factory()->create()->id, 'nombre_completo' => 'Otro']);
        Parcela::create(['productor_id' => $otro->id, 'nombre_parcela' => 'Ajena', 'tamano_terreno' => 1]);

        $this->actingAs($usuario, 'sanctum')->getJson('/api/me/resumen')
            ->assertStatus(200)
            ->assertJsonPath('user.telefono', '71234567')
            ->assertJsonPath('cuenta.estado', 'aprobado')
            ->assertJsonPath('cuenta.tiene_password', true)
            ->assertJsonPath('trabajo', ['parcelas' => 1, 'lotes' => 2, 'verificados' => 1, 'exportados' => 0])
            ->assertJsonMissingPath('user.password');
    }

    public function test_el_administrador_ve_lo_pendiente_y_su_ultima_copia(): void
    {
        $admin = User::factory()->administrador()->create();
        User::factory()->pendiente()->count(2)->create();

        $this->actingAs($admin, 'sanctum')->getJson('/api/me/resumen')
            ->assertJsonPath('trabajo.cuentas_pendientes', 2)
            ->assertJsonPath('trabajo.reclamos_pendientes', 0)
            ->assertJsonPath('trabajo.ultima_copia', null);

        Auditoria::registrar($admin->id, null, 'descargar_respaldo', 'Descargó una copia de seguridad completa de la base de datos (20 tablas).');

        $copia = $this->actingAs($admin, 'sanctum')->getJson('/api/me/resumen')->json('trabajo.ultima_copia');
        $this->assertNotNull($copia);
        $this->assertStringEndsWith('Z', $copia); // fecha con zona, para mostrarla en hora de Bolivia
    }

    public function test_el_verificador_ve_su_entidad_y_lo_que_reviso(): void
    {
        $verificador = User::factory()->verificador()->create(['entidad_verificadora' => 'SENASAG', 'acreditacion' => 'AC-12']);

        $this->actingAs($verificador, 'sanctum')->getJson('/api/me/resumen')
            ->assertJsonPath('trabajo.entidad', 'SENASAG')
            ->assertJsonPath('trabajo.acreditacion', 'AC-12')
            ->assertJsonPath('trabajo.revisados', 0);
    }

    public function test_avisa_lo_que_falta_registrar_y_usa_el_celular_del_registro_de_productor(): void
    {
        // Productor que anoto su celular al registrarse (queda en su registro de productor)
        $usuario = User::factory()->create(['telefono' => null]);
        $productor = Productor::create(['usuario_id' => $usuario->id, 'nombre_completo' => $usuario->nombre, 'telefono' => '70011122']);

        $this->actingAs($usuario, 'sanctum')->getJson('/api/me/resumen')
            ->assertJsonPath('cuenta.celular', '70011122')
            ->assertJsonPath('faltantes', []);

        // Sin celular en ningun lado: se le avisa
        $productor->update(['telefono' => '']);
        $this->actingAs($usuario, 'sanctum')->getJson('/api/me/resumen')
            ->assertJsonPath('cuenta.celular', null)
            ->assertJsonPath('faltantes', ['telefono']);

        // Lo registra desde Ajustes: queda en la cuenta y en su registro de productor
        $this->actingAs($usuario, 'sanctum')->putJson('/api/me', ['nombre' => $usuario->nombre, 'email' => $usuario->email, 'telefono' => '71234567'])
            ->assertStatus(200);
        $this->assertSame('71234567', $usuario->fresh()->telefono);
        $this->assertSame('71234567', $productor->fresh()->telefono);
        $this->actingAs($usuario, 'sanctum')->getJson('/api/me/resumen')->assertJsonPath('faltantes', []);

        // Verificador sin entidad ni acreditacion
        $verificador = User::factory()->verificador()->create(['telefono' => '72223334']);
        $this->actingAs($verificador, 'sanctum')->getJson('/api/me/resumen')
            ->assertJsonPath('faltantes', ['entidad_verificadora', 'acreditacion']);
    }

    public function test_rechaza_un_celular_mal_escrito(): void
    {
        $usuario = User::factory()->administrador()->create();

        foreach (['hola', '12', '7123abc4'] as $malo) {
            $this->actingAs($usuario, 'sanctum')->putJson('/api/me', ['nombre' => 'Admin', 'email' => $usuario->email, 'telefono' => $malo])
                ->assertStatus(422)
                ->assertJsonPath('message', 'Escribe un celular válido: solo números, por ejemplo 71234567.');
        }

        $this->actingAs($usuario, 'sanctum')->putJson('/api/me', ['nombre' => 'Admin', 'email' => $usuario->email, 'telefono' => '+591 71234567'])
            ->assertStatus(200);
    }

    public function test_el_correo_de_la_cuenta_no_se_puede_cambiar(): void
    {
        $usuario = User::factory()->create(['nombre' => 'Rosa', 'email' => 'rosa@cafe.test']);

        // Aunque lo manden, el correo con el que entra queda igual; lo demas si se guarda
        $this->actingAs($usuario, 'sanctum')
            ->putJson('/api/me', ['nombre' => 'Rosa Mamani', 'email' => 'otro@cafe.test', 'telefono' => '71234567'])
            ->assertStatus(200);
        $this->assertSame('rosa@cafe.test', $usuario->fresh()->email);
        $this->assertSame('Rosa Mamani', $usuario->fresh()->nombre);

        // Y ya no hace falta mandarlo
        $this->actingAs($usuario, 'sanctum')
            ->putJson('/api/me', ['nombre' => 'Rosa', 'telefono' => '71234567'])
            ->assertStatus(200);
    }

    public function test_al_cambiar_la_contrasena_se_cierran_las_otras_sesiones(): void
    {
        $usuario = User::factory()->create(['password' => 'Vieja2026abc']);
        $esta = $usuario->createToken('esta')->plainTextToken;
        $usuario->createToken('otro celular');
        $usuario->createToken('otra computadora');

        $this->withHeader('Authorization', "Bearer {$esta}")
            ->putJson('/api/me/password', [
                'password_actual' => 'Vieja2026abc',
                'password_nueva' => 'Nueva2026abc',
                'password_nueva_confirmation' => 'Nueva2026abc',
            ])->assertStatus(200);

        $this->assertSame(['esta'], $usuario->tokens()->pluck('name')->all());
    }
}
