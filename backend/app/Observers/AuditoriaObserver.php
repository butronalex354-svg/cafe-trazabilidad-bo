<?php

namespace App\Observers;

use App\Models\Auditoria;
use App\Support\AuditoriaLegible;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * RF27: registro automatico de auditoria sobre las tablas principales del
 * sistema (parcela, cosecha, verificacion, inventario, control de calidad y
 * etapa de procesamiento), sin que cada controlador tenga que llamar a
 * Auditoria::registrar() a mano. Se registra en created/updated/deleted de
 * cualquier modelo que use este observer (ver AppServiceProvider::boot()).
 */
class AuditoriaObserver
{
    public function created(Model $model): void
    {
        $this->registrar($model, 'crear');
    }

    public function updated(Model $model): void
    {
        $cambios = $model->getChanges();
        unset($cambios['updated_at']);

        if (empty($cambios)) {
            return;
        }

        $this->registrar($model, 'actualizar');
    }

    public function deleted(Model $model): void
    {
        $this->registrar($model, 'eliminar');
    }

    private function registrar(Model $model, string $accion): void
    {
        try {
            try {
                // Texto claro ("Registró la etapa Despulpado del lote ...") y el
                // detalle de que cambio (antes -> despues) para el boton "Ver".
                [$descripcion, $datos] = AuditoriaLegible::describir($model, $accion);
            } catch (\Throwable $e) {
                Log::warning('Auditoria: no se pudo armar el texto claro: ' . $e->getMessage());
                $descripcion = "Se registró un cambio ({$accion}) en {$model->getTable()} #{$model->getKey()}.";
                $datos = null;
            }

            Auditoria::registrar(auth()->id(), null, "{$accion}_{$model->getTable()}", $descripcion, $datos);
        } catch (\Throwable $e) {
            // La auditoria nunca debe tumbar la operacion real que la origino.
            Log::warning('No se pudo registrar auditoria automatica: ' . $e->getMessage());
        }
    }
}
