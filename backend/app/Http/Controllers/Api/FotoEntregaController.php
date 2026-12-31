<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cosecha;
use App\Models\FotoEntrega;
use App\Services\Entrega\FotosDeEntrega;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Fotos de la entrega segun quien esta conectado:
 * - Comprador: sube, ve y borra las suyas; ve las de la cooperativa y el chofer.
 * - Administrador: ve todas y sube las suyas; borra las suyas y las del
 *   chofer, pero no las del comprador (son su prueba de como le llego).
 * - Productor: ve las del comprador en sus lotes.
 * Las del chofer entran por SeguimientoController (con su enlace).
 */
class FotoEntregaController extends Controller
{
    public function __construct(private FotosDeEntrega $fotos)
    {
    }

    #[OA\Post(
        path: '/comprador/compras/{id}/fotos',
        summary: 'Sube una foto de cómo llegó el café (después de "Ya me llegó")',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(
            required: ['foto'],
            properties: [new OA\Property(property: 'foto', type: 'string', format: 'binary')]
        ))),
        responses: [new OA\Response(response: 201, description: 'Foto guardada'), new OA\Response(response: 404, description: 'No es una compra suya'), new OA\Response(response: 422, description: 'No es una foto, pesa mucho o ya hay 4')]
    )]
    public function subirComprador(Request $request, int $id)
    {
        $en = $request->header('X-Idioma') === 'en';
        $cosecha = $this->compras($request)->find($id);
        if (! $cosecha) {
            return response()->json(['message' => $en ? 'That lot is not one of your purchases.' : 'Ese lote no es una compra tuya.'], 404);
        }
        if (! $cosecha->exportacion->recibido_el) {
            return response()->json(['message' => $en ? 'First tell us that it arrived.' : 'Primero dinos que ya te llegó.'], 422);
        }

        return $this->fotos->guardar($request, $cosecha, 'comprador');
    }

    public function verComprador(Request $request, int $id)
    {
        return $this->fotos->mostrar(FotoEntrega::whereIn('cosecha_id', $this->compras($request)->select('id'))->find($id));
    }

    public function borrarComprador(Request $request, int $id)
    {
        return $this->fotos->borrar($request, FotoEntrega::where('subida_por', 'comprador')
            ->whereIn('cosecha_id', $this->compras($request)->select('id'))->find($id));
    }

    #[OA\Post(
        path: '/administrador/lotes/{id}/fotos-entrega',
        summary: 'Sube una foto de la entrega (por ejemplo, la que mandó el transportista)',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(
            required: ['foto'],
            properties: [new OA\Property(property: 'foto', type: 'string', format: 'binary')]
        ))),
        responses: [new OA\Response(response: 201, description: 'Foto guardada'), new OA\Response(response: 422, description: 'El lote no fue exportado, o la foto no sirve')]
    )]
    public function subirAdministrador(Request $request, int $id)
    {
        $cosecha = Cosecha::with('exportacion')->findOrFail($id);
        if (! $cosecha->exportacion) {
            return response()->json(['message' => 'Este lote todavía no fue exportado.'], 422);
        }

        return $this->fotos->guardar($request, $cosecha, 'cooperativa');
    }

    public function verAdministrador(int $id)
    {
        return $this->fotos->mostrar(FotoEntrega::find($id));
    }

    public function borrarAdministrador(Request $request, int $id)
    {
        return $this->fotos->borrar($request, FotoEntrega::where('subida_por', '!=', 'comprador')->find($id));
    }

    public function verProductor(Request $request, int $id)
    {
        return $this->fotos->mostrar(FotoEntrega::where('subida_por', 'comprador')
            ->whereHas('cosecha.parcela.productor', fn ($q) => $q->where('usuario_id', $request->user()->id))
            ->find($id));
    }

    /** Los lotes que se le vendieron a quien esta conectado */
    private function compras(Request $request)
    {
        $comprador = $request->user()->comprador?->id ?? 0;

        return Cosecha::whereHas('exportacion', fn ($q) => $q->where('comprador_id', $comprador));
    }
}
