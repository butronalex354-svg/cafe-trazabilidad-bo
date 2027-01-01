<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\AvisoCafe;
use App\Models\AvisoCafeLote;
use App\Models\CafeGuardado;
use App\Models\Certificacion;
use App\Models\Comprador;
use App\Models\Cosecha;
use App\Models\DocumentoExportacion;
use App\Models\Parcela;
use App\Models\PedidoCompra;
use App\Models\Reclamo;
use App\Services\Entrega\ConfirmarEntrega;
use App\Support\AvisosComprador;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use OpenApi\Attributes as OA;

/**
 * Lo del comprador (cliente) con su cuenta: pedir un cafe del catalogo o una
 * muestra, aceptar la oferta de la cooperativa, seguir su envio, bajar todos
 * los documentos de su lote (tambien los no publicos y la ubicacion de la
 * parcela para la norma europea EUDR), decir como le llego, reclamar,
 * guardar cafes (corazon), ver quien los cultiva y sus avisos de "cafe asi". Responde en espanol o en ingles segun la
 * cabecera X-Idioma que manda la pantalla.
 */
class CompradorController extends Controller
{
    private const HORAS_PARA_DESHACER = 48;

    private const KG_POR_QQ = 46;

    private function comprador(Request $request): Comprador
    {
        $usuario = $request->user();

        // Una cuenta de comprador siempre tiene su registro (por si se creo a mano)
        return $usuario->comprador ?? Comprador::create(['usuario_id' => $usuario->id]);
    }

    /**
     * Lo que se hace "de a uno" por comprador: si llegan dos peticiones iguales
     * a la vez, la segunda espera y ya ve lo que guardo la primera.
     */
    private function deAUno(Comprador $comprador, \Closure $tarea)
    {
        return DB::transaction(function () use ($comprador, $tarea) {
            Comprador::whereKey($comprador->id)->lockForUpdate()->first();

            return $tarea();
        });
    }

    /** El mensaje en el idioma de la pantalla del comprador */
    private static function t(string $es, string $en): string
    {
        return request()->header('X-Idioma') === 'en' ? $en : $es;
    }

    private static function error(\Illuminate\Contracts\Validation\Validator $validator)
    {
        return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
    }

