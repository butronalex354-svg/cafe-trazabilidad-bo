<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Cosecha;
use App\Models\DocumentoExportacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use OpenApi\Attributes as OA;

/**
 * Documentos para que el lote salga de Bolivia: certificado fitosanitario
 * (SENASAG), certificado de origen (SENAVEX), declaracion de exportacion
 * (Aduana Nacional) u otro. Los sube el Administrador; los marcados como
 * publicos los puede descargar el comprador desde el QR.
 *
 * Los archivos se guardan en el disco "public" porque en Railway solo esa
 * carpeta es permanente (Volume), pero con un nombre al azar de 40 letras
 * que no se muestra nunca: siempre se descargan por este controlador.
 */
class DocumentoExportacionController extends Controller
{
    public const CARPETA = 'documentos_privados';

    private const ENTIDAD = [
        'fitosanitario' => 'SENASAG',
        'certificado_origen' => 'SENAVEX',
        'declaracion_aduana' => 'Aduana Nacional',
    ];

    #[OA\Get(
        path: '/administrador/lotes/{id}/documentos',
        summary: 'Documentos de exportación de un lote',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Listado de documentos')]
    )]
    public function index(int $id)
    {
        $cosecha = Cosecha::findOrFail($id);

        return response()->json($cosecha->documentos()->orderBy('id')->get());
    }

    #[OA\Post(
        path: '/administrador/lotes/{id}/documentos',
        summary: 'Sube un documento de exportación (PDF o foto, hasta 5 MB)',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(
            required: ['tipo', 'archivo'],
            properties: [
                new OA\Property(property: 'tipo', type: 'string', enum: ['fitosanitario', 'certificado_origen', 'declaracion_aduana', 'otro']),
                new OA\Property(property: 'nombre', type: 'string', nullable: true, description: 'Obligatorio si el tipo es "otro"'),
                new OA\Property(property: 'entidad', type: 'string', nullable: true, example: 'SENASAG'),
                new OA\Property(property: 'numero', type: 'string', nullable: true),
                new OA\Property(property: 'fecha_emision', type: 'string', format: 'date', nullable: true),
                new OA\Property(property: 'publico', type: 'boolean', nullable: true, description: 'El comprador lo puede descargar desde el QR'),
                new OA\Property(property: 'archivo', type: 'string', format: 'binary'),
            ]
        ))),
        responses: [new OA\Response(response: 201, description: 'Documento guardado'), new OA\Response(response: 422, description: 'Datos o archivo inválidos')]
    )]
    public function store(Request $request, int $id)
    {
        $cosecha = Cosecha::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'tipo' => 'required|in:' . implode(',', array_keys(DocumentoExportacion::TIPOS)),
            'nombre' => 'nullable|required_if:tipo,otro|string|max:120',
            'entidad' => 'nullable|string|max:120',
            'numero' => 'nullable|string|max:80',
            'fecha_emision' => 'bail|nullable|string|date_format:Y-m-d|after_or_equal:2000-01-01|before_or_equal:' . now(config('app.zona_local'))->toDateString(),
            'publico' => 'nullable|boolean',
            'archivo' => 'required|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ], [
            'tipo.required' => 'Elige qué documento es.',
            'nombre.required_if' => 'Escribe el nombre del documento.',
            'archivo.required' => 'Elige el archivo del documento.',
            'archivo.mimes' => 'El documento tiene que ser PDF, JPG o PNG.',
            'archivo.max' => 'El archivo pesa más de 5 MB.',
            'archivo.uploaded' => 'El archivo es demasiado grande para subirlo.',
            'fecha_emision.before_or_equal' => 'La fecha de emisión no puede ser futura.',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $archivo = $request->file('archivo');
        $ruta = $archivo->storeAs(self::CARPETA, Str::random(40) . '.' . $archivo->extension(), 'public');

        $documento = $cosecha->documentos()->create([
            'tipo' => $request->tipo,
            'nombre' => $request->tipo === 'otro' ? $request->nombre : null,
            'entidad' => $request->entidad ?: (self::ENTIDAD[$request->tipo] ?? null),
            'numero' => $request->numero,
            'fecha_emision' => $request->fecha_emision,
            'archivo' => $ruta,
            'nombre_archivo' => mb_substr($archivo->getClientOriginalName(), 0, 200),
            'publico' => $request->boolean('publico'),
        ]);

        $nombre = $documento->nombre ?: DocumentoExportacion::TIPOS[$documento->tipo];
        Auditoria::registrar($request->user()->id, null, 'subir_documento',
            "Subió \"{$nombre}\" al lote {$cosecha->codigo_trazabilidad}.",
            ['lote' => $cosecha->codigo_trazabilidad, 'valores' => array_values(array_filter([
                ['campo' => 'Documento', 'valor' => $nombre],
                $documento->entidad ? ['campo' => 'Entidad', 'valor' => $documento->entidad] : null,
                $documento->numero ? ['campo' => 'Número', 'valor' => $documento->numero] : null,
                ['campo' => 'Lo ve el comprador', 'valor' => $documento->publico ? 'Sí' : 'No'],
            ]))]);

        return response()->json($documento, 201);
    }

    #[OA\Delete(
        path: '/administrador/documentos/{id}',
        summary: 'Elimina un documento de exportación',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Documento eliminado')]
    )]
    public function destroy(Request $request, int $id)
    {
        $documento = DocumentoExportacion::with('cosecha:id,codigo_trazabilidad')->findOrFail($id);
        Storage::disk('public')->delete($documento->archivo);
        $documento->delete();

        $nombre = $documento->nombre ?: DocumentoExportacion::TIPOS[$documento->tipo];
        Auditoria::registrar($request->user()->id, null, 'eliminar_documento',
            "Eliminó \"{$nombre}\" del lote {$documento->cosecha?->codigo_trazabilidad}.",
            ['lote' => $documento->cosecha?->codigo_trazabilidad]);

        return response()->json(['message' => 'Documento eliminado.']);
    }

    #[OA\Get(
        path: '/administrador/documentos/{id}/archivo',
        summary: 'Descarga el archivo de un documento de exportación',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'El archivo'), new OA\Response(response: 404, description: 'No existe')]
    )]
    public function descargar(int $id)
    {
        return $this->enviar(DocumentoExportacion::findOrFail($id));
    }

    #[OA\Get(
        path: '/trazabilidad/{codigo}/documentos/{id}',
        summary: 'Descarga un documento público del lote (público, sin login)',
        tags: ['Trazabilidad pública'],
        parameters: [
            new OA\Parameter(name: 'codigo', in: 'path', required: true, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [new OA\Response(response: 200, description: 'El archivo'), new OA\Response(response: 404, description: 'No existe o no es público')]
    )]
    public function descargarPublico(string $codigo, int $id)
    {
        $documento = DocumentoExportacion::where('id', $id)
            ->where('publico', true)
            ->whereHas('cosecha', fn ($q) => $q->where('codigo_trazabilidad', $codigo))
            ->first();

        if (! $documento) {
            return response()->json(['message' => 'Ese documento no existe o no es público.'], 404);
        }

        return $this->enviar($documento);
    }

    // Tambien lo usa "Mis compras" del comprador (CompradorController)
    public function enviar(DocumentoExportacion $documento)
    {
        if (! Storage::disk('public')->exists($documento->archivo)) {
            return response()->json(['message' => 'El archivo ya no está en el servidor.'], 404);
        }

        return Storage::disk('public')->download($documento->archivo, $documento->nombre_archivo);
    }
}
