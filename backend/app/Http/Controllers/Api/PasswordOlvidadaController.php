<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\SolicitudPassword;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use OpenApi\Attributes as OA;

/**
 * "¿Olvidaste tu contraseña?" del login. El sistema no tiene servidor de
 * correo: el pedido le llega al Administrador (campana y lista de
 * usuarios), que le pone una contraseña temporal con el boton que ya
 * existia; al entrar, la persona crea la suya.
 *
 * La respuesta es siempre la misma, exista o no el correo, para que nadie
 * pueda averiguar que correos estan registrados.
 */
class PasswordOlvidadaController extends Controller
{
    private const RESPUESTA = 'Listo. Si ese correo está registrado, el administrador te pondrá una contraseña temporal y te la hará llegar. Al entrar con ella, el sistema te pedirá crear una nueva.';

    #[OA\Post(
        path: '/password/olvide',
        summary: 'Pide una contraseña nueva al Administrador (público, sin login)',
        tags: ['Autenticación'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['email'],
            properties: [new OA\Property(property: 'email', type: 'string', format: 'email')]
        )),
        responses: [
            new OA\Response(response: 200, description: 'Siempre el mismo mensaje'),
            new OA\Response(response: 422, description: 'Correo inválido'),
            new OA\Response(response: 429, description: 'Demasiados pedidos seguidos'),
        ]
    )]
    public function pedir(Request $request)
    {
        $validator = Validator::make($request->all(), ['email' => 'required|email|max:150'], [
            'email.required' => 'Escribe tu correo.',
            'email.email' => 'Ese correo no es válido.',
        ]);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $usuario = User::where('email', mb_strtolower(trim($request->email)))->first();
        $puede = $usuario && in_array($usuario->estado, ['aprobado', 'pendiente'], true);

        // Un solo pedido abierto por persona (no se llena la campana si insiste)
        if ($puede && ! SolicitudPassword::where('usuario_id', $usuario->id)->whereNull('atendida_el')->exists()) {
            SolicitudPassword::create(['usuario_id' => $usuario->id, 'created_at' => now()]);
            Auditoria::registrar($usuario->id, $usuario->id, 'pedir_password',
                "{$usuario->nombre} ({$usuario->email}) pidió una contraseña nueva desde \"¿Olvidaste tu contraseña?\".");
        }

        return response()->json(['message' => self::RESPUESTA]);
    }
}
