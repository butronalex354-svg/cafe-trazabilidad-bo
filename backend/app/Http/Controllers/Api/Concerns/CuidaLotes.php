<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\Cosecha;
use App\Models\PedidoCompra;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Lo que el verificador ya reviso no se cambia ni se borra: es lo que ve el
 * comprador en el catalogo y en el QR. Si hay un error, el verificador marca
 * el lote como "observado" (mientras no se haya exportado) y ahi si se corrige.
 */
trait CuidaLotes
{
    /**
     * De a uno por lote: si llegan dos pedidos en el mismo instante (dos toques
     * al boton, o dos personas), el segundo espera y mira lo que dejo el primero.
     */
    protected function deAUnoPorLote(int $cosechaId, callable $hacer): mixed
    {
        return DB::transaction(function () use ($cosechaId, $hacer) {
            Cosecha::whereKey($cosechaId)->lockForUpdate()->first();

            return $hacer();
        });
    }

    private const COMO_CORREGIR = 'Si hay un error, pídele al verificador que lo marque como observado para poder corregirlo.';

    protected function errorSiYaSeVerifico(Cosecha $cosecha, string $accion = 'cambiar ni borrar'): ?JsonResponse
    {
        if ($cosecha->exportacion()->exists() || $cosecha->inventario?->estado === 'exportado') {
            return response()->json(['message' => "Este lote ya se exportó: no se puede {$accion}."], 422);
        }
        if ($cosecha->verificacion?->estado === 'verificado') {
            return response()->json(['message' => "Este lote ya fue verificado: no se puede {$accion}. " . self::COMO_CORREGIR], 422);
        }

        return null;
    }

    /** Un lote que alguien ya pidió no desaparece sin avisar. */
    protected function errorSiLoPidieron(Cosecha $cosecha): ?JsonResponse
    {
        $pedidos = PedidoCompra::where('cosecha_id', $cosecha->id)->abiertos()->count();

        return $pedidos
            ? response()->json(['message' => 'Este lote tiene ' . ($pedidos === 1 ? 'un pedido' : "{$pedidos} pedidos") . ' de compradores sin cerrar: no se puede borrar. El administrador tiene que cerrarlos primero.'], 422)
            : null;
    }

    /** Ya exportado: no entra nada nuevo. */
    protected function errorSiYaSeExporto(Cosecha $cosecha): ?JsonResponse
    {
        return $cosecha->exportacion()->exists() || $cosecha->inventario?->estado === 'exportado'
            ? response()->json(['message' => 'Este lote ya se exportó: no se le puede agregar nada más.'], 422)
            : null;
    }
}
