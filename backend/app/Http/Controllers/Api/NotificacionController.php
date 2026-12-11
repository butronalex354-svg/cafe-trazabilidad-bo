<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alerta;
use App\Models\Auditoria;
use App\Models\Cosecha;
use App\Models\Reclamo;
use App\Models\SolicitudPassword;
use App\Models\User;
use App\Models\Verificacion;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenApi\Attributes as OA;

/**
 * Campana de notificaciones del encabezado: lo que cada persona tiene
 * pendiente según su rol, con datos reales de la base (no son mensajes
 * guardados aparte: cuando se resuelve lo pendiente, el aviso desaparece).
 *  - Productor: alertas sin leer (plagas, stock, suelo; respeta sus
 *    preferencias) y lo que el verificador decidió de sus lotes.
 *  - Verificador: lotes que esperan su revisión.
 *  - Administrador: cuentas por aprobar, pedidos de contraseña nueva,
 *    reclamos, lotes listos para exportar y la copia de seguridad atrasada.
 */
class NotificacionController extends Controller
{
    private const MAXIMO = 15;

    #[OA\Get(
        path: '/notificaciones',
        summary: 'Notificaciones de la campana: lo pendiente según el rol',
        tags: ['Autenticación'],
        security: [['sanctum' => []]],
        responses: [new OA\Response(response: 200, description: '{ total, items: [{ tipo, icono, titulo, texto, fecha, ruta }] }')]
    )]
    public function index(Request $request)
    {
        $usuario = $request->user();

        $items = match ($usuario->rol) {
            'productor' => $this->delProductor($usuario),
            'verificador' => $this->delVerificador(),
            'administrador' => $this->delAdministrador(),
            default => collect(),
        };

        $ordenados = $items->sortByDesc('fecha')->values();

        return response()->json([
            'total' => $ordenados->count(),
            'items' => $ordenados->take(self::MAXIMO)->values(),
        ]);
    }

    private function delProductor(User $usuario): Collection
    {
        $productor = $usuario->productor;
        if (! $productor) {
            return collect();
        }

        $alertas = Alerta::where('productor_id', $productor->id)
            ->where('leida', false)
            ->where(fn ($q) => $q->whereNull('resuelta')->orWhere('resuelta', false))
            // Si nunca tocó sus preferencias (null) cuenta como "avisarme"
            ->when(($usuario->notificar_plagas ?? true) == false, fn ($q) => $q->where('tipo', '!=', 'plaga'))
            ->when(($usuario->notificar_stock ?? true) == false, fn ($q) => $q->where('tipo', '!=', 'stock'))
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (Alerta $a) => [
                'tipo' => 'alerta_' . ($a->tipo ?: 'plaga'),
                'icono' => ['plaga' => 'bug_report', 'stock' => 'inventory_2', 'suelo' => 'grass'][$a->tipo ?: 'plaga'] ?? 'warning',
                'titulo' => ['plaga' => 'Alerta de plaga o enfermedad', 'stock' => 'Stock bajo', 'suelo' => 'Suelo de tu parcela'][$a->tipo ?: 'plaga'] ?? 'Alerta',
                'texto' => $a->mensaje,
                'fecha' => $this->fecha($a->fecha),
                'solo_dia' => true, // la alerta guarda el día, no la hora
                'ruta' => '/productor/calidad?seccion=alertas',
            ]);

        // Lo que el verificador decidió en las últimas 2 semanas
        $resueltas = Verificacion::whereIn('estado', ['verificado', 'observado', 'rechazado'])
            ->whereNotNull('fecha_resolucion')
            ->where('fecha_resolucion', '>=', now()->subDays(14))
            ->whereHas('cosecha.parcela', fn ($q) => $q->where('productor_id', $productor->id))
            ->with('cosecha:id,codigo_trazabilidad')
            ->orderByDesc('fecha_resolucion')
            ->limit(10)
            ->get()
            ->map(fn (Verificacion $v) => [
                'tipo' => 'verificacion_' . $v->estado,
                'icono' => ['verificado' => 'verified', 'observado' => 'visibility', 'rechazado' => 'cancel'][$v->estado],
                'titulo' => [
                    'verificado' => 'Lote verificado',
                    'observado' => 'Lote observado: hay que corregir algo',
                    'rechazado' => 'Lote rechazado',
                ][$v->estado],
                'texto' => "El verificador revisó el lote {$v->cosecha?->codigo_trazabilidad}."
                    . ($v->observaciones ? " Dijo: \"{$v->observaciones}\"" : ''),
                'fecha' => $this->fecha($v->fecha_resolucion),
                'ruta' => '/productor/historial',
            ]);

        return $alertas->concat($resueltas);
    }

    private function delVerificador(): Collection
    {
        return Verificacion::where('estado', 'pendiente')
            ->with('cosecha:id,parcela_id,codigo_trazabilidad,variedad_cafe', 'cosecha.parcela:id,nombre_parcela')
            ->orderByDesc('fecha_solicitud')
            ->limit(30)
            ->get()
            ->map(fn (Verificacion $v) => [
                'tipo' => 'solicitud_pendiente',
                'icono' => 'pending_actions',
                'titulo' => 'Lote esperando tu revisión',
                'texto' => "{$v->cosecha?->codigo_trazabilidad} · {$v->cosecha?->variedad_cafe} · parcela \"{$v->cosecha?->parcela?->nombre_parcela}\"",
                'fecha' => $this->fecha($v->fecha_solicitud),
                'ruta' => '/verificador/pendientes',
            ]);
    }

    private function delAdministrador(): Collection
    {
        $cuentas = User::where('estado', 'pendiente')
            ->orderByDesc('created_at')
            ->limit(20)
            ->get(['id', 'nombre', 'email', 'rol', 'created_at'])
            ->map(fn (User $u) => [
                'tipo' => 'cuenta_pendiente',
                'icono' => 'person_add',
                'titulo' => 'Cuenta nueva por aprobar',
                'texto' => "{$u->nombre} ({$u->email}) se registró y espera tu aprobación.",
                'fecha' => $this->fecha($u->created_at),
                'ruta' => '/administrador',
            ]);

        // "¿Olvidaste tu contraseña?": el administrador le pone una temporal
        $contrasenas = SolicitudPassword::whereNull('atendida_el')
            ->with('usuario:id,nombre,email')
            ->orderByDesc('created_at')
            ->limit(20)
            ->get()
            ->filter(fn (SolicitudPassword $s) => $s->usuario)
            ->map(fn (SolicitudPassword $s) => [
                'tipo' => 'password_olvidada',
                'icono' => 'lock_reset',
                'titulo' => 'Pidió una contraseña nueva',
                'texto' => "{$s->usuario->nombre} ({$s->usuario->email}) olvidó su contraseña. Ponle una temporal desde Usuarios.",
                'fecha' => $this->fecha($s->created_at),
                'ruta' => '/administrador',
            ]);

        $reclamos = Reclamo::where('estado', 'pendiente')
            ->with('cosecha:id,codigo_trazabilidad')
            ->orderByDesc('created_at')
            ->limit(20)
            ->get()
            ->map(fn (Reclamo $r) => [
                'tipo' => 'reclamo_pendiente',
                'icono' => 'support_agent',
                'titulo' => 'Reclamo de un comprador',
                'texto' => "Lote {$r->cosecha?->codigo_trazabilidad}" . ($r->nombre_comprador ? " · {$r->nombre_comprador}" : '') . ": {$r->mensaje}",
                'fecha' => $this->fecha($r->created_at),
                'ruta' => '/administrador/reclamos',
            ]);

        $paraExportar = Cosecha::whereHas('verificacion', fn ($q) => $q->where('estado', 'verificado'))
            ->whereHas('inventario', fn ($q) => $q->where('estado', '!=', 'exportado'))
            ->with('verificacion:id,cosecha_id,fecha_resolucion')
            ->orderByDesc('id')
            ->limit(20)
            ->get(['id', 'codigo_trazabilidad', 'variedad_cafe', 'cantidad'])
            ->map(fn (Cosecha $c) => [
                'tipo' => 'lote_para_exportar',
                'icono' => 'flight_takeoff',
                'titulo' => 'Lote verificado, listo para exportar',
                'texto' => "{$c->codigo_trazabilidad} · {$c->variedad_cafe} · " . (float) $c->cantidad . ' kg. Falta tu autorización.',
                'fecha' => $this->fecha($c->verificacion?->fecha_resolucion),
                'ruta' => '/administrador/exportacion',
            ]);

        // Copia de seguridad: se recomienda una por semana
        $ultimaCopia = Auditoria::where('accion', 'descargar_respaldo')->orderByDesc('created_at')->value('created_at');
        $copia = collect();
        if (! $ultimaCopia || $ultimaCopia->lt(now()->subDays(7))) {
            $copia->push([
                'tipo' => 'copia_atrasada',
                'icono' => 'backup',
                'titulo' => 'Haz una copia de seguridad',
                'texto' => $ultimaCopia
                    ? 'La última fue hace ' . (int) $ultimaCopia->diffInDays(now()) . ' días. Se recomienda una por semana.'
                    : 'Todavía no descargaste ninguna. Se recomienda una por semana.',
                'fecha' => $this->fecha(now()->subDays(8)), // al final de la lista
                'ruta' => '/administrador/archivo',
            ]);
        }

        return $cuentas->concat($contrasenas)->concat($reclamos)->concat($paraExportar)->concat($copia);
    }

    /** Fecha con zona (ISO) para ordenar y mostrar en hora de Bolivia */
    private function fecha($valor): ?string
    {
        if (! $valor) {
            return null;
        }

        return ($valor instanceof \DateTimeInterface ? Carbon::instance($valor) : Carbon::parse($valor, config('app.zona_local')))
            ->utc()->toIso8601ZuluString();
    }
}
