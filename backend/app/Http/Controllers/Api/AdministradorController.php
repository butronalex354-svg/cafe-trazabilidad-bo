<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alerta;
use App\Models\Auditoria;
use App\Models\Comprador;
use App\Models\Cosecha;
use App\Models\Envio;
use App\Models\Exportacion;
use App\Models\Inventario;
use App\Models\Parcela;
use App\Models\Productor;
use App\Models\Reclamo;
use App\Models\User;
use App\Models\Verificacion;
use App\Models\SolicitudPassword;
use App\Services\Rutas\EstimadorLlegada;
use App\Services\Rutas\PorTierra;
use App\Support\AuditoriaLegible;
use App\Support\AvisosComprador;
use App\Support\DatosDeCarga;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use OpenApi\Attributes as OA;

class AdministradorController extends Controller
{
    /**
     * Corta el paso a cualquiera que no sea administrador, ya que estos
     * endpoints ven datos de TODOS los productores (no estan filtrados
     * por dueño como el resto del sistema).
     */
    private function verificarAdministrador(Request $request)
    {
        if ($request->user()->rol !== 'administrador') {
            abort(response()->json(['message' => 'No autorizado.'], 403));
        }
    }

    /**
     * Lista los usuarios del sistema (RF25), con filtro opcional por
     * rol y estado. Trae los datos de Productor cuando aplica.
     */
    #[OA\Get(
        path: '/administrador/usuarios',
        summary: 'Lista los usuarios del sistema (rol Administrador)',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(name: 'rol', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['productor', 'verificador', 'administrador', 'comprador'])),
            new OA\Parameter(name: 'estado', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['pendiente', 'aprobado', 'rechazado', 'desactivado'])),
        ],
        responses: [new OA\Response(response: 200, description: 'Listado de usuarios'), new OA\Response(response: 403, description: 'No es Administrador')]
    )]
    public function usuarios(Request $request)
    {
        $this->verificarAdministrador($request);

        $query = User::with(['productor', 'comprador'])->orderByDesc('created_at');

        if ($request->filled('rol')) {
            $query->where('rol', $request->input('rol'));
        }
        if ($request->filled('estado')) {
            $query->where('estado', $request->input('estado'));
        }

        // Quien pidio una contraseña nueva con "¿Olvidaste tu contraseña?"
        $pidieron = SolicitudPassword::whereNull('atendida_el')->pluck('created_at', 'usuario_id');

        return response()->json($query->get()->each(function (User $u) use ($pidieron) {
            $u->setAttribute('con_google', ! empty($u->google_id));
            $u->setAttribute('pidio_password', isset($pidieron[$u->id]) ? Carbon::parse($pidieron[$u->id])->toIso8601String() : null);
        }));
    }

    /**
     * Aprueba una cuenta pendiente (productor autoregistrado, RF25).
     */
    #[OA\Put(
        path: '/administrador/usuarios/{id}/aprobar',
        summary: 'Aprueba una cuenta pendiente (RF25)',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Cuenta aprobada'), new OA\Response(response: 403, description: 'No es Administrador')]
    )]
    public function aprobarUsuario(Request $request, $id)
    {
        $this->verificarAdministrador($request);

        $usuario = User::findOrFail($id);
        if (! in_array($usuario->estado, ['pendiente', 'rechazado'], true)) {
            return response()->json(['message' => $usuario->estado === 'aprobado' ? 'Esa cuenta ya estaba aprobada.' : 'Esa cuenta está desactivada: usa «Reactivar».'], 422);
        }
        $eraSolicitud = $usuario->estado === 'pendiente';
        $usuario->estado = 'aprobado';
        $usuario->save();

        Auditoria::registrar($request->user()->id, $usuario->id, 'aprobar_usuario', "Aprobó la cuenta de {$usuario->nombre} ({$usuario->email}).");

        // La persona que pidio trabajo se entera por correo de que ya puede entrar
        if ($eraSolicitud) {
            $trabajo = $usuario->rol === 'verificador' ? 'Verificador de calidad' : 'Productor';
            AvisosComprador::aUnaPersona(
                $usuario->email,
                'Aceptaron tu solicitud de trabajo',
                "Hola {$usuario->nombre}: el administrador aceptó tu solicitud como {$trabajo}. Ya puedes entrar con tu correo y tu contraseña.",
                '/login'
            );
        }

        return response()->json(['message' => 'Cuenta aprobada.', 'usuario' => $usuario]);
    }

    /**
     * Rechaza una cuenta pendiente.
     */
    #[OA\Put(
        path: '/administrador/usuarios/{id}/rechazar',
        summary: 'Rechaza una cuenta pendiente',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Cuenta rechazada'), new OA\Response(response: 403, description: 'No es Administrador')]
    )]
    public function rechazarUsuario(Request $request, $id)
    {
        $this->verificarAdministrador($request);

        $usuario = User::findOrFail($id);
        // Rechazar es para las solicitudes nuevas. A quien ya entra al sistema se lo
        // desactiva (eso ademas le cierra la sesion), y nadie se rechaza a si mismo.
        if ($usuario->estado !== 'pendiente') {
            return response()->json(['message' => $usuario->estado === 'rechazado' ? 'Esa solicitud ya estaba rechazada.' : 'Esa cuenta ya fue aceptada: si no debe entrar, usa «Desactivar».'], 422);
        }
        $eraSolicitud = true;
        $usuario->estado = 'rechazado';
        $usuario->save();

        Auditoria::registrar($request->user()->id, $usuario->id, 'rechazar_usuario', "Rechazó la cuenta de {$usuario->nombre} ({$usuario->email}).");

        if ($eraSolicitud) {
            AvisosComprador::aUnaPersona(
                $usuario->email,
                'Tu solicitud de trabajo no fue aceptada',
                "Hola {$usuario->nombre}: por ahora el administrador no aceptó tu solicitud. Si crees que es un error, escríbele a la cooperativa.",
                '/'
            );
        }

        return response()->json(['message' => 'Cuenta rechazada.', 'usuario' => $usuario]);
    }

    /**
     * Crea directamente una cuenta de Verificador o Administrador (RF25).
     * Estas no se auto-registran desde el formulario publico (ese solo crea
     * Productores), asi que el Administrador es quien las da de alta, ya
     * aprobadas (no pasan por el flujo de pendiente/aprobacion).
     */
    #[OA\Post(
        path: '/administrador/usuarios',
        summary: 'Crea directamente una cuenta de Verificador o Administrador',
        description: 'Estas cuentas no se auto-registran: se crean ya aprobadas, sin pasar por el flujo de pendiente/aprobación.',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['nombre', 'email', 'password', 'rol'],
            properties: [
                new OA\Property(property: 'nombre', type: 'string'),
                new OA\Property(property: 'email', type: 'string', format: 'email'),
                new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 6),
                new OA\Property(property: 'rol', type: 'string', enum: ['verificador', 'administrador']),
            ]
        )),
        responses: [new OA\Response(response: 201, description: 'Cuenta creada'), new OA\Response(response: 403, description: 'No es Administrador')]
    )]
    public function crearUsuario(Request $request)
    {
        $this->verificarAdministrador($request);

        $validator = Validator::make($request->all(), [
            'nombre' => 'required|string|max:150',
            'email' => 'required|email|max:150|unique:usuario,email',
            'password' => ['required', Password::min(8)->letters()->numbers()],
            'rol' => 'required|in:verificador,administrador',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $usuario = User::create([
            'nombre' => $request->nombre,
            'email' => $request->email,
            'password' => $request->password,
            // contraseña temporal: al primer ingreso la persona crea la suya
            'debe_cambiar_password' => true,
            'rol' => $request->rol,
            'estado' => 'aprobado',
        ]);

        Auditoria::registrar($request->user()->id, $usuario->id, 'crear_usuario', "Creó la cuenta de {$usuario->nombre} ({$usuario->email}) con rol {$usuario->rol}.");

        return response()->json(['message' => 'Cuenta creada correctamente.', 'usuario' => $usuario], 201);
    }

    /**
     * Desactiva una cuenta ya aprobada (ej. un verificador que dejo el
     * equipo, o un productor que incumple). Se puede reactivar despues.
     */
    #[OA\Put(
        path: '/administrador/usuarios/{id}/desactivar',
        summary: 'Desactiva una cuenta ya aprobada',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Cuenta desactivada'), new OA\Response(response: 403, description: 'No es Administrador')]
    )]
    public function desactivarUsuario(Request $request, $id)
    {
        $this->verificarAdministrador($request);

        $usuario = User::findOrFail($id);

        // Si el administrador se desactivara a si mismo, el sistema podria
        // quedarse sin nadie que pueda reactivar cuentas.
        if ($usuario->id === $request->user()->id) {
            return response()->json(['message' => 'No puedes desactivar tu propia cuenta.'], 422);
        }

        $usuario->estado = 'desactivado';
        $usuario->save();
        // Cierra sus sesiones abiertas de inmediato (no espera a que venza el token).
        $usuario->tokens()->delete();

        Auditoria::registrar($request->user()->id, $usuario->id, 'desactivar_usuario', "Desactivó la cuenta de {$usuario->nombre} ({$usuario->email}).");

        return response()->json(['message' => 'Cuenta desactivada.', 'usuario' => $usuario]);
    }

    /**
     * Reactiva una cuenta que estaba desactivada.
     */
    #[OA\Put(
        path: '/administrador/usuarios/{id}/reactivar',
        summary: 'Reactiva una cuenta desactivada',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Cuenta reactivada'), new OA\Response(response: 403, description: 'No es Administrador')]
    )]
    public function reactivarUsuario(Request $request, $id)
    {
        $this->verificarAdministrador($request);

        $usuario = User::findOrFail($id);
        if (! in_array($usuario->estado, ['desactivado', 'aprobado'], true)) {
            return response()->json(['message' => 'Esa cuenta no está desactivada: acéptala desde las solicitudes.'], 422);
        }
        $usuario->estado = 'aprobado';
        $usuario->save();

        Auditoria::registrar($request->user()->id, $usuario->id, 'reactivar_usuario', "Reactivó la cuenta de {$usuario->nombre} ({$usuario->email}).");

        return response()->json(['message' => 'Cuenta reactivada.', 'usuario' => $usuario]);
    }

    /**
     * Le pone una contraseña nueva a otra cuenta, para cuando un usuario
     * se olvido la suya. Las contraseñas se guardan cifradas, asi que no
     * hay forma de "ver" la anterior: solo se puede reemplazar.
     */
    #[OA\Put(
        path: '/administrador/usuarios/{id}/password',
        summary: 'Restablece la contraseña de otra cuenta',
        description: 'Cierra las sesiones abiertas de esa cuenta y queda registrado en la auditoría (sin la contraseña).',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['password', 'password_admin'],
            properties: [
                new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 8, description: 'Contraseña temporal: la persona debe cambiarla al ingresar'),
                new OA\Property(property: 'password_admin', type: 'string', format: 'password', description: 'Contraseña del administrador, para confirmar'),
            ]
        )),
        responses: [
            new OA\Response(response: 200, description: 'Contraseña restablecida'),
            new OA\Response(response: 403, description: 'No es Administrador'),
            new OA\Response(response: 422, description: 'Contraseña débil o es la cuenta propia'),
        ]
    )]
    public function restablecerPassword(Request $request, $id)
    {
        $this->verificarAdministrador($request);

        $usuario = User::findOrFail($id);

        // La propia se cambia desde "Cambiar contraseña", que pide la actual:
        // asi, si alguien encuentra la sesion del administrador abierta, no
        // puede quedarse con la cuenta cambiandole la clave sin saberla.
        if ($usuario->id === $request->user()->id) {
            return response()->json(['message' => 'Para tu propia cuenta usa "Cambiar contraseña".'], 422);
        }

        $validator = Validator::make($request->all(), [
            'password' => ['required', Password::min(8)->letters()->numbers()],
            'password_admin' => 'required|string',
        ], [
            'password_admin.required' => 'Escribe tu contraseña de administrador para confirmar.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        // Confirmacion: si alguien encuentra la sesion del administrador
        // abierta, no puede cambiar contraseñas sin saber la de el.
        $admin = $request->user();
        if (! $admin->password || ! Hash::check($request->password_admin, $admin->password)) {
            return response()->json(['message' => 'Tu contraseña de administrador no es correcta.'], 422);
        }

        // Queda como contraseña TEMPORAL: al entrar, la persona tiene que
        // crear la suya (ver ExigirCambioPassword), asi el administrador nunca
        // conoce la definitiva.
        $usuario->update(['password' => $request->password, 'debe_cambiar_password' => true]);
        SolicitudPassword::where('usuario_id', $usuario->id)->whereNull('atendida_el')->update(['atendida_el' => now()]);
        // Cierra las sesiones que tuviera abiertas: si alguien mas estaba
        // usando la cuenta, deja de tener acceso desde ya.
        $usuario->tokens()->delete();

        Auditoria::registrar($admin->id, $usuario->id, 'restablecer_password', "Le puso una contraseña temporal a {$usuario->nombre} ({$usuario->email}); deberá cambiarla al ingresar.");

        return response()->json(['message' => 'Contraseña temporal asignada.']);
    }

    /**
     * Elimina una cuenta SOLO si no tiene datos (ej. una cuenta mal creada o
     * de prueba que quedo vacia). Si ya tiene parcelas, lotes o
     * verificaciones no se borra: se debe desactivar, para que la
     * trazabilidad de esos lotes y sus QR sigan funcionando.
     */
    #[OA\Delete(
        path: '/administrador/usuarios/{id}',
        summary: 'Elimina una cuenta que no tiene datos registrados',
        description: 'Si la cuenta ya tiene parcelas, lotes, verificaciones o acciones de administrador, responde 422 y hay que desactivarla en su lugar.',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Cuenta eliminada'),
            new OA\Response(response: 403, description: 'No es Administrador'),
            new OA\Response(response: 422, description: 'Tiene datos registrados o es la cuenta propia'),
        ]
    )]
    public function eliminarUsuario(Request $request, $id)
    {
        $this->verificarAdministrador($request);

        $usuario = User::with('productor')->findOrFail($id);

        if ($usuario->id === $request->user()->id) {
            return response()->json(['message' => 'No puedes eliminar tu propia cuenta.'], 422);
        }

        $datos = $this->datosQueImpidenEliminar($usuario);
        if ($datos) {
            return response()->json([
                'message' => "No se puede eliminar a {$usuario->nombre}: {$datos}. Desactiva la cuenta en su lugar, así sus registros (y los QR de sus lotes) siguen funcionando.",
            ], 422);
        }

        DB::transaction(function () use ($usuario) {
            if ($usuario->productor) {
                Alerta::where('productor_id', $usuario->productor->id)->delete();
                $usuario->productor->delete();
            }
            $usuario->tokens()->delete();
            $usuario->delete();
        });

        // usuario_afectado_id va vacio porque la cuenta ya no existe; el
        // nombre y el correo quedan en la descripcion.
        Auditoria::registrar($request->user()->id, null, 'eliminar_usuario', "Eliminó la cuenta de {$usuario->nombre} ({$usuario->email}), rol {$usuario->rol}, que no tenía datos registrados.");

        return response()->json(['message' => 'Cuenta eliminada.']);
    }

    /**
     * Devuelve lo que la cuenta ya tiene registrado (en palabras, para el
     * mensaje), o null si esta vacia y se puede eliminar.
     */
    /**
     * RF25: el Administrador cambia el rol de una cuenta (por ejemplo, un
     * productor que pasa a ser verificador). Reglas:
     *  - no puede cambiar su propio rol (para no quedarse sin acceso);
     *  - un productor con parcelas no deja de ser productor (sus lotes y QR
     *    quedarian sin dueño);
     *  - la persona vuelve a iniciar sesion para entrar con su nuevo rol.
     */
    #[OA\Put(
        path: '/administrador/usuarios/{id}/rol',
        summary: 'Cambia el rol de una cuenta (RF25)',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['rol'],
            properties: [new OA\Property(property: 'rol', type: 'string', enum: ['productor', 'verificador', 'administrador'])]
        )),
        responses: [
            new OA\Response(response: 200, description: 'Rol cambiado'),
            new OA\Response(response: 403, description: 'No es Administrador'),
            new OA\Response(response: 422, description: 'Cuenta propia, mismo rol o productor con parcelas'),
        ]
    )]
    public function cambiarRol(Request $request, $id)
    {
        $this->verificarAdministrador($request);

        $validator = Validator::make($request->all(), [
            'rol' => 'required|in:productor,verificador,administrador',
        ], [
            'rol.required' => 'Elige el rol nuevo.',
            'rol.in' => 'Ese rol no existe.',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $usuario = User::with('productor')->findOrFail($id);
        $nombres = ['productor' => 'Productor', 'verificador' => 'Verificador', 'administrador' => 'Administrador'];
        $anterior = $usuario->rol;
        $nuevo = $request->rol;

        if ($usuario->id === $request->user()->id) {
            return response()->json(['message' => 'No puedes cambiar tu propio rol. Pídeselo a otro administrador.'], 422);
        }

        if ($anterior === 'comprador') {
            return response()->json(['message' => "{$usuario->nombre} es comprador: esa cuenta no cambia de rol. Si también produce o verifica, que cree otra cuenta."], 422);
        }

        if ($anterior === $nuevo) {
            return response()->json(['message' => "{$usuario->nombre} ya es {$nombres[$nuevo]}."], 422);
        }

        if ($anterior === 'productor' && $usuario->productor && $usuario->productor->parcelas()->exists()) {
            return response()->json([
                'message' => "{$usuario->nombre} tiene parcelas y lotes registrados como productor: si cambia de rol, sus lotes y sus QR quedarían sin dueño. Crea una cuenta nueva para el otro rol.",
            ], 422);
        }

        DB::transaction(function () use ($usuario, $nuevo) {
            $usuario->update(['rol' => $nuevo]);

            if ($nuevo === 'productor' && ! $usuario->productor) {
                Productor::create(['usuario_id' => $usuario->id, 'nombre_completo' => $usuario->nombre]);
            }

            // Entra de nuevo para que el sistema le muestre lo de su rol nuevo
            $usuario->tokens()->delete();
        });

        Auditoria::registrar(
            $request->user()->id,
            $usuario->id,
            'cambiar_rol',
            "Cambió el rol de {$usuario->nombre} ({$usuario->email}) de {$nombres[$anterior]} a {$nombres[$nuevo]}.",
            ['cambios' => [['campo' => 'Rol', 'antes' => $nombres[$anterior], 'despues' => $nombres[$nuevo]]]]
        );

        return response()->json([
            'message' => "Ahora {$usuario->nombre} es {$nombres[$nuevo]}. La próxima vez que entre verá lo de su nuevo rol.",
            'usuario' => $usuario->fresh(),
        ]);
    }

    private function datosQueImpidenEliminar(User $usuario): ?string
    {
        $cantidad = fn (int $n, string $uno, string $varios) => $n . ' ' . ($n === 1 ? $uno : $varios);
        $partes = [];

        if ($usuario->productor) {
            $parcelas = $usuario->productor->parcelas()->count();
            if ($parcelas > 0) {
                $lotes = Cosecha::whereIn('parcela_id', $usuario->productor->parcelas()->select('id'))->count();
                $partes[] = 'tiene ' . $cantidad($parcelas, 'parcela', 'parcelas')
                    . ($lotes > 0 ? ' y ' . $cantidad($lotes, 'lote', 'lotes') : '') . ' registrados';
            }
        }

        if ($usuario->comprador) {
            $compras = $usuario->comprador->exportaciones()->count();
            if ($compras > 0) {
                $partes[] = 'compró ' . $cantidad($compras, 'lote', 'lotes') . ' (lo sigue en "Mis compras")';
            }
        }

        $verificaciones = Verificacion::where('verificador_id', $usuario->id)->count();
        if ($verificaciones > 0) {
            $partes[] = 'revisó ' . $cantidad($verificaciones, 'solicitud de verificación', 'solicitudes de verificación');
        }

        $suelos = Parcela::where('verificador_id', $usuario->id)->count();
        if ($suelos > 0) {
            $partes[] = 'definió el suelo de ' . $cantidad($suelos, 'parcela', 'parcelas');
        }

        // Solo para administradores: lo que hicieron queda en la auditoria y
        // al borrarlos se perderia quien lo hizo. (Un productor que edito
        // sus propios datos tambien figura ahi, pero eso no cuenta.)
        if ($usuario->rol === 'administrador') {
            $acciones = Auditoria::where('usuario_id', $usuario->id)->count();
            if ($acciones > 0) {
                $partes[] = 'tiene ' . $cantidad($acciones, 'acción registrada', 'acciones registradas') . ' en Auditoría';
            }
        }

        return $partes ? implode('; ', $partes) : null;
    }

    /**
     * Reportes generales para el panel del Administrador (supervision
     * general del sistema, segun la tabla de actores del documento de
     * requerimientos).
     */
    #[OA\Get(
        path: '/administrador/reportes',
        summary: 'Reportes generales del sistema',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        responses: [new OA\Response(response: 200, description: 'Cuentas pendientes, productores, parcelas, lotes por estado, alertas sin resolver'), new OA\Response(response: 403, description: 'No es Administrador')]
    )]
    public function reportes(Request $request)
    {
        $this->verificarAdministrador($request);

        return response()->json([
            'cuentas_pendientes' => User::where('estado', 'pendiente')->count(),
            'productores_aprobados' => User::where('rol', 'productor')->where('estado', 'aprobado')->count(),
            'compradores' => User::where('rol', 'comprador')->where('estado', 'aprobado')->count(),
            'total_parcelas' => Parcela::count(),
            'total_lotes' => Cosecha::count(),
            'lotes_por_estado' => Inventario::selectRaw('estado, count(*) as total')
                ->groupBy('estado')
                ->pluck('total', 'estado'),
            'alertas_sin_resolver' => Alerta::where('resuelta', false)->count(),
        ]);
    }

    /**
     * Historial de auditoria (RF27): quien hizo que y cuando (cuentas,
     * parcelas, lotes, procesamiento, calidad, verificacion, exportacion,
     * envios, reclamos y copias de seguridad).
     * Filtros: ?buscar=texto&desde=AAAA-MM-DD&hasta=AAAA-MM-DD&tipo=...&pagina=1
     * De a 20 por pagina (boton "Ver más" en la pantalla).
     */
    #[OA\Get(
        path: '/administrador/auditoria',
        summary: 'Historial de auditoría (RF27)',
        description: 'Quién hizo qué y cuándo, con búsqueda por texto, rango de fechas (hora de Bolivia), tipo y páginas de 20.',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(name: 'buscar', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'desde', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'hasta', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'tipo', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['cuentas', 'lotes', 'procesamiento', 'verificacion', 'exportacion', 'compras', 'respaldos'])),
            new OA\Parameter(name: 'pagina', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)),
        ],
        responses: [new OA\Response(response: 200, description: '{ registros, total, pagina, hay_mas }'), new OA\Response(response: 403, description: 'No es Administrador')]
    )]
    public function auditoria(Request $request)
    {
        $this->verificarAdministrador($request);

        $validator = Validator::make($request->all(), [
            'buscar' => 'nullable|string|max:100',
            'desde' => 'bail|nullable|string|date_format:Y-m-d',
            'hasta' => 'bail|nullable|string|date_format:Y-m-d' . ($request->filled('desde') && is_string($request->input('desde')) ? '|after_or_equal:desde' : ''),
            'tipo' => 'nullable|in:' . implode(',', array_keys(AuditoriaLegible::TIPOS)),
            'pagina' => 'nullable|integer|min:1|max:1000000',
        ], [
            'hasta.after_or_equal' => 'La fecha "Hasta" no puede ser anterior a "Desde".',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        // Las fechas que elige el administrador son de Bolivia; created_at esta en UTC.
        $zona = config('app.zona_local');

        $consulta = Auditoria::query()
            ->when($request->filled('desde'), fn ($q) => $q->where('created_at', '>=', Carbon::parse($request->desde, $zona)->startOfDay()->utc()))
            ->when($request->filled('hasta'), fn ($q) => $q->where('created_at', '<=', Carbon::parse($request->hasta, $zona)->endOfDay()->utc()))
            ->when($request->filled('tipo'), fn ($q) => AuditoriaLegible::filtrarTipo($q, $request->tipo))
            ->when($request->filled('buscar'), function ($q) use ($request) {
                $texto = '%' . addcslashes(trim($request->buscar), '%_\\') . '%';
                $persona = fn ($u) => $u->where('nombre', 'like', $texto)->orWhere('email', 'like', $texto);
                $q->where(fn ($w) => $w->where('descripcion', 'like', $texto)
                    ->orWhere('accion', 'like', $texto)
                    ->orWhereHas('usuario', $persona)
                    ->orWhereHas('usuarioAfectado', $persona));
            });

        $porPagina = 20;
        $pagina = max(1, (int) $request->integer('pagina', 1));
        $total = (clone $consulta)->count();

        AuditoriaLegible::olvidar();
        $registros = $consulta
            ->with(['usuario:id,nombre,email,rol', 'usuarioAfectado:id,nombre,email,rol'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->skip(($pagina - 1) * $porPagina)
            ->take($porPagina)
            ->get()
            ->each(function (Auditoria $r) {
                // Las entradas viejas ("Se creó el registro #9 en la tabla ...") se muestran claras.
                [$r->descripcion, $r->datos] = AuditoriaLegible::legible($r->accion, $r->descripcion, $r->datos);
            });

        return response()->json([
            'registros' => $registros,
            'total' => $total,
            'pagina' => $pagina,
            'hay_mas' => $pagina * $porPagina < $total,
        ]);
    }

    /**
     * RF23: lotes ya verificados por el Verificador, listos para que el
     * Administrador autorice su exportacion final. Se excluyen los que ya
     * fueron exportados.
     */
    #[OA\Get(
        path: '/administrador/lotes-para-exportar',
        summary: 'Lotes ya verificados, listos para autorizar exportación (RF23)',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        responses: [new OA\Response(response: 200, description: 'Lotes verificados aún no exportados'), new OA\Response(response: 403, description: 'No es Administrador')]
    )]
    public function lotesParaExportar(Request $request)
    {
        $this->verificarAdministrador($request);

        $cosechas = Cosecha::whereHas('verificacion', function ($q) {
            $q->where('estado', 'verificado');
        })
            ->whereHas('inventario', function ($q) {
                $q->where('estado', '!=', 'exportado');
            })
            ->with(['parcela.productor', 'verificacion', 'inventario'])
            // cuantos compradores lo estan pidiendo
            ->withCount([
                'pedidos as pedidos_abiertos' => fn ($q) => $q->where('tipo', 'compra')->whereIn('estado', \App\Models\PedidoCompra::ABIERTOS),
                // ya aceptaron la oferta: falta venderles
                'pedidos as ofertas_aceptadas' => fn ($q) => $q->where('estado', 'aceptado'),
            ])
            ->orderByDesc('id')
            ->get();

        return response()->json($cosechas);
    }

    /**
     * RF23: autoriza la exportacion final de un lote ya verificado. Marca el
     * inventario como "exportado" (la misma mecanica que ya existia, pero
     * ahora es una accion exclusiva del Administrador, no del productor).
     */
    #[OA\Put(
        path: '/administrador/lotes/{id}/autorizar-exportacion',
        summary: 'Autoriza la exportación final de un lote verificado (RF23)',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID de la cosecha (lote)')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['pais_destino', 'ciudad_destino', 'medio_transporte'],
            properties: [
                new OA\Property(property: 'pais_destino', type: 'string', example: 'Alemania'),
                new OA\Property(property: 'ciudad_destino', type: 'string', example: 'Hamburgo'),
                new OA\Property(property: 'comprador', type: 'string', description: 'No se muestra en la página pública del QR (si se elige comprador_id, sale de su cuenta)'),
                new OA\Property(property: 'comprador_id', type: 'integer', nullable: true, description: 'Cuenta del comprador: lo ve en "Mis compras"'),
                new OA\Property(property: 'medio_transporte', type: 'string', enum: ['camion', 'barco'], description: 'camion: por tierra hasta el destino (solo países de Sudamérica a los que se llega por carretera); barco: en camión hasta el puerto y de ahí por mar'),
                new OA\Property(property: 'puerto_embarque', type: 'string', enum: ['arica', 'iquique', 'ilo', 'matarani'], nullable: true, description: 'Solo en barco (Arica si no se indica)'),
                new OA\Property(property: 'kg', type: 'number', nullable: true, description: 'Cuánto se manda (si no se indica, lo que quedaba en inventario)'),
                new OA\Property(property: 'sacos', type: 'integer', nullable: true, example: 10),
                new OA\Property(property: 'chofer_nombre', type: 'string', nullable: true, description: 'No sale en la página pública'),
                new OA\Property(property: 'placa', type: 'string', nullable: true, description: 'No sale en la página pública'),
                new OA\Property(property: 'transportista', type: 'string', nullable: true, description: 'No sale en la página pública'),
                new OA\Property(property: 'precinto', type: 'string', nullable: true, description: 'No sale en la página pública'),
                new OA\Property(property: 'numero_guia', type: 'string', nullable: true, description: 'Número de contenedor'),
                new OA\Property(property: 'enlace_seguimiento', type: 'string', format: 'uri', nullable: true, description: 'Página de seguimiento de la naviera'),
                new OA\Property(property: 'precio_productor_bs', type: 'number', nullable: true, description: 'Precio pagado al productor, en Bs por quintal (46 kg)'),
                new OA\Property(property: 'mostrar_precio', type: 'boolean', nullable: true, description: 'Mostrar ese precio en la página pública del QR'),
                new OA\Property(property: 'lat_destino', type: 'number', nullable: true),
                new OA\Property(property: 'lng_destino', type: 'number', nullable: true),
            ]
        )),
        responses: [
            new OA\Response(response: 200, description: 'Exportación autorizada'),
            new OA\Response(response: 403, description: 'No es Administrador'),
            new OA\Response(response: 422, description: 'El lote todavía no fue verificado, o faltan datos del destino'),
        ]
    )]
    public function autorizarExportacion(Request $request, int $cosechaId)
    {
        $this->verificarAdministrador($request);

        $cosecha = Cosecha::with(['verificacion', 'inventario'])->findOrFail($cosechaId);

        if (! $cosecha->verificacion || $cosecha->verificacion->estado !== 'verificado') {
            return response()->json(['message' => 'Este lote todavía no fue verificado.'], 422);
        }

        if (! $cosecha->inventario) {
            return response()->json(['message' => 'Este lote no tiene registro de inventario.'], 422);
        }
        if ($cosecha->inventario->estado === 'exportado') {
            return response()->json(['message' => 'Este lote ya se exportó. El comprador y los datos de la carga se cambian desde la tarjeta del envío.'], 422);
        }

        // A donde va el lote: el comprador de otro pais lo ve en la pagina
        // del QR (menos el nombre del comprador) y sirve para el mapa de la ruta.
        $validator = Validator::make($request->all(), DatosDeCarga::reglas() + [
            'pais_destino' => 'required|string|max:80',
            'ciudad_destino' => 'required|string|max:120',
            'comprador' => 'required_without:comprador_id|nullable|string|max:150',
            'comprador_id' => 'nullable|integer|exists:comprador,id',
            // Bolivia no tiene mar: o va en camion hasta el destino, o en camion
            // hasta un puerto y de ahi en barco. (Avion ya no: casi no se usa para cafe.)
            'medio_transporte' => ['required', 'in:camion,barco', function ($campo, $valor, $falla) use ($request) {
                $pais = $request->input('pais_destino');
                if ($valor === 'camion' && is_string($pais) && trim($pais) !== '' && ! PorTierra::llega($pais)) {
                    $falla("A {$pais} no se llega solo en camión: hay mar de por medio. Elige «Camión y barco».");
                }
            }],
            'puerto_embarque' => 'nullable|in:' . implode(',', array_keys(config('rutas.puertos'))),
            'precio_productor_bs' => 'nullable|numeric|min:0|max:100000',
            'mostrar_precio' => 'nullable|boolean',
            'lat_destino' => 'nullable|numeric|between:-90,90|required_with:lng_destino',
            'lng_destino' => 'nullable|numeric|between:-180,180|required_with:lat_destino',
        ], DatosDeCarga::mensajes() + [
            'pais_destino.required' => 'Indica el país de destino.',
            'ciudad_destino.required' => 'Indica la ciudad o puerto de destino.',
            'comprador.required_without' => 'Indica quién compra el lote.',
            'comprador_id.exists' => 'Ese comprador no existe.',
            'medio_transporte.required' => 'Elige el medio de transporte.',
            'medio_transporte.in' => 'El transporte puede ser en camión (por tierra) o en barco (en camión hasta el puerto y luego por mar).',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        // Si compra alguien con cuenta, su nombre (o su empresa) sale de ahi
        $cuentaComprador = $request->filled('comprador_id') ? Comprador::with('usuario')->find($request->comprador_id) : null;
        $nombreComprador = $request->input('comprador') ?: $cuentaComprador?->nombreParaMostrar();

        $carga = DatosDeCarga::limpiar($request->all());
        // Si no se dice cuanto va, va todo lo que quedaba en el inventario
        if (($carga['kg'] ?? null) === null && $cosecha->inventario->cantidad_disponible > 0) {
            $carga['kg'] = (float) $cosecha->inventario->cantidad_disponible;
        }

        $exportado = DB::transaction(function () use ($cosecha, $request, $cuentaComprador, $nombreComprador, $carga) {
            // Con candado: dos administradores (o dos toques) no exportan el mismo lote dos veces, ni sale
            // uno que el verificador acaba de observar
            Cosecha::whereKey($cosecha->id)->lockForUpdate()->first();
            if ($cosecha->verificacion()->value('estado') !== 'verificado') {
                return false;
            }
            if (Inventario::whereKey($cosecha->inventario->id)->lockForUpdate()->value('estado') === 'exportado') {
                return false;
            }
            $cosecha->inventario->update([
                'estado' => 'exportado',
                'cantidad_disponible' => 0,
                'fecha_actualizacion' => now(config('app.zona_local'))->toDateString(),
            ]);
            $puerto = $request->medio_transporte === 'barco'
                ? config('rutas.puertos.' . ($request->input('puerto_embarque') ?: 'arica'))
                : null;
            Exportacion::updateOrCreate(['cosecha_id' => $cosecha->id], $request->only([
                'pais_destino', 'ciudad_destino', 'medio_transporte', 'lat_destino', 'lng_destino', 'precio_productor_bs',
            ]) + $carga + [
                'comprador' => $nombreComprador,
                'comprador_id' => $cuentaComprador?->id,
                'mostrar_precio' => $request->boolean('mostrar_precio', true),
                'puerto_embarque' => $puerto['nombre'] ?? null,
                'lat_puerto' => $puerto['lat'] ?? null,
                'lng_puerto' => $puerto['lng'] ?? null,
            ]);

            // Su pedido queda "vendido" y los de otros compradores se cierran
            PedidoCompraController::alVender($cosecha->id, $cuentaComprador?->id, $request->user()->id);

            return true;
        });
        if (! $exportado) {
            return response()->json(['message' => 'Este lote ya se exportó o dejó de estar verificado.'], 422);
        }

        $transporte = ['camion' => 'Camión', 'barco' => 'Camión y barco'][$request->medio_transporte];
        $puertoElegido = $request->medio_transporte === 'barco' ? config('rutas.puertos.' . ($request->input('puerto_embarque') ?: 'arica') . '.nombre') : null;
        Auditoria::registrar($request->user()->id, null, 'autorizar_exportacion',
            "Autorizó la exportación del lote {$cosecha->codigo_trazabilidad} a {$request->ciudad_destino}, {$request->pais_destino}.",
            ['lote' => $cosecha->codigo_trazabilidad, 'valores' => array_values(array_filter([
                ['campo' => 'País de destino', 'valor' => $request->pais_destino],
                ['campo' => 'Ciudad o puerto', 'valor' => $request->ciudad_destino],
                ['campo' => 'Comprador', 'valor' => $nombreComprador . ($cuentaComprador ? ' (con cuenta en el sistema)' : '')],
                ['campo' => 'Transporte', 'valor' => $transporte],
                $puertoElegido ? ['campo' => 'Puerto de embarque', 'valor' => $puertoElegido] : null,
                ...DatosDeCarga::valores($cosecha->exportacion()->first(), array_diff(array_keys(DatosDeCarga::CAMPOS), ['enlace_seguimiento'])),
                $request->filled('precio_productor_bs') ? ['campo' => 'Precio al productor', 'valor' => number_format((float) $request->precio_productor_bs, 2, ',', '.') . ' Bs por quintal'] : null,
            ]))]);

        return response()->json([
            'message' => 'Exportación autorizada.',
            'inventario' => $cosecha->inventario->fresh(),
            'exportacion' => $cosecha->exportacion()->first(),
        ]);
    }

    /**
     * Que va y quien lo lleva: se completa cuando se sabe (el chofer, la placa,
     * el precinto y el contenedor se conocen al cargar, no al autorizar).
     */
    #[OA\Put(
        path: '/administrador/lotes/{id}/carga',
        summary: 'Cambia los datos de la carga: kg, sacos, chofer, placa, empresa, precinto y contenedor',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID de la cosecha (lote)')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'kg', type: 'number', nullable: true),
            new OA\Property(property: 'sacos', type: 'integer', nullable: true),
            new OA\Property(property: 'chofer_nombre', type: 'string', nullable: true),
            new OA\Property(property: 'placa', type: 'string', nullable: true),
            new OA\Property(property: 'transportista', type: 'string', nullable: true),
            new OA\Property(property: 'precinto', type: 'string', nullable: true),
            new OA\Property(property: 'numero_guia', type: 'string', nullable: true),
            new OA\Property(property: 'enlace_seguimiento', type: 'string', nullable: true),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'Datos guardados'),
            new OA\Response(response: 422, description: 'Dato inválido, el lote no fue exportado o el comprador ya lo recibió'),
        ]
    )]
    public function datosDeCarga(Request $request, int $cosechaId)
    {
        $this->verificarAdministrador($request);

        $cosecha = Cosecha::with('exportacion')->findOrFail($cosechaId);
        $x = $cosecha->exportacion;
        if (! $x) {
            return response()->json(['message' => 'Primero autoriza la exportación de este lote.'], 422);
        }
        // Despues de recibir ya no: es contra lo que el comprador comparo
        if ($x->recibido_el) {
            return response()->json(['message' => 'El comprador ya confirmó que le llegó: los datos de la carga no se pueden cambiar.'], 422);
        }

        $validator = Validator::make($request->all(), DatosDeCarga::reglas(), DatosDeCarga::mensajes());
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $antes = $x->only(array_keys(DatosDeCarga::CAMPOS));
        $x->update(DatosDeCarga::limpiar($request->all()));
        $x->refresh();

        $cambios = [];
        foreach (DatosDeCarga::CAMPOS as $campo => $nombre) {
            $a = DatosDeCarga::mostrar($campo, $antes[$campo]);
            $d = DatosDeCarga::mostrar($campo, $x->$campo);
            if ($a !== $d) {
                $cambios[] = ['campo' => $nombre, 'antes' => $a, 'despues' => $d];
            }
        }
        if ($cambios) {
            Auditoria::registrar($request->user()->id, null, 'datos_carga',
                "Cambió los datos de la carga del lote {$cosecha->codigo_trazabilidad}.",
                ['lote' => $cosecha->codigo_trazabilidad, 'cambios' => $cambios]);
        }

        return response()->json(['message' => 'Datos de la carga guardados.', 'exportacion' => $x]);
    }

    /**
     * Lotes ya exportados, con su linea de tiempo de envio, para que el
     * Administrador le vaya agregando el estado del transporte hasta que
     * llegue al comprador.
     */
    #[OA\Get(
        path: '/administrador/lotes-exportados',
        summary: 'Lotes ya exportados, con su línea de tiempo de envío',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        responses: [new OA\Response(response: 200, description: 'Lotes exportados con sus envíos'), new OA\Response(response: 403, description: 'No es Administrador')]
    )]
    public function lotesExportados(Request $request)
    {
        $this->verificarAdministrador($request);

        $cosechas = Cosecha::whereHas('inventario', function ($q) {
            $q->where('estado', 'exportado');
        })
            ->with([
            'parcela.productor',
            'exportacion.cuentaComprador.usuario:id,nombre,email',
            'envios' => fn ($q) => $q->orderBy('fecha')->orderBy('id'),
            'fotosEntrega' => fn ($q) => $q->orderBy('id'),
            'documentos' => fn ($q) => $q->orderBy('id'),
        ])
            ->orderByDesc('id')
            ->get();

        return response()->json($cosechas);
    }

    /**
     * Agrega un nuevo estado a la linea de tiempo de envio de un lote ya
     * exportado (no reemplaza los anteriores, los va acumulando). No
     * requiere GPS ni una empresa de transporte real: el Administrador lo
     * carga a mano a medida que avanza el envio.
     */
    #[OA\Post(
        path: '/administrador/lotes/{id}/envio',
        summary: 'Agrega un nuevo estado a la línea de tiempo de envío de un lote exportado',
        description: 'Se acumula (no reemplaza los anteriores): listo_transporte -> en_transito -> en_aduana -> entregado.',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID de la cosecha (lote)')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['estado', 'fecha'],
            properties: [
                new OA\Property(property: 'estado', type: 'string', enum: ['listo_transporte', 'en_transito', 'en_aduana', 'entregado']),
                new OA\Property(property: 'fecha', type: 'string', format: 'date'),
                new OA\Property(property: 'nota', type: 'string', nullable: true),
                new OA\Property(property: 'lugar', type: 'string', nullable: true, example: 'Puerto de Arica, Chile'),
                new OA\Property(property: 'lat', type: 'number', nullable: true, description: 'Punto GPS del lote en esta etapa'),
                new OA\Property(property: 'lng', type: 'number', nullable: true),
                new OA\Property(property: 'medio', type: 'string', enum: ['camion', 'barco'], nullable: true, description: 'Cómo llegó hasta aquí (si no se indica, se deduce: desde el puerto en adelante es barco)'),
            ]
        )),
        responses: [
            new OA\Response(response: 201, description: 'Estado de envío agregado'),
            new OA\Response(response: 403, description: 'No es Administrador'),
            new OA\Response(response: 422, description: 'El lote todavía no fue exportado'),
        ]
    )]
    public function agregarEstadoEnvio(Request $request, int $cosechaId, EstimadorLlegada $estimador)
    {
        $this->verificarAdministrador($request);

        $cosecha = Cosecha::with(['inventario', 'exportacion', 'parcela'])->findOrFail($cosechaId);

        if (! $cosecha->inventario || $cosecha->inventario->estado !== 'exportado') {
            return response()->json(['message' => 'Este lote todavía no fue exportado.'], 422);
        }

        $validator = Validator::make($request->all(), [
            'estado' => 'required|in:listo_transporte,en_transito,en_aduana,entregado',
            // Puede ser una fecha estimada (futura), pero de este viaje: ni de hace anios ni de dentro de anios
            'fecha' => 'bail|required|string|date_format:Y-m-d|after_or_equal:' . now()->subYears(2)->toDateString() . '|before_or_equal:' . now()->addYear()->toDateString(),
            'nota' => 'nullable|string|max:255',
            // donde estaba el lote en esta etapa (lo toma el GPS del celular o se marca en el mapa)
            'lugar' => 'nullable|string|max:150',
            'lat' => 'nullable|numeric|between:-90,90|required_with:lng',
            'lng' => 'nullable|numeric|between:-180,180|required_with:lat',
            'medio' => 'nullable|in:camion,barco',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($cosecha->envios()->where('estado', 'entregado')->exists()) {
            return response()->json(['message' => 'Este lote ya fue entregado: no se pueden agregar más estados.'], 422);
        }

        // Entregado sin marcar el punto en el mapa: fue en el destino
        $x = $cosecha->exportacion;
        $entregado = $request->estado === 'entregado';
        if ($entregado && ! $request->filled('lat') && $x?->lat_destino !== null) {
            $request->merge([
                'lat' => $x->lat_destino,
                'lng' => $x->lng_destino,
                'lugar' => $request->lugar ?: mb_substr(implode(', ', array_filter([$x->ciudad_destino, $x->pais_destino])), 0, 150),
            ]);
        }

        // Por donde viajo hasta este punto (carretera, mar o el GPS del chofer).
        // Un envio en camion nunca tiene tramos por mar.
        $medio = match (true) {
            $x?->medio_transporte !== 'barco' => 'camion',
            $entregado && $estimador->medioDeLaEntrega($cosecha) === 'barco' => 'barco',
            default => $request->input('medio') ?: $estimador->medioSugerido($cosecha),
        };
        $tramos = $request->filled('lat')
            ? $estimador->caminoHasta($cosecha, $medio, (float) $request->lat, (float) $request->lng)
            : [];

        $envio = Envio::create([
            'cosecha_id' => $cosecha->id,
            'estado' => $request->estado,
            'fecha' => $request->fecha,
            'nota' => $request->nota,
            'lugar' => $request->lugar,
            'lat' => $request->lat,
            'lng' => $request->lng,
            // El comprador pudo decir "ya me llego" antes de que se cargara la entrega
            'confirmado' => $entregado && $x?->recibido_el !== null,
            'created_at' => now(),
        ] + Envio::delCamino($tramos) + ['medio' => $medio]);
        $partes = $envio->tramos ?? ($tramos ? [['medio' => $envio->medio, 'km' => $envio->distancia_km]] : []);

        $donde = $request->lugar ? " en {$request->lugar}" : '';
        $estado = AuditoriaLegible::ESTADOS_ENVIO[$request->estado];
        Auditoria::registrar($request->user()->id, null, 'agregar_estado_envio',
            "Actualizó el envío del lote {$cosecha->codigo_trazabilidad} a \"{$estado}\"{$donde}.",
            ['lote' => $cosecha->codigo_trazabilidad, 'valores' => array_values(array_filter([
                ['campo' => 'Estado', 'valor' => $estado],
                ['campo' => 'Fecha', 'valor' => Carbon::parse($request->fecha)->format('d/m/Y')],
                $request->lugar ? ['campo' => 'Lugar', 'valor' => $request->lugar] : null,
                $request->filled('lat') ? ['campo' => 'Coordenadas', 'valor' => round((float) $request->lat, 6) . ', ' . round((float) $request->lng, 6)] : null,
                $partes ? ['campo' => 'Tramo', 'valor' => implode(' · ', array_map(
                    fn ($t) => ($t['medio'] === 'barco' ? 'Por mar' : 'Por carretera') . ': ' . number_format($t['km'], 1, ',', '.') . ' km', $partes
                ))] : null,
                $request->nota ? ['campo' => 'Nota', 'valor' => $request->nota] : null,
            ]))]);

        return response()->json(['message' => 'Estado de envío agregado.', 'envio' => $envio], 201);
    }

    /**
     * RF22: bandeja de reclamos registrados por compradores desde la pagina
     * publica de trazabilidad.
     */
    #[OA\Get(
        path: '/administrador/reclamos',
        summary: 'Bandeja de reclamos registrados por compradores (RF22)',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'estado', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['pendiente', 'atendido']))],
        responses: [new OA\Response(response: 200, description: 'Listado de reclamos'), new OA\Response(response: 403, description: 'No es Administrador')]
    )]
    public function reclamos(Request $request)
    {
        $this->verificarAdministrador($request);

        $query = Reclamo::with(['cosecha:id,codigo_trazabilidad,variedad_cafe', 'comprador.usuario:id,nombre,email'])
            ->orderByDesc('created_at');

        if ($request->filled('estado')) {
            $query->where('estado', $request->input('estado'));
        }

        return response()->json($query->get());
    }

    /**
     * Marca un reclamo como atendido.
     */
    #[OA\Put(
        path: '/administrador/reclamos/{id}/atender',
        summary: 'Marca un reclamo como atendido (con la respuesta para el comprador, si tiene cuenta)',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: false, content: new OA\JsonContent(
            properties: [new OA\Property(property: 'respuesta', type: 'string', nullable: true, example: 'Te reponemos los sacos dañados en el próximo envío.')]
        )),
        responses: [new OA\Response(response: 200, description: 'Reclamo actualizado'), new OA\Response(response: 403, description: 'No es Administrador')]
    )]
    public function atenderReclamo(Request $request, int $id)
    {
        $this->verificarAdministrador($request);

        $validator = Validator::make($request->all(), ['respuesta' => 'nullable|string|max:1000'], [
            'respuesta.max' => 'La respuesta puede tener hasta 1000 letras.',
        ]);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $reclamo = Reclamo::with(['cosecha', 'comprador.usuario'])->findOrFail($id);
        $reclamo->update([
            'estado' => 'atendido',
            'respuesta' => $request->input('respuesta') ?: $reclamo->respuesta,
            'atendido_el' => now(),
        ]);

        Auditoria::registrar($request->user()->id, $reclamo->comprador?->usuario_id, 'atender_reclamo',
            "Marcó como atendido el reclamo #{$reclamo->id} del lote {$reclamo->cosecha->codigo_trazabilidad}.",
            ['lote' => $reclamo->cosecha->codigo_trazabilidad, 'valores' => $reclamo->respuesta ? [['campo' => 'Respuesta', 'valor' => $reclamo->respuesta]] : []]);

        // Si lo hizo un comprador con cuenta, le llega la respuesta por correo
        if ($reclamo->comprador && $reclamo->respuesta) {
            AvisosComprador::enviar($reclamo->comprador, 'reclamo_respondido', [
                'lote' => $reclamo->cosecha->codigo_trazabilidad,
                'respuesta' => $reclamo->respuesta,
            ]);
        }

        return response()->json([
            'message' => $reclamo->comprador && $reclamo->respuesta
                ? 'Reclamo atendido. Al comprador le llega tu respuesta.'
                : 'Reclamo marcado como atendido.',
            'reclamo' => $reclamo->fresh(['cosecha:id,codigo_trazabilidad,variedad_cafe', 'comprador.usuario:id,nombre,email']),
        ]);
    }

    /**
     * RF26: busqueda y filtrado general de lotes por productor, fecha o
     * estado, para la supervision general del Administrador.
     */
    #[OA\Get(
        path: '/administrador/lotes/buscar',
        summary: 'Búsqueda y filtrado general de lotes (RF26)',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(name: 'q', in: 'query', required: false, schema: new OA\Schema(type: 'string'), description: 'Código, variedad, parcela o productor'),
            new OA\Parameter(name: 'estado_inventario', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'estado_verificacion', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'desde', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'hasta', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
        ],
        responses: [new OA\Response(response: 200, description: 'Hasta 200 lotes coincidentes'), new OA\Response(response: 403, description: 'No es Administrador')]
    )]
    public function buscarLotes(Request $request)
    {
        $this->verificarAdministrador($request);

        $validator = Validator::make($request->all(), [
            'q' => 'nullable|string|max:100',
            'estado_inventario' => 'nullable|in:en_proceso,terminado,exportado',
            'estado_verificacion' => 'nullable|in:pendiente,observado,verificado,rechazado',
            'desde' => 'bail|nullable|string|date_format:Y-m-d',
            'hasta' => 'bail|nullable|string|date_format:Y-m-d',
        ], [
            'desde.date_format' => 'La fecha "Desde" no es válida.',
            'hasta.date_format' => 'La fecha "Hasta" no es válida.',
        ]);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $query = Cosecha::with(['parcela.productor', 'verificacion', 'inventario', 'etapasProcesamiento', 'controlesCalidad']);

        if ($request->filled('q')) {
            $texto = addcslashes(trim($request->input('q')), '%_\\');
            $query->where(function ($q) use ($texto) {
                $q->where('codigo_trazabilidad', 'like', "%{$texto}%")
                    ->orWhere('variedad_cafe', 'like', "%{$texto}%")
                    ->orWhereHas('parcela', function ($q2) use ($texto) {
                        $q2->where('nombre_parcela', 'like', "%{$texto}%");
                    })
                    ->orWhereHas('parcela.productor', function ($q2) use ($texto) {
                        $q2->where('nombre_completo', 'like', "%{$texto}%");
                    });
            });
        }

        if ($request->filled('estado_inventario')) {
            $query->whereHas('inventario', function ($q) use ($request) {
                $q->where('estado', $request->input('estado_inventario'));
            });
        }

        if ($request->filled('estado_verificacion')) {
            $query->whereHas('verificacion', function ($q) use ($request) {
                $q->where('estado', $request->input('estado_verificacion'));
            });
        }

        if ($request->filled('desde')) {
            $query->where('fecha', '>=', $request->input('desde'));
        }

        if ($request->filled('hasta')) {
            $query->where('fecha', '<=', $request->input('hasta'));
        }

        $lotes = $query->orderByDesc('id')->limit(200)->get();

        return response()->json($lotes);
    }
}
