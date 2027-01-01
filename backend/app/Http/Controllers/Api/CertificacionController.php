<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ResuelveProductorAutenticado;
use App\Http\Controllers\Controller;
use App\Models\Certificacion;
use App\Models\Cosecha;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use OpenApi\Attributes as OA;

/**
 * Certificaciones del productor: organico, comercio justo, Rainforest u
 * otra. El comprador las ve en la pagina del QR (vigentes o vencidas) y
 * puede descargar el certificado si se adjunto.
 */
class CertificacionController extends Controller
{
    use ResuelveProductorAutenticado;

    private const CARPETA = 'certificaciones';

    #[OA\Get(
        path: '/productor/certificaciones',
        summary: 'Certificaciones del productor autenticado',
        tags: ['Producción'],
        security: [['sanctum' => []]],
        responses: [new OA\Response(response: 200, description: 'Listado')]
    )]
    public function index(Request $request)
    {
        $productor = $this->productorAutenticado($request);

        return response()->json($productor->certificaciones()->orderBy('tipo')->orderByDesc('vence_el')->get());
    }

    #[OA\Post(
        path: '/productor/certificaciones',
        summary: 'Registra una certificación (con el certificado opcional, PDF o foto hasta 5 MB)',
        tags: ['Producción'],
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(
            required: ['tipo', 'entidad'],
            properties: [
                new OA\Property(property: 'tipo', type: 'string', enum: ['organico', 'comercio_justo', 'rainforest', 'otra']),
                new OA\Property(property: 'nombre', type: 'string', nullable: true, description: 'Obligatorio si el tipo es "otra"'),
                new OA\Property(property: 'entidad', type: 'string', example: 'BOLICERT'),
                new OA\Property(property: 'codigo', type: 'string', nullable: true),
                new OA\Property(property: 'vence_el', type: 'string', format: 'date', nullable: true),
                new OA\Property(property: 'archivo', type: 'string', format: 'binary', nullable: true),
            ]
        ))),
        responses: [new OA\Response(response: 201, description: 'Certificación registrada'), new OA\Response(response: 422, description: 'Datos inválidos')]
    )]
    public function store(Request $request)
    {
        $productor = $this->productorAutenticado($request);

        $validator = Validator::make($request->all(), [
            'tipo' => 'required|in:' . implode(',', array_keys(Certificacion::TIPOS)),
            'nombre' => 'nullable|required_if:tipo,otra|string|max:120',
            'entidad' => 'required|string|max:120',
            'codigo' => 'nullable|string|max:80',
            'vence_el' => 'bail|nullable|string|date_format:Y-m-d|after_or_equal:2000-01-01|before_or_equal:2100-01-01',
            'archivo' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ], [
            'tipo.required' => 'Elige la certificación.',
            'nombre.required_if' => 'Escribe el nombre de la certificación.',
            'entidad.required' => 'Escribe qué entidad la otorgó (por ejemplo BOLICERT).',
            'archivo.mimes' => 'El certificado tiene que ser PDF, JPG o PNG.',
            'archivo.max' => 'El archivo pesa más de 5 MB.',
            'archivo.uploaded' => 'El archivo es demasiado grande para subirlo.',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $ruta = null;
        $nombreArchivo = null;
        if ($request->hasFile('archivo')) {
            $archivo = $request->file('archivo');
            $ruta = $archivo->storeAs(self::CARPETA, Str::random(40) . '.' . $archivo->extension(), 'public');
            $nombreArchivo = mb_substr($archivo->getClientOriginalName(), 0, 200);
        }

        $certificacion = $productor->certificaciones()->create([
            'tipo' => $request->tipo,
            'nombre' => $request->tipo === 'otra' ? $request->nombre : null,
            'entidad' => $request->entidad,
            'codigo' => $request->codigo,
            'vence_el' => $request->vence_el,
            'archivo' => $ruta,
            'nombre_archivo' => $nombreArchivo,
        ]);

        return response()->json($certificacion, 201);
    }

    #[OA\Delete(
        path: '/productor/certificaciones/{id}',
        summary: 'Elimina una certificación propia',
        tags: ['Producción'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Eliminada'), new OA\Response(response: 404, description: 'No existe o no es propia')]
    )]
    public function destroy(Request $request, int $id)
    {
        $productor = $this->productorAutenticado($request);
        $certificacion = $productor->certificaciones()->find($id);

        if (! $certificacion) {
            return response()->json(['message' => 'Certificación no encontrada.'], 404);
        }

        if ($certificacion->archivo) {
            Storage::disk('public')->delete($certificacion->archivo);
        }
        $certificacion->delete();

        return response()->json(['message' => 'Certificación eliminada.']);
    }

    #[OA\Get(
        path: '/productor/certificaciones/{id}/archivo',
        summary: 'Descarga el certificado adjunto',
        tags: ['Producción'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'El archivo'), new OA\Response(response: 404, description: 'No existe')]
    )]
    public function descargar(Request $request, int $id)
    {
        $productor = $this->productorAutenticado($request);

        return $this->enviar($productor->certificaciones()->find($id));
    }

    #[OA\Get(
        path: '/trazabilidad/{codigo}/certificaciones/{id}',
        summary: 'Descarga el certificado del productor de un lote (público, sin login)',
        tags: ['Trazabilidad pública'],
        parameters: [
            new OA\Parameter(name: 'codigo', in: 'path', required: true, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [new OA\Response(response: 200, description: 'El archivo'), new OA\Response(response: 404, description: 'No existe')]
    )]
    public function descargarPublico(string $codigo, int $id)
    {
        $cosecha = Cosecha::with('parcela:id,productor_id')->where('codigo_trazabilidad', $codigo)->first();
        $certificacion = $cosecha?->parcela
            ? Certificacion::where('id', $id)->where('productor_id', $cosecha->parcela->productor_id)->first()
            : null;

        return $this->enviar($certificacion);
    }

    private function enviar(?Certificacion $certificacion)
    {
        if (! $certificacion || ! $certificacion->archivo || ! Storage::disk('public')->exists($certificacion->archivo)) {
            return response()->json(['message' => 'Ese certificado no tiene archivo.'], 404);
        }

        return Storage::disk('public')->download($certificacion->archivo, $certificacion->nombre_archivo ?: 'certificado');
    }
}
