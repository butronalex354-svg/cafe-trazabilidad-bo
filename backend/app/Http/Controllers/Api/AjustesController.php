<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Cosecha;
use App\Models\PedidoCompra;
use App\Models\Reclamo;
use App\Models\User;
use App\Models\Verificacion;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Panel de Ajustes (como el de AutoMaster): los datos frescos de la cuenta
 * y un resumen del trabajo de la persona, distinto segun el rol.
 */
class AjustesController extends Controller
{
    #[OA\Get(
        path: '/me/resumen',
        summary: 'Datos de la cuenta y resumen del trabajo según el rol (panel de Ajustes)',
        tags: ['Autenticación'],
        security: [['sanctum' => []]],
        responses: [new OA\Response(response: 200, description: '{ user, cuenta, trabajo }')]
    )]
    public function resumen(Request $request)
    {
        $usuario = $request->user()->fresh();
        // El productor anota su celular al registrarse en su "registro de
        // productor" (tabla productor), no en la cuenta: se toma de ahi.
        $celular = $usuario->rol === 'productor'
            ? ($usuario->productor?->telefono ?: $usuario->telefono)
            : $usuario->telefono;

        return response()->json([
            'user' => $usuario,
            'cuenta' => [
                'miembro_desde' => $usuario->created_at,
                'ultimo_ingreso' => $usuario->ultimo_ingreso,
                'estado' => $usuario->estado,
                'tiene_password' => ! empty($usuario->getAuthPassword()),
                'celular' => $celular ?: null,
            ],
            // Lo que le falta anotar (el sistema le avisa hasta que lo complete).
            'faltantes' => array_values(array_filter([
                $celular ? null : 'telefono',
                $usuario->rol === 'verificador' && ! $usuario->entidad_verificadora ? 'entidad_verificadora' : null,
                $usuario->rol === 'verificador' && ! $usuario->acreditacion ? 'acreditacion' : null,
                $usuario->rol === 'comprador' && ! $usuario->comprador?->pais ? 'pais' : null,
            ])),
            'trabajo' => match ($usuario->rol) {
                'productor' => $this->trabajoProductor($usuario),
                'verificador' => $this->trabajoVerificador($usuario),
                'administrador' => $this->trabajoAdministrador(),
                'comprador' => $this->trabajoComprador($usuario),
                default => [],
            },
        ]);
    }

    private function trabajoProductor(User $usuario): array
    {
        $productor = $usuario->productor;

        if (! $productor) {
            return ['parcelas' => 0, 'lotes' => 0, 'verificados' => 0, 'exportados' => 0];
        }

        $lotes = Cosecha::whereHas('parcela', fn ($q) => $q->where('productor_id', $productor->id));

        return [
            'parcelas' => $productor->parcelas()->count(),
            'lotes' => (clone $lotes)->count(),
            'verificados' => (clone $lotes)->whereHas('verificacion', fn ($q) => $q->where('estado', 'verificado'))->count(),
            'exportados' => (clone $lotes)->whereHas('exportacion')->count(),
        ];
    }

    private function trabajoVerificador(User $usuario): array
    {
        $resueltas = Verificacion::where('verificador_id', $usuario->id);

        return [
            'entidad' => $usuario->entidad_verificadora,
            'acreditacion' => $usuario->acreditacion,
            'revisados' => (clone $resueltas)->whereIn('estado', ['verificado', 'observado', 'rechazado'])->count(),
            'verificados' => (clone $resueltas)->where('estado', 'verificado')->count(),
            'pendientes' => Verificacion::where('estado', 'pendiente')->count(),
        ];
    }

    private function trabajoComprador(User $usuario): array
    {
        $comprador = $usuario->comprador;
        $compras = Cosecha::whereHas('exportacion', fn ($q) => $q->where('comprador_id', $comprador?->id ?? 0));

        return [
            'empresa' => $comprador?->empresa,
            'pais' => $comprador?->pais,
            'ciudad' => $comprador?->ciudad,
            'idioma' => $comprador?->idiomaPreferido() ?? 'es',
            'pedidos_abiertos' => $comprador ? $comprador->pedidos()->abiertos()->count() : 0,
            'compras' => (clone $compras)->count(),
            'en_camino' => (clone $compras)->whereDoesntHave('envios', fn ($q) => $q->where('estado', 'entregado'))->count(),
        ];
    }

    private function trabajoAdministrador(): array
    {
        return [
            'cuentas_pendientes' => User::where('estado', 'pendiente')->count(),
            // esperan algo del administrador: contestar, o venderle al que acepto la oferta
            'pedidos_pendientes' => PedidoCompra::whereIn('estado', ['pendiente', 'aceptado'])->count(),
            'reclamos_pendientes' => Reclamo::where('estado', 'pendiente')->count(),
            'usuarios_activos' => User::where('estado', 'aprobado')->count(),
            // value() pasa por el modelo: sale como fecha con zona (no texto suelto).
            'ultima_copia' => Auditoria::where('accion', 'descargar_respaldo')->orderByDesc('created_at')->value('created_at'),
        ];
    }
}
