<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\Cosecha;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

/**
 * Reglas de fecha para lo que ya ocurrio en el campo (cosechas, etapas de
 * procesamiento, controles de calidad y observaciones):
 *  - nunca en el futuro (se compara con el dia de hoy en hora de Bolivia, no
 *    en UTC, para que a las 21:00 no se tome como "manana");
 *  - las etapas y los controles no pueden ser anteriores a la cosecha del lote.
 * El envio del lote exportado NO usa esto: ahi se cargan fechas de llegada
 * estimadas que si pueden ser futuras.
 */
trait ValidaFechas
{
    protected function hoyLocal(): string
    {
        return now(config('app.zona_local'))->toDateString();
    }

    /**
     * La regla "date" sola no basta: Carbon reinterpreta un año mal escrito
     * como "62026" en vez de rechazarlo; "date_format:Y-m-d" exige el formato
     * exacto. El tope es hoy (hora de Bolivia).
     */
    protected function reglaFechaPasada(): string
    {
        return 'bail|required|string|date_format:Y-m-d|after_or_equal:2000-01-01|before_or_equal:' . $this->hoyLocal();
    }

    protected function mensajesFecha(): array
    {
        return [
            'fecha.required' => 'Elige la fecha.',
            'fecha.string' => 'La fecha no es válida (usa el formato AAAA-MM-DD).',
            'fecha.date_format' => 'La fecha no es válida (usa el formato AAAA-MM-DD).',
            'fecha.after_or_equal' => 'La fecha no puede ser anterior al año 2000.',
            'fecha.before_or_equal' => 'La fecha no puede ser futura: hoy es ' . $this->formatoCorto($this->hoyLocal()) . '.',
        ];
    }

    /**
     * Respuesta 422 de validacion: si el problema es la fecha, el mensaje
     * principal lo dice claro (el frontend muestra solo "message").
     */
    protected function respuestaInvalida($validator): JsonResponse
    {
        return response()->json([
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors(),
        ], 422);
    }

    /**
     * Una etapa o un control no puede ser de antes de que se cosechara el lote.
     */
    protected function errorAntesDeCosecha(string $fecha, Cosecha $cosecha): ?JsonResponse
    {
        $fechaCosecha = substr((string) $cosecha->fecha, 0, 10);

        if ($fecha >= $fechaCosecha) {
            return null;
        }

        return $this->errorFecha('La fecha no puede ser anterior a la cosecha del lote ('
            . $this->formatoCorto($fechaCosecha) . ').');
    }

    protected function errorFecha(string $mensaje): JsonResponse
    {
        return response()->json(['message' => $mensaje, 'errors' => ['fecha' => [$mensaje]]], 422);
    }

    protected function formatoCorto(string $fecha): string
    {
        return Carbon::createFromFormat('Y-m-d', substr($fecha, 0, 10))->format('d/m/Y');
    }
}
