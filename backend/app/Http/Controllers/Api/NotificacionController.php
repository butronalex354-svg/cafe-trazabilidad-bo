<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alerta;
use App\Models\Auditoria;
use App\Models\AvisoCafeLote;
use App\Models\Cosecha;
use App\Models\Envio;
use App\Models\Exportacion;
use App\Models\FotoEntrega;
use App\Models\PedidoCompra;
use App\Models\Reclamo;
use App\Models\SolicitudPassword;
use App\Models\User;
use App\Models\Verificacion;
use App\Services\Viaje\PasosViaje;
use App\Services\Viaje\VigilanteViaje;
use App\Support\AvisosComprador;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenApi\Attributes as OA;

/**
 * Campana de notificaciones del encabezado: lo que cada persona tiene
 * pendiente según su rol, con datos reales de la base (no son mensajes
 * guardados aparte: cuando se resuelve lo pendiente, el aviso desaparece).
 *  - Productor: alertas sin leer (plagas, stock, suelo; respeta sus
 *    preferencias), lo que el verificador decidió de sus lotes, los
 *    compradores que se interesaron y cómo les llegó su café.
 *  - Verificador: lotes que esperan su revisión.
 *  - Administrador: cuentas por aprobar, pedidos de contraseña nueva,
 *    pedidos de compradores, reclamos, entregas que confirmo el comprador,
 *    fotos que mando el chofer, lo que muestra el GPS de los camiones (sin
 *    señal, parados, fuera de ruta, en el puerto), lotes listos para exportar
 *    y la copia de seguridad atrasada.
 *  - Comprador (en su idioma): respuestas y ofertas, muestras, como va el
 *    envio de lo que compro, reclamos respondidos y cafe nuevo como el que busca.
 */
class NotificacionController extends Controller
{
    private const MAXIMO = 15;

    public function __construct(private VigilanteViaje $vigilante, private PasosViaje $pasos)
    {
    }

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
            'comprador' => $this->delComprador($usuario),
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

        // Compradores que pidieron su cafe (o una muestra) en las ultimas 2 semanas, por lote
        $interes = PedidoCompra::where('created_at', '>=', now()->subDays(14))
            ->whereHas('cosecha.parcela', fn ($q) => $q->where('productor_id', $productor->id))
            ->with('cosecha:id,codigo_trazabilidad')
            ->get()
            ->groupBy('cosecha_id')
            ->map(function (Collection $pedidos) {
                $compras = $pedidos->where('tipo', '!=', 'muestra')->count();
                $muestras = $pedidos->where('tipo', 'muestra')->count();
                $partes = array_filter([
                    $compras ? ($compras === 1 ? '1 comprador pidió' : "{$compras} compradores pidieron") . ' tu café' : null,
                    $muestras ? ($muestras === 1 ? '1 pidió una muestra' : "{$muestras} pidieron muestras") : null,
                ]);

                return [
                    'tipo' => 'interes_comprador',
                    'icono' => 'storefront',
                    'titulo' => 'Compradores interesados en tu lote',
                    'texto' => "Lote {$pedidos->first()->cosecha?->codigo_trazabilidad}: " . implode(' y ', $partes) . '.',
                    'fecha' => $this->fecha($pedidos->max('created_at')),
                    'ruta' => '/productor?seccion=compradores',
                ];
            })
            ->values();

        // Como le llego su cafe al comprador
        $llegadas = Exportacion::where('recibido_el', '>=', now()->subDays(14))
            ->whereHas('cosecha.parcela', fn ($q) => $q->where('productor_id', $productor->id))
            ->with('cosecha:id,codigo_trazabilidad')
            ->get()
            ->map(fn (Exportacion $x) => [
                'tipo' => 'cafe_recibido',
                'icono' => $x->llegada === 'bien' ? 'sentiment_satisfied' : 'report_problem',
                'titulo' => 'Tu café llegó' . ($x->ciudad_destino ? " a {$x->ciudad_destino}" : ''),
                'texto' => "Lote {$x->cosecha?->codigo_trazabilidad}: el comprador dijo que llegó " . ($x->llegada === 'bien' ? 'bien' : 'con problemas')
                    . ($x->puntaje_comprador !== null ? ' y le dio ' . rtrim(rtrim(number_format($x->puntaje_comprador, 2, ',', '.'), '0'), ',') . ' puntos' : '') . '.',
                'fecha' => $this->fecha($x->recibido_el),
                'ruta' => '/productor?seccion=compradores',
            ]);