    #[OA\Get(
        path: '/comprador/pedidos',
        summary: 'Mis pedidos (compras y muestras), con la respuesta u oferta de la cooperativa',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        responses: [new OA\Response(response: 200, description: 'Lista de pedidos, el más nuevo primero')]
    )]
    public function pedidos(Request $request)
    {
        $comprador = $this->comprador($request);

        $pedidos = PedidoCompra::where('comprador_id', $comprador->id)
            ->with(self::DATOS_DEL_LOTE)
            ->orderByDesc('id')
            ->get()
            ->map(fn (PedidoCompra $p) => self::pedidoParaMostrar($p));

        return response()->json($pedidos);
    }

    #[OA\Post(
        path: '/comprador/pedidos',
        summary: 'Pide un café del catálogo o una muestra (le llega al Administrador)',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['codigo'],
            properties: [
                new OA\Property(property: 'codigo', type: 'string', example: 'LOTE-20261022-AB12'),
                new OA\Property(property: 'tipo', type: 'string', enum: ['compra', 'muestra'], description: 'compra (por defecto) o muestra'),
                new OA\Property(property: 'cantidad_qq', type: 'number', nullable: true, description: 'Cuántos quintales (46 kg) quiere (solo compra)'),
                new OA\Property(property: 'direccion_envio', type: 'string', nullable: true, description: 'A dónde mandar la muestra (obligatorio en muestra)'),
                new OA\Property(property: 'mensaje', type: 'string', nullable: true),
            ]
        )),
        responses: [
            new OA\Response(response: 201, description: 'Pedido enviado'),
            new OA\Response(response: 404, description: 'No existe ese lote'),
            new OA\Response(response: 422, description: 'Sin verificar, ya vendido o ya lo pidió'),
        ]
    )]
    public function pedir(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'codigo' => 'required|string|max:40',
            'tipo' => 'nullable|in:compra,muestra',
            'cantidad_qq' => 'nullable|numeric|min:0.5|max:100000',
            'direccion_envio' => 'nullable|required_if:tipo,muestra|string|max:500',
            'mensaje' => 'nullable|string|max:1000',
        ], [
            'codigo.required' => self::t('Falta el código del lote.', 'The lot code is missing.'),
            'cantidad_qq.min' => self::t('La cantidad mínima es medio quintal.', 'The minimum is half a quintal (23 kg).'),
            'direccion_envio.required_if' => self::t('Escribe a dónde te mandamos la muestra.', 'Tell us where to send the sample.'),
            'mensaje.max' => self::t('El mensaje puede tener hasta 1000 letras.', 'The message can have up to 1000 characters.'),
        ]);
        if ($validator->fails()) {
            return self::error($validator);
        }

        $tipo = $request->input('tipo') ?: 'compra';
        $cosecha = Cosecha::with(['verificacion', 'inventario'])->where('codigo_trazabilidad', $request->codigo)->first();
        if (! $cosecha) {
            return response()->json(['message' => self::t('No se encontró ningún lote con ese código.', 'No lot was found with that code.')], 404);
        }
        if ($cosecha->verificacion?->estado !== 'verificado') {
            return response()->json(['message' => self::t('Este café todavía no fue verificado: aún no se puede pedir.', 'This coffee has not been verified yet, so it cannot be requested.')], 422);
        }
        if (! $cosecha->inventario || $cosecha->inventario->estado === 'exportado' || (float) $cosecha->inventario->cantidad_disponible <= 0) {
            return response()->json(['message' => self::t('Este lote ya se vendió.', 'This lot has already been sold.')], 422);
        }

        $hayQq = (float) $cosecha->inventario->cantidad_disponible / self::KG_POR_QQ;
        // (medio quintal se acepta siempre: es lo minimo que se puede pedir)
        if ($tipo === 'compra' && (float) $request->input('cantidad_qq') > max(0.5, round($hayQq, 2))) {
            return response()->json(['message' => self::t(
                'De este lote quedan ' . self::numero($hayQq) . ' quintales: no puedes pedir más.',
                'This lot has ' . self::numero($hayQq) . ' quintals left: you cannot request more.'
            )], 422);
        }

        $comprador = $this->comprador($request);
        // Un solo pedido aunque se toque dos veces el boton (o en dos pestañas)
        $pedido = $this->deAUno($comprador, function () use ($comprador, $cosecha, $tipo, $request) {
            $abierto = PedidoCompra::where('comprador_id', $comprador->id)
                ->where('cosecha_id', $cosecha->id)
                ->where('tipo', $tipo)
                ->whereIn('estado', $tipo === 'muestra' ? PedidoCompra::MUESTRA_ABIERTOS : PedidoCompra::ABIERTOS)
                ->exists();

            return $abierto ? null : PedidoCompra::create([
                'comprador_id' => $comprador->id,
                'cosecha_id' => $cosecha->id,
                'tipo' => $tipo,
                'cantidad_qq' => $tipo === 'compra' ? $request->input('cantidad_qq') : null,
                'direccion_envio' => $tipo === 'muestra' ? trim((string) $request->input('direccion_envio')) : null,
                'mensaje' => $request->input('mensaje'),
                'estado' => 'pendiente',
            ]);
        });
        if (! $pedido) {
            return response()->json(['message' => $tipo === 'muestra'
                ? self::t('Ya pediste una muestra de este lote. Mírala en "Mis pedidos".', 'You already asked for a sample of this lot. See it in "My requests".')
                : self::t('Ya pediste este lote. Mira la respuesta en "Mis pedidos".', 'You already requested this lot. See the reply in "My requests".')], 422);
        }

        $usuario = $request->user();
        Auditoria::registrar($usuario->id, $usuario->id, $tipo === 'muestra' ? 'pedir_muestra' : 'pedir_lote',
            $tipo === 'muestra'
                ? "{$usuario->nombre} pidió una muestra del lote {$cosecha->codigo_trazabilidad}."
                : "{$usuario->nombre} pidió el lote {$cosecha->codigo_trazabilidad}.",
            ['lote' => $cosecha->codigo_trazabilidad, 'valores' => array_values(array_filter([
                ['campo' => 'Comprador', 'valor' => $comprador->nombreParaMostrar()],
                $tipo === 'compra' && $request->filled('cantidad_qq') ? ['campo' => 'Cantidad', 'valor' => self::numero((float) $request->cantidad_qq) . ' qq'] : null,
                $tipo === 'muestra' ? ['campo' => 'Enviar a', 'valor' => $pedido->direccion_envio] : null,
                $request->filled('mensaje') ? ['campo' => 'Mensaje', 'valor' => $request->mensaje] : null,
            ]))]);

        return response()->json([
            'message' => $tipo === 'muestra'
                ? self::t('Listo: pediste la muestra. La cooperativa te avisa cuando la mande.', 'Done: you asked for a sample. The cooperative will let you know when it ships.')
                : self::t('Listo: tu pedido le llegó al administrador. Te avisaremos cuando responda.', 'Done: your request reached the cooperative. We will let you know when they reply.'),
            'pedido' => self::pedidoParaMostrar($pedido->load(self::DATOS_DEL_LOTE)),
        ], 201);
    }

    #[OA\Put(
        path: '/comprador/pedidos/{id}/aceptar',
        summary: 'Acepta la oferta (precio y entrega) de la cooperativa',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Oferta aceptada'), new OA\Response(response: 404, description: 'No es tuyo'), new OA\Response(response: 422, description: 'Sin oferta, vencida o el lote ya se vendió')]
    )]
    public function aceptar(Request $request, int $id)
    {
        $comprador = $this->comprador($request);
        $pedido = PedidoCompra::with(['cosecha.inventario', 'cosecha.verificacion'])->where('comprador_id', $comprador->id)->find($id);

        if (! $pedido) {
            return response()->json(['message' => self::t('Ese pedido no existe.', 'That request does not exist.')], 404);
        }
        if ($pedido->estado !== 'ofertado') {
            return response()->json(['message' => self::t('Ese pedido no tiene una oferta para aceptar.', 'That request has no offer to accept.')], 422);
        }
        if ($pedido->ofertaVencida()) {
            return response()->json(['message' => self::t('La oferta ya venció. Pide otra a la cooperativa con un mensaje nuevo.', 'The offer has expired. Ask the cooperative for a new one.')], 422);
        }
        if ($pedido->cosecha?->verificacion?->estado !== 'verificado') {
            return response()->json(['message' => self::t('Este café está otra vez en revisión. Te avisamos cuando puedas aceptar la oferta.', 'This coffee is under review again. We will let you know when you can accept the offer.')], 422);
        }
        $inventario = $pedido->cosecha?->inventario;
        if (! $inventario || $inventario->estado === 'exportado' || (float) $inventario->cantidad_disponible <= 0) {
            return response()->json(['message' => self::t('Este lote ya se vendió.', 'This lot has already been sold.')], 422);
        }

        // Solo si sigue siendo la misma oferta que vio: si la cooperativa la cambio o
        // la cerro en ese instante (o se toco dos veces), no se acepta otra cosa.
        $acepto = PedidoCompra::whereKey($pedido->id)->where('estado', 'ofertado')
            ->where('respondido_el', $pedido->respondido_el)
            ->update(['estado' => 'aceptado', 'aceptado_el' => now(), 'updated_at' => now()]);
        if (! $acepto) {
            return response()->json(['message' => self::t('La oferta acaba de cambiar. Mírala otra vez.', 'The offer has just changed. Please check it again.')], 422);
        }
        $pedido->refresh();

        $usuario = $request->user();
        $codigo = $pedido->cosecha?->codigo_trazabilidad;
        $precio = AvisosComprador::precio($pedido, 'es');
        Auditoria::registrar($usuario->id, $usuario->id, 'aceptar_oferta',
            "{$usuario->nombre} aceptó la oferta por el lote {$codigo}.",
            ['lote' => $codigo, 'valores' => [['campo' => 'Oferta', 'valor' => $precio]]]);

        AvisosComprador::aLosAdministradores(
            'Un comprador aceptó tu oferta',
            "{$comprador->nombreParaMostrar()} aceptó la oferta por el lote {$codigo} ({$precio}). Ya puedes venderle el lote desde \"Pedidos\".",
            '/administrador/pedidos'
        );

        return response()->json([
            'message' => self::t('¡Listo! Aceptaste la oferta. La cooperativa prepara la venta y te avisa.', 'Done! You accepted the offer. The cooperative is preparing the sale and will let you know.'),
            'pedido' => self::pedidoParaMostrar($pedido->fresh(self::DATOS_DEL_LOTE)),
        ]);
    }

    #[OA\Put(
        path: '/comprador/pedidos/{id}/cancelar',
        summary: 'Cancela un pedido o muestra en curso (o rechaza la oferta), con el motivo si quiere',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: false, content: new OA\JsonContent(
            properties: [new OA\Property(property: 'motivo', type: 'string', nullable: true, example: 'El precio está alto para nosotros')]
        )),
        responses: [new OA\Response(response: 200, description: 'Pedido cancelado'), new OA\Response(response: 404, description: 'No es tuyo o no existe'), new OA\Response(response: 422, description: 'Ya no está en curso')]
    )]
    public function cancelar(Request $request, int $id)
    {
        $validator = Validator::make($request->all(), ['motivo' => 'nullable|string|max:500']);
        if ($validator->fails()) {
            return self::error($validator);
        }

        $comprador = $this->comprador($request);
        $pedido = PedidoCompra::with('cosecha:id,codigo_trazabilidad')->where('comprador_id', $comprador->id)->find($id);

        if (! $pedido) {
            return response()->json(['message' => self::t('Ese pedido no existe.', 'That request does not exist.')], 404);
        }
        // Una muestra ya enviada no se cancela: se marca como recibida
        $cancelables = $pedido->esMuestra() ? ['pendiente'] : PedidoCompra::ABIERTOS;
        if (! in_array($pedido->estado, $cancelables, true)) {
            return response()->json(['message' => self::t('Ese pedido ya no está en curso.', 'That request is no longer open.')], 422);
        }

        $habiaOferta = $pedido->estado === 'ofertado';
        $pedido->update(['estado' => 'cancelado', 'motivo_comprador' => $request->input('motivo') ?: null]);

        $usuario = $request->user();
        $codigo = $pedido->cosecha?->codigo_trazabilidad;
        Auditoria::registrar($usuario->id, $usuario->id, 'cancelar_pedido',
            $habiaOferta
                ? "{$usuario->nombre} no aceptó la oferta por el lote {$codigo}."
                : "{$usuario->nombre} canceló su " . ($pedido->esMuestra() ? 'muestra' : 'pedido') . " del lote {$codigo}.",
            ['lote' => $codigo, 'valores' => $pedido->motivo_comprador ? [['campo' => 'Motivo', 'valor' => $pedido->motivo_comprador]] : []]);

        return response()->json(['message' => $habiaOferta
            ? self::t('Listo: le dijimos a la cooperativa que no te conviene.', 'Done: we told the cooperative the offer does not suit you.')
            : self::t('Pedido cancelado.', 'Request cancelled.')]);
    }

    #[OA\Put(
        path: '/comprador/pedidos/{id}/muestra-recibida',
        summary: 'Marca la muestra como recibida y anota su propio puntaje de taza',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: false, content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'puntaje', type: 'number', nullable: true, description: 'Su puntaje SCA (0 a 100)'),
                new OA\Property(property: 'notas', type: 'string', nullable: true),
            ]
        )),
        responses: [new OA\Response(response: 200, description: 'Guardado'), new OA\Response(response: 422, description: 'No es una muestra enviada')]
    )]
    public function muestraRecibida(Request $request, int $id)
    {
        $validator = Validator::make($request->all(), [
            'puntaje' => 'nullable|numeric|min:0|max:100',
            'notas' => 'nullable|string|max:1000',
        ], [
            'puntaje.max' => self::t('El puntaje va de 0 a 100.', 'The score goes from 0 to 100.'),
            'puntaje.min' => self::t('El puntaje va de 0 a 100.', 'The score goes from 0 to 100.'),
        ]);
        if ($validator->fails()) {
            return self::error($validator);
        }

        $comprador = $this->comprador($request);
        $pedido = PedidoCompra::with('cosecha:id,codigo_trazabilidad')->where('comprador_id', $comprador->id)->find($id);
        if (! $pedido) {
            return response()->json(['message' => self::t('Ese pedido no existe.', 'That request does not exist.')], 404);
        }
        if (! $pedido->esMuestra() || ! in_array($pedido->estado, ['enviada', 'recibida'], true)) {
            return response()->json(['message' => self::t('Esa muestra todavía no fue enviada.', 'That sample has not been shipped yet.')], 422);
        }

        $pedido->update([
            'estado' => 'recibida',
            'recibida_el' => $pedido->recibida_el ?? now(),
            'puntaje_comprador' => $request->input('puntaje'),
            'notas_comprador' => $request->input('notas') ?: null,
        ]);

        $usuario = $request->user();
        Auditoria::registrar($usuario->id, $usuario->id, 'muestra_recibida',
            "{$usuario->nombre} recibió la muestra del lote {$pedido->cosecha?->codigo_trazabilidad}.",
            ['lote' => $pedido->cosecha?->codigo_trazabilidad, 'valores' => array_values(array_filter([
                $pedido->puntaje_comprador !== null ? ['campo' => 'Su puntaje', 'valor' => self::numero($pedido->puntaje_comprador)] : null,
                $pedido->notas_comprador ? ['campo' => 'Notas', 'valor' => $pedido->notas_comprador] : null,
            ]))]);

        return response()->json([
            'message' => self::t('Gracias: la cooperativa ya ve cómo te pareció la muestra.', 'Thank you: the cooperative can now see what you thought of the sample.'),
            'pedido' => self::pedidoParaMostrar($pedido->fresh(self::DATOS_DEL_LOTE)),
        ]);
    }

    #[OA\Put(
        path: '/comprador/idioma',
        summary: 'Idioma de los correos y avisos del comprador (es o en)',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['idioma'],
            properties: [new OA\Property(property: 'idioma', type: 'string', enum: ['es', 'en'])]
        )),
        responses: [new OA\Response(response: 200, description: 'Guardado')]
    )]
    public function idioma(Request $request)
    {
        $validator = Validator::make($request->all(), ['idioma' => 'required|in:es,en']);
        if ($validator->fails()) {
            return self::error($validator);
        }

        $this->comprador($request)->update(['idioma' => $request->idioma]);

        return response()->json(['message' => $request->idioma === 'en' ? 'Language saved.' : 'Idioma guardado.', 'idioma' => $request->idioma]);
    }

    #[OA\Get(
        path: '/comprador/compras',
        summary: 'Mis compras: los lotes que se me vendieron, con su envío, documentos, cómo llegó y mis reclamos',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        responses: [new OA\Response(response: 200, description: 'Lotes comprados')]
    )]
    public function compras(Request $request)
    {
        $comprador = $this->comprador($request);

        $lotes = Cosecha::whereHas('exportacion', fn ($q) => $q->where('comprador_id', $comprador->id))
            ->with([
                // ubicacion y borde: para el mapa del viaje (tambien salen en la pagina del QR)
                'parcela:id,productor_id,nombre_parcela,ubicacion,poligono,altitud_msnm,comunidad,municipio,provincia,departamento,deforestacion,deforestacion_revisada_el,tamano_terreno',
                'parcela.productor:id,nombre_completo,whatsapp',
                'exportacion',
                'controlesCalidad:id,cosecha_id,puntaje_taza,notas_cata,criba,humedad',
                'envios' => fn ($q) => $q->orderBy('fecha')->orderBy('id'),
                'documentos' => fn ($q) => $q->orderBy('id'),
                'fotosEntrega' => fn ($q) => $q->orderBy('id'),
                // solo los reclamos que hizo este comprador
                'reclamos' => fn ($q) => $q->where('comprador_id', $comprador->id)->orderByDesc('id'),
            ])
            ->orderByDesc('id')
            ->get();

        $lotes->each(function (Cosecha $c) {
            // El precio al productor solo si el Administrador eligio mostrarlo
            if ($c->exportacion && ! $c->exportacion->mostrar_precio) {
                $c->exportacion->makeHidden(['precio_productor_bs']);
            }
            $c->exportacion?->makeHidden(['enlace_chofer_activo']);
        });

        return response()->json($lotes);
    }

    #[OA\Put(
        path: '/comprador/compras/{id}/recibido',
        summary: '"Ya me llegó": cómo llegó el café y qué puntaje le dio; el envío pasa solo a Entregado',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID del lote')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['llegada'],
            properties: [
                new OA\Property(property: 'llegada', type: 'string', enum: ['bien', 'con_problemas']),
                new OA\Property(property: 'sacos_recibidos', type: 'integer', nullable: true, description: 'Cuántos sacos contó: si no son los que salieron, se avisa a la cooperativa'),
                new OA\Property(property: 'precinto_llegada', type: 'string', enum: ['ok', 'mal', 'no_vi'], nullable: true, description: 'ok: mismo número y sin romper; mal: roto o con otro número'),
                new OA\Property(property: 'fecha', type: 'string', format: 'date', nullable: true, description: 'El día en que llegó (hoy si no se indica)'),
                new OA\Property(property: 'puntaje', type: 'number', nullable: true, description: 'Su puntaje SCA (0 a 100)'),
                new OA\Property(property: 'comentario', type: 'string', nullable: true, description: 'Obligatorio si llegó con problemas (se vuelve un reclamo)'),
            ]
        )),
        responses: [new OA\Response(response: 200, description: 'Guardado'), new OA\Response(response: 404, description: 'No es un lote tuyo')]
    )]
    public function recibido(Request $request, int $id, ConfirmarEntrega $entrega)
    {
        $comprador = $this->comprador($request);
        $cosecha = Cosecha::with(['exportacion', 'parcela'])->whereHas('exportacion', fn ($q) => $q->where('comprador_id', $comprador->id))->find($id);
        if (! $cosecha) {
            return response()->json(['message' => self::t('Ese lote no es una compra tuya.', 'That lot is not one of your purchases.')], 404);
        }

        // Un dia de margen a cada lado: en el pais del comprador puede ser otra fecha
        $zona = config('app.zona_local');
        $desde = ($cosecha->exportacion->created_at ?? now()->subYears(5))->copy()->setTimezone($zona)->subDay()->toDateString();
        $hasta = now($zona)->addDay()->toDateString();
        $validator = Validator::make($request->all(), [
            'llegada' => 'required|in:bien,con_problemas',
            'fecha' => "bail|nullable|string|date_format:Y-m-d|after_or_equal:{$desde}|before_or_equal:{$hasta}",
            'puntaje' => 'nullable|numeric|min:0|max:100',
            'comentario' => 'nullable|required_if:llegada,con_problemas|string|max:1000',
            'sacos_recibidos' => 'nullable|integer|min:0|max:100000',
            'precinto_llegada' => 'nullable|in:ok,mal,no_vi',
        ], [
            'sacos_recibidos.integer' => self::t('Los sacos tienen que ser un número entero.', 'Bags must be a whole number.'),
            'sacos_recibidos.min' => self::t('Los sacos no pueden ser menos de 0.', 'Bags cannot be less than 0.'),
            'llegada.required' => self::t('Dinos si llegó bien o con problemas.', 'Tell us whether it arrived well or with problems.'),
            'fecha.date_format' => self::t('Revisa el día en que llegó.', 'Check the day it arrived.'),
            'fecha.after_or_equal' => self::t('No pudo llegar antes de que se autorizara el envío.', 'It could not arrive before the shipment was authorized.'),
            'fecha.before_or_equal' => self::t('El día en que llegó no puede ser futuro.', 'The arrival day cannot be in the future.'),
            'comentario.required_if' => self::t('Cuéntanos qué problema tuvo.', 'Tell us what the problem was.'),
            'puntaje.max' => self::t('El puntaje va de 0 a 100.', 'The score goes from 0 to 100.'),
            'puntaje.min' => self::t('El puntaje va de 0 a 100.', 'The score goes from 0 to 100.'),
        ]);
        if ($validator->fails()) {
            return self::error($validator);
        }

        $usuario = $request->user();
        $camino = $entrega->camino($cosecha);
        [$primeraVez, $entregadoSolo] = DB::transaction(function () use ($request, $cosecha, $comprador, $usuario, $entrega, $camino) {
            $envio = $entrega->confirmar($cosecha, $request->input('fecha'), $camino);
            $x = $cosecha->exportacion->refresh();
            $antes = [$x->recibido_el, $x->llegada, $x->comentario_comprador];
            $x->update([
                'recibido_el' => $x->recibido_el ?? now(),
                'llegada' => $request->llegada,
                'puntaje_comprador' => $request->input('puntaje'),
                'comentario_comprador' => $request->input('comentario') ?: null,
                'sacos_recibidos' => $request->input('sacos_recibidos'),
                'precinto_llegada' => $request->input('precinto_llegada'),
            ]);

            // Si llego con problemas, la cooperativa lo ve como un reclamo (uno
            // solo, aunque despues cambie el puntaje o agregue fotos)
            if ($request->llegada === 'con_problemas' && ($antes[1] !== 'con_problemas' || $antes[2] !== $request->comentario)) {
                Reclamo::create([
                    'cosecha_id' => $cosecha->id,
                    'comprador_id' => $comprador->id,
                    'nombre_comprador' => $comprador->nombreParaMostrar(),
                    'contacto_comprador' => $usuario->email,
                    'mensaje' => $request->comentario,
                    'estado' => 'pendiente',
                    'created_at' => now(),
                ]);
            }

            return [$antes[0] === null, $envio->wasRecentlyCreated];
        });

        $x = $cosecha->exportacion;
        $noCoincide = $x->noCoincide();
        Auditoria::registrar($usuario->id, $usuario->id, 'cafe_recibido',
            "{$usuario->nombre} dijo que el lote {$cosecha->codigo_trazabilidad} llegó " . ($request->llegada === 'bien' ? 'bien' : 'con problemas') . '.',
            ['lote' => $cosecha->codigo_trazabilidad, 'valores' => array_values(array_filter([
                $entregadoSolo ? ['campo' => 'Estado del envío', 'valor' => 'Pasó a Entregado con esta confirmación'] : null,
                $x->sacos_recibidos !== null ? ['campo' => 'Sacos que recibió', 'valor' => $x->sacos_recibidos . ($x->sacos ? " de {$x->sacos}" : '')] : null,
                $x->precinto_llegada ? ['campo' => 'Precinto', 'valor' => ['ok' => 'Mismo número y sin romper', 'mal' => 'Roto o con otro número', 'no_vi' => 'No lo revisó'][$x->precinto_llegada]] : null,
                $request->filled('puntaje') ? ['campo' => 'Su puntaje', 'valor' => self::numero((float) $request->puntaje)] : null,
                $request->filled('comentario') ? ['campo' => 'Comentario', 'valor' => $request->comentario] : null,
            ]))]);

        if ($primeraVez) {
            AvisosComprador::aLosAdministradores(
                'El comprador confirmó la entrega',
                "{$comprador->nombreParaMostrar()} dice que el lote {$cosecha->codigo_trazabilidad} le llegó "
                    . ($request->llegada === 'bien' ? 'bien.' : "con problemas: \"{$request->comentario}\"")
                    . ($noCoincide ? ' OJO, no coincide: ' . implode(' y ', $noCoincide) . '.' : ''),
                $request->llegada === 'bien' ? "/administrador/exportacion?ver={$cosecha->id}" : '/administrador/reclamos'
            );
        }

        $avisoDiferencia = $noCoincide
            ? self::t(' También le avisamos lo que no coincide con lo que se mandó.', ' We also told them what does not match what was shipped.')
            : '';

        return response()->json([
            'message' => ($request->llegada === 'bien'
                ? self::t('¡Gracias! La cooperativa y el productor ya saben cómo te llegó su café.', 'Thank you! The cooperative and the producer now know how their coffee arrived.')
                : self::t('Gracias. Tu reclamo le llegó a la cooperativa; te responde por aquí.', 'Thank you. Your claim reached the cooperative; they will reply here.')) . $avisoDiferencia,
            'exportacion' => $cosecha->exportacion->fresh(),
        ]);
    }

    #[OA\Delete(
        path: '/comprador/compras/{id}/recibido',
        summary: '"Me equivoqué, todavía no llegó": quita la confirmación (hasta 2 días después)',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'El envío vuelve a como estaba'), new OA\Response(response: 422, description: 'No estaba confirmado o ya pasó el plazo')]
    )]
    public function deshacerRecibido(Request $request, int $id, ConfirmarEntrega $entrega)
    {
        $comprador = $this->comprador($request);
        $cosecha = Cosecha::with('exportacion')->whereHas('exportacion', fn ($q) => $q->where('comprador_id', $comprador->id))->find($id);
        if (! $cosecha) {
            return response()->json(['message' => self::t('Ese lote no es una compra tuya.', 'That lot is not one of your purchases.')], 404);
        }
        $recibido = $cosecha->exportacion->recibido_el;
        if (! $recibido) {
            return response()->json(['message' => self::t('Todavía no habías confirmado que llegó.', 'You had not confirmed the arrival yet.')], 422);
        }
        if ($recibido->lt(now()->subHours(self::HORAS_PARA_DESHACER))) {
            return response()->json(['message' => self::t(
                'Ya pasaron más de 2 días. Si hubo un error, escríbele a la cooperativa con "Tengo un problema".',
                'More than 2 days have passed. If there was a mistake, write to the cooperative with "I have a problem".'
            )], 422);
        }

        $usuario = $request->user();
        DB::transaction(function () use ($cosecha, $entrega) {
            $entrega->deshacer($cosecha);
            $cosecha->exportacion->update([
                'recibido_el' => null, 'llegada' => null, 'puntaje_comprador' => null, 'comentario_comprador' => null,
                'sacos_recibidos' => null, 'precinto_llegada' => null,
            ]);
            $cosecha->fotosEntrega()->where('subida_por', 'comprador')->get()->each->delete();
        });

        Auditoria::registrar($usuario->id, $usuario->id, 'deshacer_recibido',
            "{$usuario->nombre} corrigió: el lote {$cosecha->codigo_trazabilidad} todavía no le llegó.",
            ['lote' => $cosecha->codigo_trazabilidad]);

        return response()->json(['message' => self::t('Listo: quitamos tu confirmación. Cuando te llegue, avísanos por aquí.', 'Done: we removed your confirmation. When it arrives, tell us here.')]);
    }

    #[OA\Post(
        path: '/comprador/compras/{id}/reclamos',
        summary: 'Reclamo de un lote comprado (la respuesta se ve en "Mis compras")',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID del lote')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['mensaje'],
            properties: [new OA\Property(property: 'mensaje', type: 'string')]
        )),
        responses: [new OA\Response(response: 201, description: 'Reclamo registrado'), new OA\Response(response: 404, description: 'No es un lote tuyo')]
    )]
    public function reclamar(Request $request, int $id)
    {
        $validator = Validator::make($request->all(), ['mensaje' => 'required|string|max:1000'], [
            'mensaje.required' => self::t('Cuéntanos qué pasó.', 'Tell us what happened.'),
            'mensaje.max' => self::t('El mensaje puede tener hasta 1000 letras.', 'The message can have up to 1000 characters.'),
        ]);
        if ($validator->fails()) {
            return self::error($validator);
        }

        $comprador = $this->comprador($request);
        $cosecha = Cosecha::whereHas('exportacion', fn ($q) => $q->where('comprador_id', $comprador->id))->find($id);
        if (! $cosecha) {
            return response()->json(['message' => self::t('Ese lote no es una compra tuya.', 'That lot is not one of your purchases.')], 404);
        }

        $usuario = $request->user();
        $reclamo = Reclamo::create([
            'cosecha_id' => $cosecha->id,
            'comprador_id' => $comprador->id,
            'nombre_comprador' => $comprador->nombreParaMostrar(),
            'contacto_comprador' => $usuario->email,
            'mensaje' => $request->mensaje,
            'estado' => 'pendiente',
            'created_at' => now(),
        ]);

        Auditoria::registrar($usuario->id, $usuario->id, 'reclamo_comprador',
            "{$usuario->nombre} hizo un reclamo del lote {$cosecha->codigo_trazabilidad}.",
            ['lote' => $cosecha->codigo_trazabilidad, 'valores' => [['campo' => 'Reclamo', 'valor' => $request->mensaje]]]);

        return response()->json([
            'message' => self::t('Tu reclamo le llegó a la cooperativa. Te responde por aquí.', 'Your claim reached the cooperative. They will reply here.'),
            'reclamo' => $reclamo,
        ], 201);
    }

    #[OA\Get(
        path: '/comprador/compras/{id}/parcela',
        summary: 'Ubicación de la parcela del lote (GeoJSON) para la declaración EUDR de la Unión Europea',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID del lote')],
        responses: [new OA\Response(response: 200, description: 'Archivo .geojson'), new OA\Response(response: 404, description: 'No es un lote tuyo'), new OA\Response(response: 422, description: 'La parcela no tiene ubicación')]
    )]
    public function parcelaGeojson(Request $request, int $id)
    {
        $comprador = $this->comprador($request);
        $cosecha = Cosecha::with(['parcela.productor', 'verificacion'])
            ->whereHas('exportacion', fn ($q) => $q->where('comprador_id', $comprador->id))
            ->find($id);
        if (! $cosecha) {
            return response()->json(['message' => self::t('Ese lote no es una compra tuya.', 'That lot is not one of your purchases.')], 404);
        }

        $parcela = $cosecha->parcela;
        $geometria = self::geometria($parcela?->poligono, $parcela?->ubicacion);
        if (! $geometria) {
            return response()->json(['message' => self::t('La parcela de este lote no tiene su ubicación en el mapa.', 'The plot of this lot has no location on the map.')], 422);
        }

        $lugar = implode(', ', array_values(array_unique(array_filter([$parcela->comunidad, $parcela->municipio, $parcela->provincia, $parcela->departamento]))));
        $geojson = [
            'type' => 'FeatureCollection',
            'features' => [[
                'type' => 'Feature',
                'geometry' => $geometria,
                'properties' => array_filter([
                    // Nombres que pide el sistema de la UE para la declaracion
                    'ProducerName' => $parcela->productor?->nombre_completo,
                    'ProducerCountry' => 'BO',
                    'ProductionPlace' => $lugar ?: $parcela->nombre_parcela,
                    'Area' => $parcela->tamano_terreno !== null ? (float) $parcela->tamano_terreno : null,
                    // Datos del lote para quien lo revise
                    'Lot' => $cosecha->codigo_trazabilidad,
                    'Commodity' => 'Coffee (HS 0901)',
                    'HarvestDate' => $cosecha->fecha ? (string) \Illuminate\Support\Carbon::parse($cosecha->fecha)->toDateString() : null,
                    'QuantityKg' => $cosecha->cantidad !== null ? (float) $cosecha->cantidad : null,
                    'PlotName' => $parcela->nombre_parcela,
                    'AltitudeMasl' => $parcela->altitud_msnm,
                    'DeforestationCheck' => $parcela->deforestacion,
                    'DeforestationCheckedOn' => $parcela->deforestacion_revisada_el?->toDateString(),
                    'VerifiedOn' => $cosecha->verificacion?->fecha_resolucion?->toDateString(),
                    'Source' => 'CaféTrace Bolivia',
                ], fn ($v) => $v !== null && $v !== ''),
            ]],
        ];

        $usuario = $request->user();
        Auditoria::registrar($usuario->id, $usuario->id, 'descargar_parcela',
            "{$usuario->nombre} bajó la ubicación de la parcela del lote {$cosecha->codigo_trazabilidad} (EUDR).",
            ['lote' => $cosecha->codigo_trazabilidad]);

        $nombre = 'parcela-' . preg_replace('/[^A-Za-z0-9\-]/', '', $cosecha->codigo_trazabilidad) . '.geojson';

        return response(json_encode($geojson, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 200, [
            'Content-Type' => 'application/geo+json; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"{$nombre}\"",
        ]);
    }

    /**
     * GeoJSON usa [longitud, latitud]. El borde se guarda como [[lat, lng], ...]
     * y la ubicacion como "lat, lng". Con borde: poligono cerrado; sin el: punto.
     */
    public static function geometria(?array $poligono, ?string $ubicacion): ?array
    {
        $puntos = collect($poligono ?? [])
            ->filter(fn ($p) => is_array($p) && count($p) >= 2 && is_numeric($p[0]) && is_numeric($p[1]))
            ->map(fn ($p) => [round((float) $p[1], 6), round((float) $p[0], 6)])
            ->values()
            ->all();

        if (count($puntos) >= 3) {
            if ($puntos[0] !== $puntos[count($puntos) - 1]) {
                $puntos[] = $puntos[0];
            }

            return ['type' => 'Polygon', 'coordinates' => [$puntos]];
        }

        if ($ubicacion && preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$/', $ubicacion, $m)) {
            return ['type' => 'Point', 'coordinates' => [round((float) $m[2], 6), round((float) $m[1], 6)]];
        }

        return null;
    }

    #[OA\Get(
        path: '/comprador/avisos',
        summary: 'Mis avisos de "Avísame cuando haya café así"',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        responses: [new OA\Response(response: 200, description: 'Lista de avisos')]
    )]
    public function avisos(Request $request)
    {
        $comprador = $this->comprador($request);

        return response()->json(
            AvisoCafe::where('comprador_id', $comprador->id)->withCount('lotes')->orderByDesc('id')->get()
        );
    }

    #[OA\Post(
        path: '/comprador/avisos',
        summary: 'Guarda los filtros del catálogo: avisa cuando se verifique un café así',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'buscar', type: 'string', nullable: true),
                new OA\Property(property: 'departamento', type: 'string', nullable: true),
                new OA\Property(property: 'proceso', type: 'string', nullable: true),
                new OA\Property(property: 'variedad', type: 'string', nullable: true),
                new OA\Property(property: 'puntaje_min', type: 'number', nullable: true),
                new OA\Property(property: 'altitud_min', type: 'integer', nullable: true),
                new OA\Property(property: 'certificacion', type: 'string', nullable: true),
            ]
        )),
        responses: [new OA\Response(response: 201, description: 'Aviso guardado'), new OA\Response(response: 422, description: 'Sin filtros, repetido o demasiados avisos')]
    )]
    public function crearAviso(Request $request)
    {
        $filtros = self::filtrosDelAviso($request);
        if (! is_array($filtros)) {
            return $filtros;
        }

        $comprador = $this->comprador($request);
        $aviso = $this->deAUno($comprador, function () use ($comprador, $filtros) {
            $existentes = AvisoCafe::where('comprador_id', $comprador->id)->get();

            return match (true) {
                $existentes->count() >= AvisoCafe::MAXIMO_POR_COMPRADOR => 'lleno',
                $existentes->contains(fn (AvisoCafe $a) => self::mismosFiltros($a->filtros ?? [], $filtros)) => 'repetido',
                default => AvisoCafe::create(['comprador_id' => $comprador->id, 'filtros' => $filtros, 'activo' => true]),
            };
        });
        if ($aviso === 'lleno') {
            return response()->json(['message' => self::t('Ya tienes 10 avisos. Borra alguno para guardar otro.', 'You already have 10 alerts. Delete one to save another.')], 422);
        }
        if ($aviso === 'repetido') {
            return response()->json(['message' => self::t('Ya tienes un aviso con esos mismos filtros.', 'You already have an alert with those filters.')], 422);
        }

        return response()->json([
            'message' => self::t('Listo: te avisamos (en la campana y por correo) cuando se verifique un café así.', 'Done: we will let you know (bell and email) when a coffee like this is verified.'),
            'aviso' => $aviso->loadCount('lotes'),
        ], 201);
    }

    #[OA\Put(
        path: '/comprador/avisos/{id}',
        summary: 'Cambia los filtros de un aviso',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Aviso cambiado'), new OA\Response(response: 404, description: 'No es tuyo'), new OA\Response(response: 422, description: 'Sin filtros o repetido')]
    )]
    public function cambiarAviso(Request $request, int $id)
    {
        $comprador = $this->comprador($request);
        $aviso = AvisoCafe::where('comprador_id', $comprador->id)->find($id);
        if (! $aviso) {
            return response()->json(['message' => self::t('Ese aviso no existe.', 'That alert does not exist.')], 404);
        }

        $filtros = self::filtrosDelAviso($request);
        if (! is_array($filtros)) {
            return $filtros;
        }
        $otros = AvisoCafe::where('comprador_id', $comprador->id)->where('id', '!=', $aviso->id)->get();
        if ($otros->contains(fn (AvisoCafe $a) => self::mismosFiltros($a->filtros ?? [], $filtros))) {
            return response()->json(['message' => self::t('Ya tienes un aviso con esos mismos filtros.', 'You already have an alert with those filters.')], 422);
        }

        DB::transaction(function () use ($aviso, $filtros) {
            $aviso->update(['filtros' => $filtros]);
            // Los lotes que encontro con los filtros de antes y ya no calzan se sacan
            $aviso->lotes()->with(['cosecha.parcela.productor.certificaciones', 'cosecha.controlesCalidad'])->get()
                ->reject(fn (AvisoCafeLote $l) => $l->cosecha && $aviso->coincide($l->cosecha))
                ->each->delete();
        });

        return response()->json([
            'message' => self::t('Aviso cambiado.', 'Alert updated.'),
            'aviso' => $aviso->loadCount('lotes'),
        ]);
    }

    #[OA\Delete(
        path: '/comprador/avisos/{id}',
        summary: 'Borra un aviso',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Borrado'), new OA\Response(response: 404, description: 'No es tuyo')]
    )]
    public function borrarAviso(Request $request, int $id)
    {
        $comprador = $this->comprador($request);
        $aviso = AvisoCafe::where('comprador_id', $comprador->id)->find($id);
        if (! $aviso) {
            return response()->json(['message' => self::t('Ese aviso no existe.', 'That alert does not exist.')], 404);
        }
        $aviso->delete();

        return response()->json(['message' => self::t('Aviso borrado.', 'Alert deleted.')]);
    }

    /** Los filtros que mando el comprador, ya revisados (o la respuesta con el error) */
    private static function filtrosDelAviso(Request $request): array|JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'buscar' => 'nullable|string|max:80',
            'departamento' => 'nullable|string|max:80',
            'proceso' => 'nullable|in:lavado,natural,honey',
            'variedad' => 'nullable|string|max:80',
            'puntaje_min' => 'nullable|numeric|min:0|max:100',
            'altitud_min' => 'nullable|integer|min:0|max:6000',
            'certificacion' => 'nullable|in:' . implode(',', array_keys(Certificacion::TIPOS)),
        ]);
        if ($validator->fails()) {
            return self::error($validator);
        }

        $filtros = [];
        foreach (AvisoCafe::FILTROS as $clave) {
            $valor = $request->input($clave);
            if ($valor !== null && $valor !== '') {
                $filtros[$clave] = is_string($valor) ? trim($valor) : $valor;
            }
        }
        if (! $filtros) {
            return response()->json(['message' => self::t('Elige al menos un filtro (lugar, proceso, puntaje…) para saber qué café buscas.', 'Choose at least one filter (place, process, score…) so we know what coffee you want.')], 422);
        }
        ksort($filtros);

        return $filtros;
    }

    private static function mismosFiltros(array $a, array $b): bool
    {
        ksort($a);
        ksort($b);

        return array_map('strval', $a) == array_map('strval', $b);
    }

    #[OA\Get(
        path: '/comprador/guardados',
        summary: 'Los cafés que marqué con el corazón (con los datos del catálogo)',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        responses: [new OA\Response(response: 200, description: 'Lista de lotes, el último guardado primero')]
    )]
    public function guardados(Request $request)
    {
        $comprador = $this->comprador($request);
        $guardados = CafeGuardado::where('comprador_id', $comprador->id)->orderByDesc('id')->get();

        // Si a un lote le quitaron la verificacion, deja de verse aqui tambien
        $lotes = CatalogoCafeController::verificados()
            ->whereIn('id', $guardados->pluck('cosecha_id'))
            ->with(CatalogoCafeController::DATOS_DE_TARJETA)
            ->get()
            ->keyBy('id');

        return response()->json(
            $guardados->filter(fn (CafeGuardado $g) => $lotes->has($g->cosecha_id))
                ->map(fn (CafeGuardado $g) => CatalogoCafeController::tarjeta($lotes[$g->cosecha_id]) + ['guardado_el' => $g->created_at?->toIso8601String()])
                ->values()
        );
    }

    #[OA\Post(
        path: '/comprador/guardados',
        summary: 'Guarda un café (corazón)',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['codigo'],
            properties: [new OA\Property(property: 'codigo', type: 'string', example: 'LOTE-20261022-AB12')]
        )),
        responses: [new OA\Response(response: 201, description: 'Guardado'), new OA\Response(response: 404, description: 'No hay un café verificado con ese código'), new OA\Response(response: 422, description: 'Demasiados guardados')]
    )]
    public function guardar(Request $request)
    {
        $validator = Validator::make($request->all(), ['codigo' => 'required|string|max:50']);
        if ($validator->fails()) {
            return self::error($validator);
        }

        $cosecha = CatalogoCafeController::verificados()->where('codigo_trazabilidad', $request->codigo)
            ->with(CatalogoCafeController::DATOS_DE_TARJETA)->first();
        if (! $cosecha) {
            return response()->json(['message' => self::t('Ese café ya no está en el catálogo.', 'That coffee is no longer in the catalog.')], 404);
        }

        $comprador = $this->comprador($request);
        $guardado = $this->deAUno($comprador, function () use ($comprador, $cosecha) {
            $mios = CafeGuardado::where('comprador_id', $comprador->id);
            if (! (clone $mios)->where('cosecha_id', $cosecha->id)->exists() && $mios->count() >= CafeGuardado::MAXIMO_POR_COMPRADOR) {
                return null;
            }

            return CafeGuardado::firstOrCreate(['comprador_id' => $comprador->id, 'cosecha_id' => $cosecha->id]);
        });
        if (! $guardado) {
            return response()->json(['message' => self::t('Ya tienes 60 cafés guardados. Quita alguno para guardar otro.', 'You already have 60 saved coffees. Remove one to save another.')], 422);
        }

        return response()->json([
            'message' => self::t('Guardado. Lo encuentras en "Guardados".', 'Saved. You can find it in "Saved".'),
            'lote' => CatalogoCafeController::tarjeta($cosecha) + ['guardado_el' => $guardado->created_at?->toIso8601String()],
        ], 201);
    }

    #[OA\Delete(
        path: '/comprador/guardados/{codigo}',
        summary: 'Quita un café de mis guardados',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'codigo', in: 'path', required: true, schema: new OA\Schema(type: 'string'))],
        responses: [new OA\Response(response: 200, description: 'Quitado (aunque ya no estuviera)')]
    )]
    public function quitarGuardado(Request $request, string $codigo)
    {
        CafeGuardado::where('comprador_id', $this->comprador($request)->id)
            ->whereHas('cosecha', fn ($q) => $q->where('codigo_trazabilidad', $codigo))
            ->delete();

        return response()->json(['message' => self::t('Quitado de tus guardados.', 'Removed from your saved coffees.')]);
    }

    #[OA\Get(
        path: '/comprador/productores',
        summary: 'Quién cultiva el café verificado: su zona, parcelas, certificaciones y lotes',
        description: 'Nunca lleva el CI, los teléfonos, la dirección ni el punto exacto de la parcela: el contacto es por la cooperativa.',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        responses: [new OA\Response(response: 200, description: 'Lista de productores con café verificado')]
    )]
    public function productores()
    {
        $porProductor = CatalogoCafeController::verificados()
            ->with(CatalogoCafeController::DATOS_DE_TARJETA)
            ->orderByDesc('id')
            ->get()
            ->filter(fn (Cosecha $c) => $c->parcela?->productor)
            ->groupBy(fn (Cosecha $c) => $c->parcela->productor_id);

        return response()->json($porProductor->map(function ($cosechas, $id) {
            $productor = $cosechas->first()->parcela->productor;
            $lotes = $cosechas->map(fn (Cosecha $c) => CatalogoCafeController::tarjeta($c))->values();

            return [
                'id' => (int) $id,
                'nombre' => $productor->nombre_completo,
                'certificaciones' => CatalogoCafeController::certificacionesVigentes($productor->certificaciones),
                // Solo las parcelas de su cafe verificado (el punto, aproximado)
                'parcelas' => $cosechas->pluck('parcela')->unique('id')->map(fn (Parcela $p) => [
                    'comunidad' => $p->comunidad,
                    'municipio' => $p->municipio,
                    'provincia' => $p->provincia,
                    'departamento' => $p->departamento,
                    'altitud_msnm' => $p->altitud_msnm,
                    'hectareas' => $p->tamano_terreno !== null ? (float) $p->tamano_terreno : null,
                    'sin_deforestacion' => $p->deforestacion === 'sin_deforestacion',
                ])->values(),
                'lotes' => $lotes,
                'disponibles' => $lotes->where('disponible', true)->count(),
                'kg_disponibles' => (float) $lotes->sum('kg_disponibles'),
                'mejor_puntaje' => $lotes->max('puntaje_taza'),
            ];
        })->sortBy([['disponibles', 'desc'], ['mejor_puntaje', 'desc'], ['nombre', 'asc']])->values());
    }

    #[OA\Get(
        path: '/comprador/compras/{id}/documentos/{documento}',
        summary: 'Descarga un documento de un lote que compré (también los no públicos)',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID del lote'),
            new OA\Parameter(name: 'documento', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [new OA\Response(response: 200, description: 'El archivo'), new OA\Response(response: 404, description: 'No es de un lote tuyo o no existe')]
    )]
    public function descargarDocumento(Request $request, int $id, int $documento, DocumentoExportacionController $documentos)
    {
        $comprador = $this->comprador($request);

        $doc = DocumentoExportacion::where('id', $documento)
            ->where('cosecha_id', $id)
            ->whereHas('cosecha.exportacion', fn ($q) => $q->where('comprador_id', $comprador->id))
            ->first();

        if (! $doc) {
            return response()->json(['message' => self::t('Ese documento no existe o no es de un lote que compraste.', 'That document does not exist or is not from a lot you bought.')], 404);
        }

        return $documentos->enviar($doc);
    }

    /** Lo del lote que se muestra junto a cada pedido */
    public const DATOS_DEL_LOTE = [
        'cosecha:id,parcela_id,codigo_trazabilidad,variedad_cafe,tipo_proceso,cantidad',
        'cosecha.parcela:id,municipio,provincia,departamento,altitud_msnm',
        'cosecha.inventario:id,cosecha_id,cantidad_disponible,estado',
    ];

    public static function pedidoParaMostrar(PedidoCompra $p): array
    {
        $c = $p->cosecha;
        $inventario = $c?->inventario;

        return [
            'id' => $p->id,
            'tipo' => $p->tipo ?? 'compra',
            'estado' => $p->estado,
            'cantidad_qq' => $p->cantidad_qq,
            'mensaje' => $p->mensaje,
            'respuesta' => $p->respuesta,
            'respondido_el' => $p->respondido_el?->toIso8601String(),
            'creado_el' => $p->created_at?->toIso8601String(),
            // La oferta (si la cooperativa mando precio)
            'oferta' => $p->precio !== null ? [
                'precio' => $p->precio,
                'moneda' => $p->moneda ?: 'USD',
                'unidad' => $p->unidad_precio ?: 'qq',
                'entrega' => $p->entrega,
                'lugar_entrega' => $p->lugar_entrega,
                'cantidad_qq' => $p->cantidad_oferta_qq,
                'fecha_embarque' => $p->fecha_embarque?->toDateString(),
                'valida_hasta' => $p->oferta_valida_hasta?->toDateString(),
                'vencida' => $p->estado === 'ofertado' && $p->ofertaVencida(),
            ] : null,
            'aceptado_el' => $p->aceptado_el?->toIso8601String(),
            'motivo_comprador' => $p->motivo_comprador,
            // La muestra
            'direccion_envio' => $p->direccion_envio,
            'enviada_el' => $p->enviada_el?->toIso8601String(),
            'recibida_el' => $p->recibida_el?->toIso8601String(),
            'puntaje_comprador' => $p->puntaje_comprador,
            'notas_comprador' => $p->notas_comprador,
            'lote' => $c ? [
                'codigo' => $c->codigo_trazabilidad,
                'variedad' => $c->variedad_cafe,
                'proceso' => $c->tipo_proceso,
                'municipio' => $c->parcela?->municipio,
                'provincia' => $c->parcela?->provincia,
                'departamento' => $c->parcela?->departamento,
                'altitud_msnm' => $c->parcela?->altitud_msnm,
                'disponible' => $inventario && $inventario->estado !== 'exportado' && (float) $inventario->cantidad_disponible > 0,
                'kg_disponibles' => $inventario ? (float) $inventario->cantidad_disponible : 0,
            ] : null,
        ];
    }

    private static function numero(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',');
    }
}
