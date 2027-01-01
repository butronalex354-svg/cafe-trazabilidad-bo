<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Comprador;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use OpenApi\Attributes as OA;

class GoogleAuthController extends Controller
{
    /**
     * Manda al usuario a la pantalla de consentimiento de Google. Es una
     * navegacion de pagina completa (no una llamada axios/JSON), por eso
     * el boton del frontend hace window.location = esta URL en vez de un
     * fetch/axios.
     */
    #[OA\Get(
        path: '/auth/google/redirect',
        summary: 'Redirige a la pantalla de login de Google',
        description: 'Navegación de página completa (no JSON): el frontend hace window.location a esta URL.',
        tags: ['Autenticación'],
        responses: [new OA\Response(response: 302, description: 'Redirección a accounts.google.com')]
    )]
    public function redirect(Request $request)
    {
        return Socialite::driver('google')->stateless()->redirect();
    }

    /**
     * Google vuelve aca despues de que el usuario acepta. Busca la cuenta
     * por google_id; si no existe, busca por email (para vincular una
     * cuenta ya registrada con email+password); si tampoco existe, crea una
     * cuenta de comprador que entra al momento, como en AutoMaster.
     *
     * Termina con un redirect de vuelta al frontend (SPA), nunca con JSON:
     * es la misma navegacion de pagina completa que empezo en redirect().
     * El token (o el motivo de error) va en la URL para que el frontend lo
     * recoja.
     */
    #[OA\Get(
        path: '/auth/google/callback',
        summary: 'Callback de Google OAuth (uso interno, no se llama a mano)',
        tags: ['Autenticación'],
        responses: [new OA\Response(response: 302, description: 'Redirección de vuelta al frontend con el token o un error')]
    )]
    public function callback(Request $request)
    {
        $frontend = rtrim(config('services.google.frontend_url'), '/');

        try {
            $googleUser = Socialite::driver('google')->stateless()->user();
        } catch (\Exception $e) {
            Log::warning('Fallo el login con Google: ' . $e->getMessage());

            return redirect("{$frontend}/#/login?google_error=fallo");
        }

        // Sin un correo comprobado por Google no se sabe de quien es la cuenta
        $correo = (string) $googleUser->getEmail();
        $datos = (array) ($googleUser->user ?? []);
        $comprobado = $datos['email_verified'] ?? $datos['verified_email'] ?? true;
        if (! $googleUser->getId() || $correo === '' || ! filter_var($comprobado, FILTER_VALIDATE_BOOLEAN)) {
            return redirect("{$frontend}/#/login?google_error=sin_correo");
        }

        $usuario = User::where('google_id', $googleUser->getId())->first();
        $claveVieja = false;

        if (! $usuario) {
            $usuario = User::where('email', $correo)->first();

            if ($usuario) {
                // Cuenta que ya existia con email+password: se vincula, sin
                // tocar su estado actual (si ya estaba aprobada, sigue
                // aprobada; si estaba pendiente/rechazada, sigue igual).
                $cambios = ['google_id' => $googleUser->getId()];

                // Una cuenta de comprador se crea sin comprobar el correo: pudo
                // hacerla otra persona con un correo que no es suyo. Google ya
                // dijo quien es la dueña, asi que la contraseña y las sesiones
                // de antes dejan de servir (puede crear otra en Ajustes). A las
                // demas cuentas las reviso el Administrador.
                if ($usuario->rol === 'comprador' && $usuario->password) {
                    $cambios['password'] = null;
                    $usuario->tokens()->delete();
                    $claveVieja = true;
                }
                $usuario->update($cambios);
            }
        }

        if (! $usuario) {
            // Cuenta nueva: siempre es de comprador y entra al momento, como el
            // registro normal (el pais lo completa despues en Ajustes). Da igual
            // si apreto la G en "Ingresar" o en "Crear cuenta". Productores y
            // verificadores no entran por aca: mandan su "Solicitud de trabajo"
            // y el Administrador la acepta.
            $usuario = DB::transaction(function () use ($googleUser) {
                $usuario = User::create([
                    'nombre' => mb_substr($googleUser->getName() ?: $googleUser->getEmail(), 0, 150),
                    'email' => $googleUser->getEmail(),
                    'google_id' => $googleUser->getId(),
                    'rol' => 'comprador',
                    'estado' => 'aprobado',
                ]);
                Comprador::create(['usuario_id' => $usuario->id]);

                return $usuario;
            });
        }

        if ($usuario->estado !== 'aprobado') {
            return redirect("{$frontend}/#/login?google_error={$usuario->estado}");
        }

        $token = $usuario->createToken('auth_token')->plainTextToken;
        $usuario->forceFill(['ultimo_ingreso' => now()])->saveQuietly();

        return redirect("{$frontend}/#/auth/google/callback?token={$token}" . ($claveVieja ? '&clave=vieja' : ''));
    }
}