        return $alertas->concat($resueltas)->concat($interes)->concat($llegadas);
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
                'titulo' => 'Solicitud de trabajo',
                'texto' => "{$u->nombre} ({$u->email}) quiere trabajar como " . ($u->rol === 'verificador' ? 'Verificador de calidad' : 'Productor') . ' y espera tu respuesta.',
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

        // Pedidos y muestras de los compradores sin contestar, y ofertas aceptadas
        $pedidos = PedidoCompra::whereIn('estado', ['pendiente', 'aceptado'])
            ->with(['cosecha:id,codigo_trazabilidad', 'comprador.usuario:id,nombre'])
            ->orderByDesc('created_at')
            ->limit(20)
            ->get()
            ->map(function (PedidoCompra $p) {
                $quien = $p->comprador?->nombreParaMostrar() ?? 'Un comprador';
                $lote = $p->cosecha?->codigo_trazabilidad;
                if ($p->estado === 'aceptado') {
                    return [
                        'tipo' => 'oferta_aceptada',
                        'icono' => 'handshake',
                        'titulo' => 'Aceptaron tu oferta: véndele el lote',
                        'texto' => "{$quien} aceptó la oferta por el lote {$lote} (" . AvisosComprador::precio($p) . '). Usa "Venderle".',
                        'fecha' => $this->fecha($p->aceptado_el ?? $p->updated_at),
                        'ruta' => '/administrador/pedidos',
                    ];
                }

                return [
                    'tipo' => $p->esMuestra() ? 'pedido_muestra' : 'pedido_compra',
                    'icono' => $p->esMuestra() ? 'science' : 'shopping_bag',
                    'titulo' => $p->esMuestra() ? 'Un comprador pide una muestra' : 'Un comprador quiere tu café',
                    'texto' => $p->esMuestra()
                        ? "{$quien} pidió una muestra del lote {$lote}. Mándasela o contéstale."
                        : "{$quien} pidió el lote {$lote}"
                            . ($p->cantidad_qq ? ' (' . rtrim(rtrim(number_format($p->cantidad_qq, 2, ',', '.'), '0'), ',') . ' qq)' : '') . '. Contéstale.',
                    'fecha' => $this->fecha($p->created_at),
                    'ruta' => '/administrador/pedidos',
                ];
            });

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

        // El comprador confirmo que le llego (si llego con problemas, ya esta el reclamo)
        $entregas = Exportacion::where('recibido_el', '>=', now()->subDays(7))
            ->where('llegada', 'bien')
            ->with('cosecha:id,codigo_trazabilidad')
            ->orderByDesc('recibido_el')
            ->limit(10)
            ->get()
            ->reject(fn (Exportacion $x) => $x->noCoincide())
            ->map(fn (Exportacion $x) => [
                'tipo' => 'entrega_confirmada',
                'icono' => 'where_to_vote',
                'titulo' => 'El comprador confirmó la entrega',
                'texto' => "{$x->comprador} dice que el lote {$x->cosecha?->codigo_trazabilidad} le llegó bien" . ($x->ciudad_destino ? " a {$x->ciudad_destino}" : '') . '.',
                'fecha' => $this->fecha($x->recibido_el),
                'ruta' => "/administrador/exportacion?ver={$x->cosecha_id}",
            ]);

        // Lo que recibio no es lo que se mando: faltan sacos o el precinto llego mal
        $noCoinciden = Exportacion::where('recibido_el', '>=', now()->subDays(14))
            ->where(fn ($q) => $q->whereColumn('sacos_recibidos', '!=', 'sacos')->orWhere('precinto_llegada', 'mal'))
            ->with('cosecha:id,codigo_trazabilidad')
            ->orderByDesc('recibido_el')
            ->limit(10)
            ->get()
            ->map(fn (Exportacion $x) => [
                'tipo' => 'entrega_no_coincide',
                'icono' => 'report_problem',
                'titulo' => 'La entrega no coincide con lo que se mandó',
                'texto' => "Lote {$x->cosecha?->codigo_trazabilidad}, {$x->comprador}: " . implode(' y ', $x->noCoincide()) . '.',
                'fecha' => $this->fecha($x->recibido_el),
                'ruta' => "/administrador/exportacion?ver={$x->cosecha_id}",
            ]);

        VigilanteViaje::borrarGpsViejo($this->pasos);
        $camiones = $this->vigilante->avisos()->map(fn (array $a) => $this->avisoDeCamion($a));

