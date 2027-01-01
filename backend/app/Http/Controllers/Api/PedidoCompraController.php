<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Comprador;
use App\Models\Cosecha;
use App\Models\PedidoCompra;
use App\Support\AvisosComprador;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use OpenApi\Attributes as OA;

/**
 * Lo que el Administrador hace con los compradores: ver sus pedidos y
 * contestarlos (con texto o con una oferta con precio), mandar las muestras,
 * y decir a que cuenta de comprador se le vendio un lote (asi el comprador
 * lo sigue en "Mis compras"). Cada respuesta le llega al comprador por
 * correo, en su idioma.
 */
class PedidoCompraController extends Controller
{
    #[OA\Get(
        path: '/administrador/pedidos',
        summary: 'Pedidos de los compradores ("Me interesa este café")',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'estado', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['abiertos', 'todos']), description: 'abiertos (por defecto): pendientes y respondidos')],
        responses: [new OA\Response(response: 200, description: 'Lista de pedidos')]
    )]
    public function index(Request $request)
    {
        $pedidos = PedidoCompra::with(array_merge(CompradorController::DATOS_DEL_LOTE, ['comprador.usuario:id,nombre,email,telefono']))
            ->when($request->input('estado', 'abiertos') !== 'todos', fn ($q) => $q->abiertos())
            // primero los que esperan algo del Administrador
            ->orderByRaw("estado IN ('pendiente', 'aceptado') DESC")
            ->orderByDesc('id')
            ->limit(300)
            ->get()
            ->map(fn (PedidoCompra $p) => CompradorController::pedidoParaMostrar($p) + [
                'cosecha_id' => $p->cosecha_id,
                'comprador' => self::datosComprador($p->comprador),
            ]);

        return response()->json($pedidos);
    }

    #[OA\Put(
        path: '/administrador/pedidos/{id}/responder',
        summary: 'Contesta un pedido: con texto, con una oferta con precio, mandando la muestra o cerrándolo',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'accion', type: 'string', enum: ['responder', 'ofertar', 'enviar', 'cerrar'], description: 'responder (por defecto), ofertar (con precio), enviar (la muestra) o cerrar'),
                new OA\Property(property: 'respuesta', type: 'string', example: 'Sí lo tenemos.'),
                new OA\Property(property: 'cerrar', type: 'boolean', nullable: true, description: 'Lo mismo que accion=cerrar'),
                new OA\Property(property: 'precio', type: 'number', nullable: true, description: 'Solo al ofertar'),
                new OA\Property(property: 'moneda', type: 'string', enum: ['USD', 'BOB', 'EUR']),
                new OA\Property(property: 'unidad_precio', type: 'string', enum: ['qq', 'kg', 'lb']),
                new OA\Property(property: 'entrega', type: 'string', enum: ['EXW', 'FCA', 'FOB', 'CIF', 'DAP']),
                new OA\Property(property: 'lugar_entrega', type: 'string', nullable: true, example: 'Arica'),
                new OA\Property(property: 'cantidad_oferta_qq', type: 'number', nullable: true),
                new OA\Property(property: 'fecha_embarque', type: 'string', format: 'date', nullable: true),
                new OA\Property(property: 'oferta_valida_hasta', type: 'string', format: 'date', nullable: true),
            ]
        )),
        responses: [new OA\Response(response: 200, description: 'Respondido'), new OA\Response(response: 422, description: 'Ya no está en curso o faltan datos')]
    )]
    public function responder(Request $request, int $id)
    {
        $accion = $request->boolean('cerrar') ? 'cerrar' : ($request->input('accion') ?: 'responder');
        $validator = Validator::make(['accion' => $accion] + $request->all(), [
            'accion' => 'required|in:responder,ofertar,enviar,cerrar',
            'respuesta' => ($accion === 'responder' ? 'required' : 'nullable') . '|string|max:1000',
            'precio' => 'required_if:accion,ofertar|nullable|numeric|min:0.01|max:1000000',
            'moneda' => 'nullable|in:' . implode(',', PedidoCompra::MONEDAS),
            'unidad_precio' => 'nullable|in:qq,kg,lb',
            'entrega' => 'nullable|in:' . implode(',', array_keys(PedidoCompra::ENTREGAS)),
            'lugar_entrega' => 'nullable|string|max:120',
            'cantidad_oferta_qq' => 'nullable|numeric|min:0.5|max:100000',
            'fecha_embarque' => 'bail|nullable|string|date_format:Y-m-d|after_or_equal:2000-01-01|before_or_equal:2100-01-01',
            // "hoy" en Bolivia (el servidor está en UTC: de noche ya sería mañana)
            'oferta_valida_hasta' => 'bail|nullable|string|date_format:Y-m-d|before_or_equal:2100-01-01|after_or_equal:' . now(config('app.zona_local'))->toDateString(),
        ], [
            'respuesta.required' => 'Escribe la respuesta para el comprador.',
            'respuesta.max' => 'La respuesta puede tener hasta 1000 letras.',
            'precio.required_if' => 'Escribe el precio de la oferta.',
            'precio.min' => 'El precio tiene que ser mayor a cero.',
            'oferta_valida_hasta.after_or_equal' => 'La oferta no puede vencer antes de hoy.',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $pedido = PedidoCompra::with(['cosecha:id,codigo_trazabilidad', 'cosecha.inventario', 'cosecha.verificacion', 'comprador.usuario:id,nombre,email'])->findOrFail($id);
        if (! $pedido->estaAbierto()) {
            return response()->json(['message' => 'Ese pedido ya no está en curso.'], 422);
        }
        if ($pedido->esMuestra() && in_array($accion, ['ofertar'], true)) {
            return response()->json(['message' => 'A una muestra no se le hace oferta: mándala o ciérrala.'], 422);
        }
        if (! $pedido->esMuestra() && $accion === 'enviar') {
            return response()->json(['message' => 'Solo las muestras se envían. A este pedido respóndele o hazle una oferta.'], 422);
        }
        if ($pedido->esMuestra() && $pedido->estado === 'enviada' && $accion !== 'responder') {
            return response()->json(['message' => 'Esa muestra ya se envió.'], 422);
        }
        if ($accion === 'ofertar') {
            $inventario = $pedido->cosecha?->inventario;
            if (! $inventario || $inventario->estado === 'exportado' || (float) $inventario->cantidad_disponible <= 0) {
                return response()->json(['message' => 'Este lote ya se vendió: no se le puede hacer oferta.'], 422);
            }
            if ($pedido->cosecha->verificacion?->estado !== 'verificado') {
                return response()->json(['message' => 'Este lote ya no está verificado: todavía no se le puede hacer oferta.'], 422);
            }
            if (round((float) ($request->input('cantidad_oferta_qq') ?: $pedido->cantidad_qq) * 46, 2) > max(23, (float) $inventario->cantidad_disponible + 0.5)) {
                return response()->json(['message' => 'De este lote quedan ' . rtrim(rtrim(number_format((float) $inventario->cantidad_disponible / 46, 2, ',', '.'), '0'), ',') . ' quintales: no puedes ofrecer más.'], 422);
            }
        }

        $ahora = now();
        $base = ['respondido_por' => $request->user()->id, 'respondido_el' => $ahora];
        $texto = trim((string) $request->input('respuesta'));

        match ($accion) {
            'responder' => $pedido->update($base + [
                'respuesta' => $texto,
                // si ya tenia oferta o ya se mando la muestra, sigue igual
                'estado' => $pedido->estado === 'pendiente' ? 'respondido' : $pedido->estado,
            ]),
            'ofertar' => $pedido->update($base + [
                'estado' => 'ofertado',
                'respuesta' => $texto ?: null,
                'precio' => $request->precio,
                'moneda' => $request->input('moneda', 'USD'),
                'unidad_precio' => $request->input('unidad_precio', 'qq'),
                'entrega' => $request->input('entrega'),
                'lugar_entrega' => $request->input('lugar_entrega') ?: null,
                'cantidad_oferta_qq' => $request->input('cantidad_oferta_qq') ?: $pedido->cantidad_qq,
                'fecha_embarque' => $request->input('fecha_embarque') ?: null,
                'oferta_valida_hasta' => $request->input('oferta_valida_hasta') ?: null,
                'aceptado_el' => null,
            ]),
            'enviar' => $pedido->update($base + [
                'estado' => 'enviada',
                'enviada_el' => $ahora,
                'respuesta' => $texto ?: 'Te mandamos la muestra.',
            ]),
            'cerrar' => $pedido->update($base + [
                'estado' => 'cerrado',
                'respuesta' => $texto ?: ($pedido->esMuestra() ? 'Por ahora no podemos mandarte una muestra de este lote.' : 'Por ahora no podemos venderte este lote.'),
            ]),
        };

        $codigo = $pedido->cosecha?->codigo_trazabilidad;
        $quien = $pedido->comprador?->nombreParaMostrar() ?? 'un comprador';
        $precioEs = AvisosComprador::precio($pedido, 'es');
        $que = $pedido->esMuestra() ? 'la muestra' : 'el pedido';
        Auditoria::registrar($request->user()->id, $pedido->comprador?->usuario_id, match ($accion) {
            'ofertar' => 'ofertar_pedido', 'enviar' => 'enviar_muestra', 'cerrar' => 'cerrar_pedido', default => 'responder_pedido',
        }, match ($accion) {
            'ofertar' => "Le hizo una oferta a {$quien} por el lote {$codigo}.",
            'enviar' => "Envió la muestra del lote {$codigo} a {$quien}.",
            'cerrar' => "Cerró {$que} de {$quien} por el lote {$codigo}.",
            default => "Respondió {$que} de {$quien} por el lote {$codigo}.",
        }, ['lote' => $codigo, 'valores' => array_values(array_filter([
            $accion === 'ofertar' ? ['campo' => 'Oferta', 'valor' => $precioEs] : null,
            $pedido->respuesta ? ['campo' => 'Respuesta', 'valor' => $pedido->respuesta] : null,
        ]))]);

        // El correo al comprador, en su idioma
        $comprador = $pedido->comprador;
        $idioma = $comprador?->idiomaPreferido() ?? 'es';
        $clave = match ($accion) {
            'ofertar' => 'ofertado',
            'enviar' => 'muestra_enviada',
            'cerrar' => $pedido->esMuestra() ? 'muestra_cerrada' : 'cerrado',
            default => 'respondido',
        };
        AvisosComprador::enviar($comprador, $clave, [
            'lote' => $codigo,
            'respuesta' => $pedido->respuesta,
            'precio' => AvisosComprador::precio($pedido, $idioma),
        ]);

        return response()->json([
            'message' => match ($accion) {
                'ofertar' => 'Oferta enviada al comprador.',
                'enviar' => 'Listo: el comprador sabe que su muestra va en camino.',
                'cerrar' => $pedido->esMuestra() ? 'Muestra cerrada.' : 'Pedido cerrado.',
                default => 'Respuesta enviada al comprador.',
            },
            'pedido' => CompradorController::pedidoParaMostrar($pedido->fresh(CompradorController::DATOS_DEL_LOTE)) + [
                'cosecha_id' => $pedido->cosecha_id,
                'comprador' => self::datosComprador($pedido->comprador),
            ],
        ]);
    }

    #[OA\Get(
        path: '/administrador/compradores',
        summary: 'Compradores con cuenta (para elegir a quién se le vende un lote)',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        responses: [new OA\Response(response: 200, description: 'Lista de compradores activos')]
    )]
    public function compradores()
    {
        $lista = Comprador::with('usuario:id,nombre,email,telefono,estado')
            ->whereHas('usuario', fn ($q) => $q->where('rol', 'comprador')->where('estado', 'aprobado'))
            ->get()
            ->map(fn (Comprador $c) => self::datosComprador($c))
            ->sortBy(fn ($c) => mb_strtolower($c['nombre_mostrar']))
            ->values();

        return response()->json($lista);
    }

    #[OA\Put(
        path: '/administrador/lotes/{id}/comprador',
        summary: 'Dice a qué cuenta de comprador se le vendió un lote ya exportado',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID del lote')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            properties: [new OA\Property(property: 'comprador_id', type: 'integer', nullable: true, description: 'null: quitar la cuenta (queda solo el nombre)')]
        )),
        responses: [new OA\Response(response: 200, description: 'Guardado'), new OA\Response(response: 422, description: 'El lote no fue exportado')]
    )]
    public function asignarComprador(Request $request, int $id)
    {
        $validator = Validator::make($request->all(), [
            'comprador_id' => 'nullable|integer|exists:comprador,id',
        ], ['comprador_id.exists' => 'Ese comprador no existe.']);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $cosecha = Cosecha::with('exportacion')->findOrFail($id);
        if (! $cosecha->exportacion) {
            return response()->json(['message' => 'Este lote todavía no fue exportado.'], 422);
        }

        $comprador = $request->filled('comprador_id') ? Comprador::with('usuario')->find($request->comprador_id) : null;
        $antes = $cosecha->exportacion->comprador;

        DB::transaction(function () use ($cosecha, $comprador, $request) {
            $cosecha->exportacion->update(array_filter([
                'comprador_id' => $comprador?->id,
                'comprador' => $comprador?->nombreParaMostrar(),
            ], fn ($v, $k) => $k === 'comprador_id' || $v !== null, ARRAY_FILTER_USE_BOTH));

            if ($comprador) {
                self::alVender($cosecha->id, $comprador->id, $request->user()->id);
            }
        });

        Auditoria::registrar($request->user()->id, $comprador?->usuario_id, 'asignar_comprador',
            $comprador
                ? "Indicó que el lote {$cosecha->codigo_trazabilidad} se le vendió a {$comprador->nombreParaMostrar()}."
                : "Quitó la cuenta de comprador del lote {$cosecha->codigo_trazabilidad}.",
            ['lote' => $cosecha->codigo_trazabilidad, 'cambios' => [
                ['campo' => 'Comprador', 'antes' => $antes, 'despues' => $comprador?->nombreParaMostrar() ?? $antes],
            ]]);

        return response()->json([
            'message' => $comprador ? "Listo: {$comprador->nombreParaMostrar()} ya ve este lote en \"Mis compras\"." : 'Se quitó la cuenta del comprador.',
            'exportacion' => $cosecha->exportacion->fresh(),
        ]);
    }

    /**
     * Al venderse un lote: el pedido del comprador que lo compro queda
     * "vendido" y los demas pedidos abiertos de ese lote se cierran (tambien
     * las muestras que nadie mando todavia). A cada uno le llega su correo.
     */
    public static function alVender(int $cosechaId, ?int $compradorId, int $administradorId): void
    {
        $codigo = \App\Models\Cosecha::whereKey($cosechaId)->value('codigo_trazabilidad');
        $abiertos = PedidoCompra::with('comprador.usuario')
            ->where('cosecha_id', $cosechaId)
            ->where(fn ($q) => $q
                ->where(fn ($c) => $c->where('tipo', 'compra')->whereIn('estado', PedidoCompra::ABIERTOS))
                ->orWhere(fn ($m) => $m->where('tipo', 'muestra')->where('estado', 'pendiente')))
            ->get();

        $avisados = [];
        foreach ($abiertos as $pedido) {
            $esSuyo = $compradorId && $pedido->comprador_id === $compradorId;
            $ingles = $pedido->comprador?->idiomaPreferido() === 'en';
            $pedido->update([
                'estado' => $esSuyo && ! $pedido->esMuestra() ? 'vendido' : 'cerrado',
                'respuesta' => $esSuyo
                    ? ($ingles ? 'We sold you this lot. Follow its shipment in "My purchases".' : 'Te vendimos este lote. Sigue su envío en "Mis compras".')
                    : ($ingles ? 'This lot was sold to another buyer.' : 'Este lote ya se vendió a otro comprador.'),
                'respondido_por' => $administradorId,
                'respondido_el' => now(),
            ]);
            if (! $esSuyo && ! isset($avisados[$pedido->comprador_id])) {
                $avisados[$pedido->comprador_id] = true;
                AvisosComprador::enviar($pedido->comprador, 'vendido_a_otro', ['lote' => $codigo]);
            }
        }

        // Al que lo compro: un solo correo, aunque no lo haya pedido por el catalogo
        if ($compradorId) {
            AvisosComprador::enviar(Comprador::with('usuario')->find($compradorId), 'vendido', ['lote' => $codigo]);
        }
    }

    public static function datosComprador(?Comprador $c): ?array
    {
        if (! $c) {
            return null;
        }

        return [
            'id' => $c->id,
            'nombre' => $c->usuario?->nombre,
            'email' => $c->usuario?->email,
            'telefono' => $c->usuario?->telefono,
            'empresa' => $c->empresa,
            'pais' => $c->pais,
            'ciudad' => $c->ciudad,
            'nombre_mostrar' => $c->nombreParaMostrar(),
        ];
    }
}
