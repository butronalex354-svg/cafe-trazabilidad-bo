<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\CuidaLotes;
use App\Http\Controllers\Api\Concerns\ResuelveProductorAutenticado;
use App\Http\Controllers\Api\Concerns\ValidaFechas;
use App\Http\Controllers\Controller;
use App\Models\Cosecha;
use App\Models\EtapaProcesamiento;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use OpenApi\Attributes as OA;

class EtapaProcesamientoController extends Controller
{
    use CuidaLotes, ResuelveProductorAutenticado, ValidaFechas;

    private function reglasValidacion(): array
    {
        return [
            'cosecha_id' => 'required|integer',
            'etapa' => 'required|in:' . implode(',', EtapaProcesamiento::ORDEN_ETAPAS),
            'fecha' => $this->reglaFechaPasada(),
            // RF11: cuanto duro la etapa, en horas (ej. 24; el secado puede ser 240)
            'duracion_horas' => 'nullable|numeric|min:0.5|max:2000',
            'responsable' => 'required|string|max:150',
            'observaciones' => 'nullable|string|max:1000',
        ];
    }

    /**
     * RF12: linea de tiempo de las etapas de un lote, en orden cronologico
     * de proceso (no necesariamente el orden en que se registraron).
     * Filtro obligatorio en la practica por lote: ?cosecha_id=5
     */
    #[OA\Get(
        path: '/etapas-procesamiento',
        summary: 'Línea de tiempo de etapas de procesamiento de un lote',
        tags: ['Procesamiento'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'cosecha_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Etapas en orden cronológico de proceso')]
    )]
    public function index(Request $request)
    {
        $productor = $this->productorAutenticado($request);

        $etapas = EtapaProcesamiento::whereHas('cosecha.parcela', function ($q) use ($productor) {
            $q->where('productor_id', $productor->id);
        })
            ->when($request->filled('cosecha_id'), function ($q) use ($request) {
                $q->where('cosecha_id', $request->integer('cosecha_id'));
            })
            ->with('cosecha:id,parcela_id,codigo_trazabilidad,variedad_cafe')
            ->get()
            ->sortBy(function ($etapa) {
                return array_search($etapa->etapa, EtapaProcesamiento::ORDEN_ETAPAS);
            })
            ->values();

        return response()->json($etapas);
    }

    /**
     * RF11: registra una etapa de procesamiento (despulpado, fermentacion,
     * lavado, secado, tostado, envasado o embalaje) para un lote propio.
     */
    #[OA\Post(
        path: '/etapas-procesamiento',
        summary: 'Registra una etapa de procesamiento para un lote propio',
        description: 'Etapas: despulpado, fermentación, lavado, secado, tostado, envasado, embalaje.',
        tags: ['Procesamiento'],
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['cosecha_id', 'etapa', 'fecha', 'responsable'],
            properties: [
                new OA\Property(property: 'cosecha_id', type: 'integer'),
                new OA\Property(property: 'etapa', type: 'string'),
                new OA\Property(property: 'fecha', type: 'string', format: 'date'),
                new OA\Property(property: 'duracion_horas', type: 'number', nullable: true, description: 'Cuánto duró la etapa, en horas'),
                new OA\Property(property: 'responsable', type: 'string'),
                new OA\Property(property: 'observaciones', type: 'string', nullable: true),
            ]
        )),
        responses: [new OA\Response(response: 201, description: 'Etapa registrada'), new OA\Response(response: 422, description: 'Datos inválidos o lote ajeno')]
    )]
    public function store(Request $request)
    {
        $productor = $this->productorAutenticado($request);

        $validator = Validator::make($request->all(), $this->reglasValidacion(), $this->mensajesFecha());

        if ($validator->fails()) {
            return $this->respuestaInvalida($validator);
        }

        $cosecha = $this->cosechaPropia($productor->id, $request->integer('cosecha_id'));

        if (! $cosecha) {
            return response()->json(['message' => 'El lote indicado no existe o no te pertenece.'], 422);
        }

        // A un lote verificado se le pueden agregar etapas (trillado, envasado...), no cambiar las revisadas
        if ($error = $this->errorSiYaSeExporto($cosecha)) {
            return $error;
        }

        if ($error = $this->errorAntesDeCosecha($request->fecha, $cosecha)) {
            return $error;
        }

        return $this->deAUnoPorLote($cosecha->id, function () use ($request, $cosecha) {
            if (EtapaProcesamiento::where('cosecha_id', $cosecha->id)->where('etapa', $request->etapa)->exists()) {
                return response()->json(['message' => 'Esa etapa ya está registrada en este lote.'], 422);
            }

            return response()->json(EtapaProcesamiento::create($request->only([
                'cosecha_id', 'etapa', 'fecha', 'duracion_horas', 'responsable', 'observaciones',
            ])), 201);
        });
    }

    /**
     * Editar una etapa propia.
     */
    #[OA\Put(
        path: '/etapas-procesamiento/{id}',
        summary: 'Edita una etapa de procesamiento propia',
        tags: ['Procesamiento'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Etapa actualizada'), new OA\Response(response: 404, description: 'No encontrada o no es propia')]
    )]
    public function update(Request $request, int $id)
    {
        $productor = $this->productorAutenticado($request);

        $etapa = $this->etapaPropia($productor->id, $id);

        if (! $etapa) {
            return response()->json(['message' => 'Etapa no encontrada.'], 404);
        }

        $validator = Validator::make($request->all(), $this->reglasValidacion(), $this->mensajesFecha());

        if ($validator->fails()) {
            return $this->respuestaInvalida($validator);
        }

        // Tambien al editar: el lote tiene que ser propio (antes se podia
        // mover la etapa a un lote ajeno cambiando cosecha_id).
        $cosecha = $this->cosechaPropia($productor->id, $request->integer('cosecha_id'));

        if (! $cosecha) {
            return response()->json(['message' => 'El lote indicado no existe o no te pertenece.'], 422);
        }

        if ($error = $this->errorSiYaSeVerifico($etapa->cosecha) ?? $this->errorSiYaSeVerifico($cosecha, 'cambiar')) {
            return $error;
        }

        if ($error = $this->errorAntesDeCosecha($request->fecha, $cosecha)) {
            return $error;
        }

        if (EtapaProcesamiento::where('cosecha_id', $cosecha->id)->where('etapa', $request->etapa)->whereKeyNot($etapa->id)->exists()) {
            return response()->json(['message' => 'Esa etapa ya está registrada en este lote.'], 422);
        }

        $etapa->update($request->only([
            'cosecha_id', 'etapa', 'fecha', 'duracion_horas', 'responsable', 'observaciones',
        ]));

        return response()->json($etapa);
    }

    /**
     * Eliminar una etapa propia.
     */
    #[OA\Delete(
        path: '/etapas-procesamiento/{id}',
        summary: 'Elimina una etapa de procesamiento propia',
        tags: ['Procesamiento'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Etapa eliminada'), new OA\Response(response: 404, description: 'No encontrada o no es propia')]
    )]
    public function destroy(Request $request, int $id)
    {
        $productor = $this->productorAutenticado($request);

        $etapa = $this->etapaPropia($productor->id, $id);

        if (! $etapa) {
            return response()->json(['message' => 'Etapa no encontrada.'], 404);
        }

        if ($error = $this->errorSiYaSeVerifico($etapa->cosecha)) {
            return $error;
        }

        $etapa->delete();

        return response()->json(['message' => 'Etapa eliminada.']);
    }

    private function cosechaPropia(int $productorId, int $cosechaId)
    {
        return Cosecha::whereHas('parcela', function ($q) use ($productorId) {
            $q->where('productor_id', $productorId);
        })
            ->find($cosechaId);
    }

    private function etapaPropia(int $productorId, int $id)
    {
        return EtapaProcesamiento::whereHas('cosecha.parcela', function ($q) use ($productorId) {
            $q->where('productor_id', $productorId);
        })
            ->find($id);
    }
}