        // El chofer mando fotos de la carga y el envio todavia no esta entregado
        $fotosChofer = FotoEntrega::where('subida_por', 'chofer')
            ->where('created_at', '>=', now()->subDays(7))
            ->whereDoesntHave('cosecha.envios', fn ($q) => $q->where('estado', 'entregado'))
            ->with(['cosecha:id,codigo_trazabilidad', 'cosecha.exportacion:id,cosecha_id,medio_transporte'])
            ->orderByDesc('id')
            ->get()
            ->unique('cosecha_id')
            ->map(fn (FotoEntrega $f) => [
                'tipo' => 'foto_chofer',
                'icono' => 'photo_camera',
                'titulo' => 'El chofer mandó una foto de la carga',
                'texto' => "Lote {$f->cosecha?->codigo_trazabilidad}. Mírala y agrega el estado que corresponde"
                    . ($f->cosecha?->exportacion?->medio_transporte === 'barco' ? ' (por ejemplo, que ya está en el puerto).' : ' (por ejemplo, que ya se entregó).'),
                'fecha' => $this->fecha($f->created_at),
                'ruta' => "/administrador/exportacion?ver={$f->cosecha_id}",
            ])
            ->values();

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

        return $cuentas->concat($contrasenas)->concat($pedidos)->concat($reclamos)->concat($noCoinciden)->concat($camiones)->concat($entregas)->concat($fotosChofer)->concat($paraExportar)->concat($copia);
    }

    /** Lo que muestra el GPS de un camion en viaje, contado para la cooperativa. */
    private function avisoDeCamion(array $a): array
    {
        $horas = function (int $h) {
            $d = intdiv($h, 24);

            return $d >= 2 ? "{$d} días" : "{$h} horas";
        };
        $en = $a['lugar'] ? (($a['cerca'] ?? false) ? " cerca de {$a['lugar']}" : " en {$a['lugar']}") : '';
        [$icono, $titulo, $texto] = match ($a['clave']) {
            'sin_senal' => ['signal_cellular_connected_no_internet_0_bar', 'El camión lleva ' . $horas($a['horas']) . ' sin señal',
                "Lo último que se supo es que estaba{$en}. Puede ser una zona sin señal o que el chofer cerró la pantalla: llámalo."],
            'parado' => ['hotel', 'El camión está parado hace ' . $horas($a['horas']) . $en,
                'Puede ser un descanso, un bloqueo o una fila. Si te parece raro, llama al chofer.'],
            'fuera_de_ruta' => ['alt_route', 'El camión se salió de la ruta',
                "Está a {$a['km']} km del camino calculado" . ($en ? ",{$en}" : '') . '. Puede ser un desvío: confírmalo con el chofer.'],
            'llego_puerto' => ['anchor', "El camión llegó al {$a['lugar']}",
                'Lo muestra el GPS del chofer. Agrega el estado para que quede registrado.'],
            'llego_destino' => ['where_to_vote', "El camión llegó a {$a['lugar']}",
                'Lo muestra el GPS del chofer. Falta que se confirme la entrega.'],
        };

        return [
            'tipo' => "camion_{$a['clave']}",
            'icono' => $icono,
            'titulo' => $titulo,
            'texto' => "Lote {$a['lote']}. {$texto}",
            'fecha' => $this->fecha($a['desde']),
            'ruta' => "/administrador/exportacion?ver={$a['cosecha_id']}",
        ];
    }

    private function delComprador(User $usuario): Collection
    {
        $comprador = $usuario->comprador;
        if (! $comprador) {
            return collect();
        }
        $idioma = $comprador->idiomaPreferido();

        // Lo que la cooperativa contesto en las ultimas 2 semanas (texto, oferta, muestra, venta)
        $respuestas = PedidoCompra::where('comprador_id', $comprador->id)
            ->whereIn('estado', ['respondido', 'ofertado', 'vendido', 'enviada', 'cerrado'])
            ->where('respondido_el', '>=', now()->subDays(14))
            ->with('cosecha:id,codigo_trazabilidad')
            ->orderByDesc('respondido_el')
            ->limit(15)
            ->get()
            ->map(function (PedidoCompra $p) use ($idioma) {
                $clave = match ($p->estado) {
                    'ofertado' => 'ofertado',
                    'vendido' => 'vendido',
                    'enviada' => 'muestra_enviada',
                    'cerrado' => $p->esMuestra() ? 'muestra_cerrada' : 'cerrado',
                    default => 'respondido',
                };
                [$titulo, $texto, $ruta] = AvisosComprador::texto($clave, $idioma, [
                    'lote' => $p->cosecha?->codigo_trazabilidad,
                    'respuesta' => $p->respuesta,
                    'precio' => AvisosComprador::precio($p, $idioma),
                ]);

                return [
                    'tipo' => 'pedido_' . $p->estado,
                    'icono' => [
                        'respondido' => 'mark_chat_read', 'ofertado' => 'request_quote', 'vendido' => 'verified',
                        'enviada' => 'local_post_office', 'cerrado' => 'block',
                    ][$p->estado],
                    'titulo' => $titulo,
                    'texto' => $texto,
                    'fecha' => $this->fecha($p->respondido_el),
                    'ruta' => $ruta,
                ];
            });

        // Como va el envio de lo que compro (ultimas 2 semanas)
        $envios = Envio::whereHas('cosecha.exportacion', fn ($q) => $q->where('comprador_id', $comprador->id))
            ->where('confirmado', false) // si el mismo dijo que le llego, no hace falta avisarle
            ->where('created_at', '>=', now()->subDays(14))
            ->with('cosecha:id,codigo_trazabilidad')
            ->orderByDesc('created_at')
            ->limit(15)
            ->get()
            ->map(function (Envio $e) use ($idioma) {
                [$titulo, $texto, $ruta] = AvisosComprador::texto('envio_' . $e->estado, $idioma, [
                    'lote' => $e->cosecha?->codigo_trazabilidad,
                    'lugar' => ($e->lugar ? " · {$e->lugar}" : '') . ($e->nota ? " · {$e->nota}" : ''),
                ]);

                return [
                    'tipo' => 'envio_' . $e->estado,
                    'icono' => ['listo_transporte' => 'inventory', 'en_transito' => 'local_shipping', 'en_aduana' => 'gavel', 'entregado' => 'where_to_vote'][$e->estado] ?? 'local_shipping',
                    'titulo' => $titulo,
                    'texto' => $texto,
                    'fecha' => $this->fecha($e->created_at),
                    'ruta' => $ruta,
                ];
            });

        // El GPS del chofer ya esta en el puerto (o en su ciudad). Lo demas que ve
        // el vigilante (parado, sin señal) lo resuelve la cooperativa.
        $llegadas = $this->vigilante->avisos($comprador->id)
            ->filter(fn (array $a) => str_starts_with($a['clave'], 'llego_'))
            ->map(function (array $a) use ($idioma) {
                [$titulo, $texto, $ruta] = AvisosComprador::texto('viaje_' . $a['clave'], $idioma, ['lote' => $a['lote'], 'lugar' => $a['lugar']]);

                return [
                    'tipo' => 'viaje_' . $a['clave'],
                    'icono' => $a['clave'] === 'llego_puerto' ? 'anchor' : 'where_to_vote',
                    'titulo' => $titulo, 'texto' => $texto, 'fecha' => $this->fecha($a['desde']), 'ruta' => $ruta,
                ];
            });

        // Reclamos que la cooperativa respondio
        $reclamos = Reclamo::where('comprador_id', $comprador->id)
            ->where('estado', 'atendido')
            ->whereNotNull('respuesta')
            ->where('atendido_el', '>=', now()->subDays(14))
            ->with('cosecha:id,codigo_trazabilidad')
            ->orderByDesc('atendido_el')
            ->limit(10)
            ->get()
            ->map(function (Reclamo $r) use ($idioma) {
                [$titulo, $texto, $ruta] = AvisosComprador::texto('reclamo_respondido', $idioma, [
                    'lote' => $r->cosecha?->codigo_trazabilidad,
                    'respuesta' => $r->respuesta,
                ]);

                return ['tipo' => 'reclamo_respondido', 'icono' => 'support_agent', 'titulo' => $titulo, 'texto' => $texto, 'fecha' => $this->fecha($r->atendido_el), 'ruta' => $ruta];
            });

        // Cafe nuevo como el que busca ("Avisame cuando haya cafe asi")
        $cafeNuevo = AvisoCafeLote::whereHas('aviso', fn ($q) => $q->where('comprador_id', $comprador->id))
            ->where('created_at', '>=', now()->subDays(14))
            ->with(['cosecha.parcela', 'cosecha.controlesCalidad'])
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->unique('cosecha_id')
            ->filter(fn (AvisoCafeLote $a) => $a->cosecha)
            ->map(function (AvisoCafeLote $a) use ($idioma) {
                [$titulo, $texto] = AvisosComprador::texto('cafe_nuevo', $idioma, AvisosComprador::datosLote($a->cosecha));

                return [
                    'tipo' => 'cafe_nuevo',
                    'icono' => 'notifications_active',
                    'titulo' => $titulo,
                    'texto' => $texto,
                    'fecha' => $this->fecha($a->created_at),
                    'ruta' => '/trazabilidad/' . $a->cosecha->codigo_trazabilidad,
                ];
            })
            ->values();

        return $respuestas->concat($envios)->concat($llegadas)->concat($reclamos)->concat($cafeNuevo);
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
