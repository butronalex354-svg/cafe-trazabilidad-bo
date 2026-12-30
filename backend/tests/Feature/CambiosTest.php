<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Las pantallas abiertas se ponen al día solas: GET /api/cambios da una
 * marca que se renueva cada vez que alguien guarda algo que otros ven.
 */
class CambiosTest extends TestCase
{
    use RefreshDatabase;

    private function marca(): string
    {
        $this->app['auth']->forgetGuards();

        return $this->getJson('/api/cambios')
            ->assertStatus(200)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->json('version');
    }

    public function test_la_marca_se_ve_sin_cuenta_y_cambia_cuando_alguien_guarda_algo(): void
    {
        $administrador = User::factory()->administrador()->create();
        $antes = $this->marca();

        $this->actingAs($administrador, 'sanctum')->postJson('/api/administrador/usuarios', [
            'nombre' => 'Ing. Verificadora', 'email' => 'verificadora@cafe.bo',
            'password' => 'password123', 'rol' => 'verificador',
        ])->assertStatus(201);

        $this->assertNotSame($antes, $this->marca());
    }

    public function test_mirar_o_un_intento_fallido_no_cambia_la_marca(): void
    {
        $administrador = User::factory()->administrador()->create();
        $this->actingAs($administrador, 'sanctum')->postJson('/api/administrador/usuarios', [
            'nombre' => 'Uno', 'email' => 'uno@cafe.bo', 'password' => 'password123', 'rol' => 'verificador',
        ])->assertStatus(201);
        $antes = $this->marca();

        // Solo mirar
        $this->actingAs($administrador, 'sanctum')->getJson('/api/administrador/usuarios')->assertStatus(200);
        // Datos incompletos: no se guarda nada
        $this->actingAs($administrador, 'sanctum')->postJson('/api/administrador/usuarios', ['nombre' => 'Sin correo'])->assertStatus(422);
        // Sin cuenta
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/administrador/usuarios', [])->assertStatus(401);
        // Lo que es solo de la propia pantalla
        $this->actingAs($administrador, 'sanctum')->putJson('/api/me/preferencias', [
            'notificar_plagas' => false, 'notificar_stock' => true,
        ])->assertStatus(200);

        $this->assertSame($antes, $this->marca());
    }
}
