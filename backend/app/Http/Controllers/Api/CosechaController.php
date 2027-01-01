<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\CuidaLotes;
use App\Http\Controllers\Api\Concerns\ResuelveProductorAutenticado;
use App\Http\Controllers\Api\Concerns\ValidaFechas;
use App\Http\Controllers\Controller;
use App\Models\Cosecha;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use OpenApi\Attributes as OA;

class CosechaController extends Controller
{
    use CuidaLotes, ResuelveProductorAutenticado, ValidaFechas;

    /** 500 toneladas: mas que eso es un error al escribir (y no entra en la base). */
    private const MAXIMO_KG = 500000;

    /**
     * RF03: listar las cosechas (lotes) del productor autenticado.
     * Filtro opcional por parcela: ?parcela_id=3
     */
    #[OA\Get(
        path: '/cosechas',
        summary: 'Lista las cosechas (lotes) del productor autenticado',
        tags: ['Producción'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'parcela_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Listado de lotes propios')]
    )]
    public function index(Request $request)
    {
        $productor = $this->productorAutenticado($request);

        $cosechas = Cosecha::whereHas('parcela', function ($q) use ($productor) {
            $q->where('productor_id', $productor->id);
        })
            ->when($request->filled('parcela_id'), function ($q) use ($request) {
                $q->where('parcela_id', $request->integer('parcela_id'));
            })
            ->with(['parcela:id,nombre_parcela', 'verificacion'])
            ->orderByDesc('id')
            ->get();

        return response()->json($cosechas);
    }

    /**
     * RF03: registrar una cosecha (fecha, cantidad, variedad, parcela de origen).
     * El codigo de trazabilidad unico del lote se genera automaticamente.
     */
    #[OA\Post(
        path: '/cosechas',
        summary: 'Registra una cosecha (lote) nueva',
        description: 'Genera automáticamente el código de trazabilidad único (LOTE-YYYYMMDD-XXXX) y crea el registro de inventario inicial.',
        tags: ['Producción'],
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['parcela_id', 'fecha', 'cantidad', 'variedad_cafe'],
            properties: [
                new OA\Property(property: 'parcela_id', type: 'integer'),
                new OA\Property(property: 'fecha', type: 'string', format: 'date', example: '2026-10-29'),
                new OA\Property(property: 'cantidad', type: 'number', description: 'Kilogramos'),
                new OA\Property(property: 'variedad_cafe', type: 'string', example: 'Caturra'),
            ]
        )),
        responses: [new OA\Response(response: 201, description: 'Lote creado'), new OA\Response(response: 422, description: 'Datos inválidos o parcela ajena')]
    )]
    public function store(Request $request)
    {
        $productor = $this->productorAutenticado($request);

        $validator = Validator::make($request->all(), [
            'parcela_id' => 'required|integer',
            // Fecha exacta AAAA-MM-DD y nunca futura (ver ValidaFechas).
            'fecha' => $this->reglaFechaPasada(),
            'cantidad' => 'required|numeric|min:0.01|max:' . self::MAXIMO_KG,
            'variedad_cafe' => 'required|string|max:100',
        ], $this->mensajesFecha());

        if ($validator->fails()) {
            return $this->respuestaInvalida($validator);
        }

        $parcela = $productor->parcelas()->find($request->parcela_id);

        if (! $parcela) {
            return response()->json([
                'message' => 'La parcela indicada no existe o no te pertenece.',
            ], 422);
        }

        // Transaccion: el lote y su entrada al inventario (que crea el modelo
        // Cosecha al guardarse) quedan juntos o no queda ninguno.
        $cosecha = DB::transaction(fn () => $parcela->cosechas()->create($validator->safe()->except('parcela_id') + [
            'parcela_id' => $parcela->id,
        ]));

        return response()->json($cosecha, 201);
    }

    /**
     * Editar una cosecha propia (el codigo de trazabilidad no se puede editar).
     */
    #[OA\Put(
        path: '/cosechas/{id}',
        summary: 'Edita una cosecha propia',
        tags: ['Producción'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Lote actualizado'), new OA\Response(response: 404, description: 'No encontrado o no es propio')]
    )]
    public function update(Request $request, int $id)
    {
        $productor = $this->productorAutenticado($request);
        $cosecha = $this->cosechaPropia($productor->id, $id);

        if (! $cosecha) {
            return response()->json(['message' => 'Cosecha no encontrada.'], 404);
        }

        $validator = Validator::make($request->all(), [
            // Fecha exacta AAAA-MM-DD y nunca futura (ver ValidaFechas).
            'fecha' => $this->reglaFechaPasada(),
            'cantidad' => 'required|numeric|min:0.01|max:' . self::MAXIMO_KG,
            'variedad_cafe' => 'required|string|max:100',
        ], $this->mensajesFecha());

        if ($validator->fails()) {
            return $this->respuestaInvalida($validator);
        }

        if ($error = $this->errorSiYaSeVerifico($cosecha)) {
            return $error;
        }

        // La cosecha no puede quedar despues de lo que ya se hizo con el lote.
        $primera = collect([
            $cosecha->etapasProcesamiento()->min('fecha'),
            $cosecha->controlesCalidad()->min('fecha'),
        ])->filter()->min();

        if ($primera && $request->fecha > substr($primera, 0, 10)) {
            return $this->errorFecha('La cosecha no puede ser posterior a lo ya registrado del lote (procesamiento o calidad desde el '
                . $this->formatoCorto($primera) . ').');
        }

        // Los kilos del lote y los del inventario van juntos: lo que ya salio del
        // almacen no vuelve, y no se puede quedar con menos de lo que ya salio.
        $kg = (float) $validator->validated()['cantidad'];
        $pesoMayor = max((float) $cosecha->kg_pergamino, (float) $cosecha->kg_oro);
        if ($kg < $pesoMayor) {
            return response()->json(['message' => "La cosecha no puede pesar menos que su café ya beneficiado ({$pesoMayor} kg)."], 422);
        }
        $error = DB::transaction(function () use ($cosecha, $kg, $validator) {
            $inventario = $cosecha->inventario()->lockForUpdate()->first();
            if ($inventario) {
                $salio = round((float) $cosecha->cantidad - (float) $inventario->cantidad_disponible, 2);
                if ($kg < $salio) {
                    return response()->json(['message' => "Ya salieron {$salio} kg de este lote: la cosecha no puede ser menor."], 422);
                }
                if ($kg !== (float) $cosecha->cantidad) {
                    $inventario->update(['cantidad_disponible' => round($kg - $salio, 2), 'fecha_actualizacion' => $this->hoyLocal()]);
                }
            }
            $cosecha->update($validator->validated());

            return null;
        });

        return $error ?? response()->json($cosecha->fresh());
    }

    /**
     * Beneficio del lote: como se proceso (lavado, natural o honey) y cuanto
     * pesa en cada estado del grano. La cosecha se registra en cereza; despues
     * del secado queda en pergamino y despues del trillado en oro (verde).
     */
    #[OA\Put(
        path: '/cosechas/{id}/beneficio',
        summary: 'Tipo de beneficio y peso del lote en pergamino y en oro',
        tags: ['Producción'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'tipo_proceso', type: 'string', enum: ['lavado', 'natural', 'honey'], nullable: true),
            new OA\Property(property: 'kg_pergamino', type: 'number', nullable: true, description: 'Peso del café pergamino seco'),
            new OA\Property(property: 'kg_oro', type: 'number', nullable: true, description: 'Peso del café oro (verde), después del trillado'),
        ])),
        responses: [new OA\Response(response: 200, description: 'Lote actualizado'), new OA\Response(response: 422, description: 'Pesos imposibles')]
    )]
    public function beneficio(Request $request, int $id)
    {
        $productor = $this->productorAutenticado($request);
        $cosecha = $this->cosechaPropia($productor->id, $id);

        if (! $cosecha) {
            return response()->json(['message' => 'Cosecha no encontrada.'], 404);
        }

        $validator = Validator::make($request->all(), [
            'tipo_proceso' => 'nullable|in:lavado,natural,honey',
            'kg_pergamino' => 'nullable|numeric|min:0.01|max:' . self::MAXIMO_KG,
            'kg_oro' => 'nullable|numeric|min:0.01|max:' . self::MAXIMO_KG,
        ], [
            'tipo_proceso.in' => 'El beneficio puede ser lavado, natural o honey.',
        ]);

        if ($validator->fails()) {
            return $this->respuestaInvalida($validator);
        }

        // Del lote verificado solo se completa lo que faltaba (por ejemplo, el
        // peso en oro despues del trillado); lo que ya se reviso queda igual.
        foreach (['tipo_proceso', 'kg_pergamino', 'kg_oro'] as $campo) {
            $antes = $cosecha->$campo;
            $nuevo = $request->filled($campo) ? $request->input($campo) : null;
            $cambia = $antes !== null && ($campo === 'tipo_proceso' ? $antes !== $nuevo : $nuevo === null || (float) $antes !== (float) $nuevo);
            if ($cambia && ($error = $this->errorSiYaSeVerifico($cosecha, 'cambiar'))) {
                return $error;
            }
        }
        if ($error = $this->errorSiYaSeExporto($cosecha)) {
            return $error;
        }

        // Cada paso pierde peso: el pergamino pesa menos que la cereza y el oro menos que el pergamino
        $cereza = (float) $cosecha->cantidad;
        $pergamino = $request->filled('kg_pergamino') ? (float) $request->kg_pergamino : null;
        $oro = $request->filled('kg_oro') ? (float) $request->kg_oro : null;
        if ($pergamino !== null && $pergamino > $cereza) {
            return response()->json(['message' => "El pergamino no puede pesar más que la cosecha en cereza ({$cereza} kg)."], 422);
        }
        if ($oro !== null && $oro > ($pergamino ?? $cereza)) {
            return response()->json(['message' => $pergamino !== null
                ? "El café oro no puede pesar más que el pergamino ({$pergamino} kg)."
                : "El café oro no puede pesar más que la cosecha en cereza ({$cereza} kg)."], 422);
        }

        $cosecha->update([
            'tipo_proceso' => $request->input('tipo_proceso'),
            'kg_pergamino' => $pergamino,
            'kg_oro' => $oro,
        ]);

        return response()->json($cosecha->fresh());
    }

    #[OA\Delete(
        path: '/cosechas/{id}',
        summary: 'Elimina una cosecha propia',
        tags: ['Producción'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Lote eliminado'), new OA\Response(response: 404, description: 'No encontrado o no es propio')]
    )]
    public function destroy(Request $request, int $id)
    {
        $productor = $this->productorAutenticado($request);
        $cosecha = $this->cosechaPropia($productor->id, $id);

        if (! $cosecha) {
            return response()->json(['message' => 'Cosecha no encontrada.'], 404);
        }

        if ($error = $this->errorSiYaSeVerifico($cosecha) ?? $this->errorSiLoPidieron($cosecha)) {
            return $error;
        }

        $cosecha->delete();

        return response()->json(['message' => 'Cosecha eliminada.']);
    }

    private function cosechaPropia(int $productorId, int $cosechaId): ?Cosecha
    {
        return Cosecha::whereHas('parcela', function ($q) use ($productorId) {
            $q->where('productor_id', $productorId);
        })
            ->find($cosechaId);
    }
}
