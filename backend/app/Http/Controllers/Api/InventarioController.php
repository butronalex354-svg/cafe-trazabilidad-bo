<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ResuelveProductorAutenticado;
use App\Http\Controllers\Controller;
use App\Models\Alerta;
use App\Models\Inventario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use OpenApi\Attributes as OA;

class InventarioController extends Controller
{
    use ResuelveProductorAutenticado;

    /**
     * RF13: vista de inventario por lote y por estado del productor autenticado.
     * Filtros opcionales: ?parcela_id=3, ?estado=en_proceso
     */
    #[OA\Get(
        path: '/inventario',
        summary: 'Inventario por lote y estado del productor autenticado',
        tags: ['Inventario'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(name: 'parcela_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'estado', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['en_proceso', 'terminado', 'exportado'])),
        ],
        responses: [new OA\Response(response: 200, description: 'Listado de inventario')]
    )]
    public function index(Request $request)
    {
        $productor = $this->productorAutenticado($request);

        $inventario = Inventario::whereHas('cosecha.parcela', function ($q) use ($productor) {
            $q->where('productor_id', $productor->id);
        })
            ->when($request->filled('parcela_id'), function ($q) use ($request) {
                $q->whereHas('cosecha', function ($q2) use ($request) {
                    $q2->where('parcela_id', $request->integer('parcela_id'));
                });
            })
            ->when($request->filled('estado'), function ($q) use ($request) {
                $q->where('estado', $request->input('estado'));
            })
            ->with('cosecha:id,parcela_id,codigo_trazabilidad,variedad_cafe,cantidad', 'cosecha.parcela:id,nombre_parcela')
            ->orderByDesc('fecha_actualizacion')
            ->orderByDesc('id')
            ->get();

        return response()->json($inventario);
    }

    /**
     * RF13: cambia el estado de un lote en el inventario (en_proceso -> terminado).
     * El paso a "exportado" ya NO se hace aqui: es una accion exclusiva del
     * Administrador (RF23), despues de que el Verificador aprobo el lote,
     * para que el propio productor no pueda autoexportarse sin control.
     */
    #[OA\Put(
        path: '/inventario/{id}',
        summary: 'Cambia el estado de un lote en inventario (en_proceso -> terminado)',
        description: 'El paso a "exportado" es exclusivo del Administrador (RF23), después de la verificación.',
        tags: ['Inventario'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['estado'],
            properties: [new OA\Property(property: 'estado', type: 'string', enum: ['en_proceso', 'terminado'])]
        )),
        responses: [
            new OA\Response(response: 200, description: 'Inventario actualizado'),
            new OA\Response(response: 404, description: 'No encontrado'),
            new OA\Response(response: 422, description: 'El lote ya fue exportado'),
        ]
    )]
    public function update(Request $request, int $id)
    {
        $productor = $this->productorAutenticado($request);

        $inventario = Inventario::whereHas('cosecha.parcela', function ($q) use ($productor) {
            $q->where('productor_id', $productor->id);
        })
            ->find($id);

        if (! $inventario) {
            return response()->json(['message' => 'Registro de inventario no encontrado.'], 404);
        }

        if ($inventario->estado === 'exportado') {
            return response()->json(['message' => 'Este lote ya fue exportado y no se puede modificar.'], 422);
        }

        $validator = Validator::make($request->all(), [
            'estado' => 'required|in:en_proceso,terminado',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        // $request->string() devuelve un objeto Stringable, no un string plano,
        // asi que la comparacion "===" de abajo nunca daba true — se usa
        // input() para tener un string real.
        $nuevoEstado = $request->input('estado');

        // Solo cambia el estado: lo que ya salio del almacen no vuelve a aparecer.
        $inventario->update([
            'estado' => $nuevoEstado,
            'fecha_actualizacion' => now(config('app.zona_local'))->toDateString(),
        ]);

        return response()->json($inventario->fresh('cosecha.parcela'));
    }

    /**
     * Define el stock minimo y maximo de un lote (Marco Teorico - Gestion de
     * Inventarios). El minimo es lo que dispara la alerta de desabastecimiento.
     */
    #[OA\Put(
        path: '/inventario/{id}/limites',
        summary: 'Define el stock mínimo y máximo de un lote',
        description: 'El mínimo dispara una alerta automática de desabastecimiento.',
        tags: ['Inventario'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Límites actualizados'), new OA\Response(response: 404, description: 'No encontrado')]
    )]
    public function definirLimites(Request $request, int $id)
    {
        $productor = $this->productorAutenticado($request);

        $inventario = Inventario::whereHas('cosecha.parcela', function ($q) use ($productor) {
            $q->where('productor_id', $productor->id);
        })
            ->find($id);

        if (! $inventario) {
            return response()->json(['message' => 'Registro de inventario no encontrado.'], 404);
        }

        $validator = Validator::make($request->all(), [
            'stock_minimo' => 'nullable|numeric|min:0|max:1000000',
            'stock_maximo' => ['nullable', 'numeric', 'min:0', 'max:1000000', ...($request->filled('stock_minimo') ? ['gte:stock_minimo'] : [])],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $inventario->update([
            'stock_minimo' => $request->input('stock_minimo'),
            'stock_maximo' => $request->input('stock_maximo'),
        ]);

        $this->verificarDesabastecimiento($inventario);

        return response()->json($inventario->fresh('cosecha.parcela'));
    }

    /**
     * Registra una salida de almacen (venta, entrega, merma) descontando la
     * cantidad disponible del lote. Si el resultado cae por debajo del stock
     * minimo definido, genera una alerta automatica de desabastecimiento.
     */
    #[OA\Post(
        path: '/inventario/{id}/salida',
        summary: 'Registra una salida de almacén (venta, entrega, merma)',
        description: 'Descuenta la cantidad disponible. Si cae por debajo del mínimo, genera una alerta de desabastecimiento.',
        tags: ['Inventario'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['cantidad'],
            properties: [new OA\Property(property: 'cantidad', type: 'number', description: 'Kilogramos')]
        )),
        responses: [
            new OA\Response(response: 200, description: 'Salida registrada'),
            new OA\Response(response: 404, description: 'No encontrado'),
            new OA\Response(response: 422, description: 'Cantidad mayor al disponible, o lote ya exportado'),
        ]
    )]
    public function registrarSalida(Request $request, int $id)
    {
        $productor = $this->productorAutenticado($request);

        $inventario = Inventario::whereHas('cosecha.parcela', function ($q) use ($productor) {
            $q->where('productor_id', $productor->id);
        })
            ->find($id);

        if (! $inventario) {
            return response()->json(['message' => 'Registro de inventario no encontrado.'], 404);
        }

        if ($inventario->estado === 'exportado') {
            return response()->json(['message' => 'Este lote ya fue exportado y no se puede modificar.'], 422);
        }

        $validator = Validator::make($request->all(), [
            'cantidad' => 'required|numeric|min:0.01|max:1000000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        // Con candado: dos salidas al mismo tiempo no pueden sacar el mismo cafe.
        $cantidadSalida = (float) $request->input('cantidad');
        $inventario = DB::transaction(function () use ($inventario, $cantidadSalida) {
            $actual = Inventario::whereKey($inventario->id)->lockForUpdate()->first();
            if (! $actual || $actual->estado === 'exportado' || $cantidadSalida > (float) $actual->cantidad_disponible) {
                return null;
            }
            $actual->update([
                'cantidad_disponible' => round((float) $actual->cantidad_disponible - $cantidadSalida, 2),
                'fecha_actualizacion' => now(config('app.zona_local'))->toDateString(),
            ]);

            return $actual;
        });

        if (! $inventario) {
            return response()->json(['message' => 'No puedes sacar más café del que tienes disponible.'], 422);
        }

        $this->verificarDesabastecimiento($inventario);

        return response()->json($inventario->fresh('cosecha.parcela'));
    }

    /**
     * Si el stock disponible quedo por debajo del minimo definido, crea una
     * alerta de tipo "stock" (si no hay ya una sin resolver para este lote).
     */
    private function verificarDesabastecimiento(Inventario $inventario): void
    {
        if ($inventario->stock_minimo === null) {
            return;
        }

        if ($inventario->cantidad_disponible >= $inventario->stock_minimo) {
            return;
        }

        $yaExiste = Alerta::where('inventario_id', $inventario->id)
            ->where('tipo', 'stock')
            ->where('resuelta', false)
            ->exists();

        if ($yaExiste) {
            return;
        }

        $cosecha = $inventario->cosecha()->with('parcela')->first();

        Alerta::create([
            'tipo' => 'stock',
            'inventario_id' => $inventario->id,
            'productor_id' => $cosecha->parcela->productor_id,
            'mensaje' => "El lote {$cosecha->codigo_trazabilidad} quedó con {$inventario->cantidad_disponible} kg disponibles, por debajo del stock mínimo definido ({$inventario->stock_minimo} kg).",
            'fecha' => now(config('app.zona_local'))->toDateString(),
            'leida' => false,
            'resuelta' => false,
        ]);
    }
}
