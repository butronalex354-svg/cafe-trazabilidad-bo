<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ResuelveProductorAutenticado;
use App\Http\Controllers\Controller;
use App\Models\Cosecha;
use App\Models\PedidoCompra;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use OpenApi\Attributes as OA;

class ProductorController extends Controller
{
    use ResuelveProductorAutenticado;

    /**
     * RF01: perfil del productor autenticado (datos personales).
     */
    #[OA\Get(
        path: '/productor/perfil',
        summary: 'Perfil del productor autenticado',
        tags: ['Producción'],
        security: [['sanctum' => []]],
        responses: [new OA\Response(response: 200, description: 'Datos del productor')]
    )]
    public function show(Request $request)
    {
        return response()->json($this->productorAutenticado($request));
    }

    /**
     * RF01: editar los datos personales del productor autenticado.
     */
    #[OA\Put(
        path: '/productor/perfil',
        summary: 'Edita el perfil del productor autenticado',
        tags: ['Producción'],
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['nombre_completo', 'ci', 'telefono', 'direccion'],
            properties: [
                new OA\Property(property: 'nombre_completo', type: 'string'),
                new OA\Property(property: 'ci', type: 'string'),
                new OA\Property(property: 'telefono', type: 'string'),
                new OA\Property(property: 'whatsapp', type: 'string', nullable: true),
                new OA\Property(property: 'direccion', type: 'string'),
            ]
        )),
        responses: [new OA\Response(response: 200, description: 'Perfil actualizado'), new OA\Response(response: 422, description: 'Datos inválidos')]
    )]
    public function update(Request $request)
    {
        $productor = $this->productorAutenticado($request);

        $validator = Validator::make($request->all(), [
            'nombre_completo' => 'required|string|max:150',
            'ci' => 'required|string|max:20',
            'telefono' => 'required|string|max:20',
            'whatsapp' => 'nullable|string|max:20',
            'direccion' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $productor->update([
            'nombre_completo' => $request->nombre_completo,
            'ci' => $request->ci,
            'telefono' => $request->telefono,
            'whatsapp' => $request->whatsapp ?: $request->telefono,
            'direccion' => $request->direccion,
        ]);

        return response()->json($productor->fresh());
    }

    /**
     * El interes de los compradores por el cafe del productor: cuantos lo
     * pidieron, cuantas muestras, de que paises, a donde se fue y como le
     * llego al comprador (su puntaje y lo que dijo). Sin el nombre ni el
     * contacto del comprador: eso es de la cooperativa.
     */
    #[OA\Get(
        path: '/productor/compradores',
        summary: 'Compradores interesados en mis lotes y cómo les llegó el café (sin sus datos privados)',
        tags: ['Producción'],
        security: [['sanctum' => []]],
        responses: [new OA\Response(response: 200, description: 'Un resumen por lote')]
    )]
    public function interesCompradores(Request $request)
    {
        $productor = $this->productorAutenticado($request);

        $lotes = Cosecha::whereHas('parcela', fn ($q) => $q->where('productor_id', $productor->id))
            ->where(fn ($q) => $q->whereHas('pedidos')->orWhereHas('exportacion'))
            ->with([
                'parcela:id,nombre_parcela', 'exportacion', 'pedidos.comprador:id,pais',
                'fotosEntrega' => fn ($q) => $q->where('subida_por', 'comprador')->orderBy('id'),
            ])
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(function (Cosecha $c) {
                $compras = $c->pedidos->where('tipo', '!=', 'muestra');
                $muestras = $c->pedidos->where('tipo', 'muestra');
                $x = $c->exportacion;

                return [
                    'id' => $c->id,
                    'codigo' => $c->codigo_trazabilidad,
                    'variedad' => $c->variedad_cafe,
                    'parcela' => $c->parcela?->nombre_parcela,
                    'pedidos' => $compras->count(),
                    'pedidos_abiertos' => $compras->whereIn('estado', PedidoCompra::ABIERTOS)->count(),
                    'muestras' => $muestras->count(),
                    // lo que los compradores le pusieron a la muestra
                    'puntajes_muestras' => $muestras->pluck('puntaje_comprador')->filter(fn ($v) => $v !== null)->values(),
                    'paises' => $c->pedidos->pluck('comprador.pais')->filter()->unique()->values(),
                    'exportado' => $x ? [
                        'pais' => $x->pais_destino,
                        'ciudad' => $x->ciudad_destino,
                        'recibido_el' => $x->recibido_el?->toIso8601String(),
                        'llegada' => $x->llegada,
                        'puntaje_comprador' => $x->puntaje_comprador,
                        'comentario' => $x->comentario_comprador,
                        // las fotos que subio el comprador al recibirlo
                        'fotos' => $c->fotosEntrega->map(fn ($f) => $f->only(['id', 'subida_por', 'created_at']))->values(),
                    ] : null,
                ];
            });

        return response()->json($lotes);
    }
}
