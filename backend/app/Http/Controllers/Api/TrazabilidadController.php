<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cosecha;
use App\Models\Reclamo;
use App\Services\Viaje\UbicacionPublica;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use OpenApi\Attributes as OA;

class TrazabilidadController extends Controller
{
    /**
     * RF19-20: pagina publica (sin login) que cualquiera puede ver al
     * escanear el QR de un lote. Muestra origen, procesamiento, calidad y
     * el contacto de WhatsApp del productor.
     */
    #[OA\Get(
        path: '/trazabilidad/{codigo}',
        summary: 'Historial completo de un lote (público, sin login)',
        description: 'A esta URL apunta el QR impreso/adjunto a cada lote exportado.',
        tags: ['Trazabilidad pública'],
        parameters: [new OA\Parameter(name: 'codigo', in: 'path', required: true, schema: new OA\Schema(type: 'string'), example: 'LOTE-20261022-AB12')],
        responses: [
            new OA\Response(response: 200, description: 'Origen, procesamiento, calidad, verificación e inventario del lote'),
            new OA\Response(response: 404, description: 'No existe un lote con ese código'),
        ]
    )]
    public function porCodigo(string $codigo, UbicacionPublica $publica)
    {
        $cosecha = Cosecha::with([
            'parcela.productor.certificaciones',
            'etapasProcesamiento',
            'controlesCalidad',
            'verificacion',
            'inventario',
            'exportacion',
            'envios' => fn ($q) => $q->orderBy('fecha')->orderBy('id'),
            'documentos' => fn ($q) => $q->orderBy('id'),
        ])
            ->where('codigo_trazabilidad', $codigo)
            ->first();

        if (! $cosecha) {
            return response()->json(['message' => 'No se encontró ningún lote con ese código.'], 404);
        }

        // La pagina es publica: el destino y la ruta se muestran, pero no el
        // nombre de la empresa que compra (dato comercial del exportador).
        $cosecha->exportacion?->makeHidden(\App\Models\Exportacion::PRIVADOS);
        // Mientras viaja, por donde va solo se dice con la ciudad mas cercana
        $publica->esconderUltimaEtapa($cosecha);
        // El precio al productor solo si el Administrador eligio mostrarlo
        if ($cosecha->exportacion && ! $cosecha->exportacion->mostrar_precio) {
            $cosecha->exportacion->makeHidden(['precio_productor_bs']);
        }
        // Del productor solo se muestra lo necesario para contactarlo (no su CI ni su direccion)
        $cosecha->parcela?->productor?->makeHidden(['ci', 'direccion', 'telefono', 'usuario_id']);

        // Lo que el verificador le escribio al productor y los limites de su
        // almacen son de ellos, no de quien lee el QR.
        $cosecha->verificacion?->makeHidden(['observaciones', 'verificador_id']);
        $cosecha->inventario?->makeHidden(['stock_minimo', 'stock_maximo']);
        $cosecha->parcela?->makeHidden(['verificador_id', 'deforestacion_revisada_por']);

        return response()->json($cosecha);
    }

    /**
     * RF22: el comprador registra un reclamo sobre el lote indicando su
     * codigo de trazabilidad. No requiere cuenta.
     */
    #[OA\Post(
        path: '/trazabilidad/{codigo}/reclamos',
        summary: 'Registra un reclamo sobre un lote (público, sin login)',
        tags: ['Trazabilidad pública'],
        parameters: [new OA\Parameter(name: 'codigo', in: 'path', required: true, schema: new OA\Schema(type: 'string'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['mensaje'],
            properties: [
                new OA\Property(property: 'nombre_comprador', type: 'string', nullable: true),
                new OA\Property(property: 'contacto_comprador', type: 'string', nullable: true),
                new OA\Property(property: 'mensaje', type: 'string', example: 'El lote llegó con menos peso del indicado.'),
            ]
        )),
        responses: [
            new OA\Response(response: 201, description: 'Reclamo registrado'),
            new OA\Response(response: 404, description: 'No existe un lote con ese código'),
            new OA\Response(response: 422, description: 'Datos inválidos'),
        ]
    )]
    public function registrarReclamo(Request $request, string $codigo)
    {
        $cosecha = Cosecha::where('codigo_trazabilidad', $codigo)->first();

        if (! $cosecha) {
            return response()->json(['message' => 'No se encontró ningún lote con ese código.'], 404);
        }

        $validator = Validator::make($request->all(), [
            'nombre_comprador' => 'nullable|string|max:150',
            'contacto_comprador' => 'nullable|string|max:150',
            'mensaje' => 'required|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $reclamo = Reclamo::create([
            'cosecha_id' => $cosecha->id,
            'nombre_comprador' => $request->nombre_comprador,
            'contacto_comprador' => $request->contacto_comprador,
            'mensaje' => $request->mensaje,
            'estado' => 'pendiente',
            'created_at' => now(),
        ]);

        return response()->json(['message' => 'Reclamo registrado. El administrador lo revisará pronto.', 'reclamo' => $reclamo], 201);
    }
}
