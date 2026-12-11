<?php

namespace App\Console\Commands;

use App\Models\Parcela;
use App\Services\OrigenParcela;
use Illuminate\Console\Command;

/**
 * Completa la altitud, comunidad, municipio, provincia y departamento de
 * las parcelas que se registraron antes de que el sistema lo hiciera solo.
 * Espera un poco entre parcela y parcela (OpenStreetMap pide como mucho
 * una consulta por segundo).
 */
class CompletarOrigenParcelas extends Command
{
    protected $signature = 'parcelas:completar-origen {--todas : Vuelve a calcular tambien las que ya tienen datos}';

    protected $description = 'Completa la altitud y el municipio de las parcelas a partir de su ubicación';

    public function handle(OrigenParcela $origen): int
    {
        $parcelas = Parcela::query()
            ->when(! $this->option('todas'), fn ($q) => $q->where(fn ($q) => $q->whereNull('altitud_msnm')->orWhereNull('municipio')))
            ->orderBy('id')
            ->get();

        if ($parcelas->isEmpty()) {
            $this->info('Todas las parcelas ya tienen su origen completo.');

            return self::SUCCESS;
        }

        $completadas = 0;
        foreach ($parcelas as $i => $parcela) {
            if ($i > 0) {
                usleep(1_100_000);
            }
            if ($origen->completar($parcela)) {
                $completadas++;
                $p = $parcela->fresh();
                $this->line("✓ {$p->nombre_parcela}: {$p->altitud_msnm} msnm, " . implode(', ', array_filter([$p->comunidad, $p->municipio, $p->provincia, $p->departamento])));
            } else {
                $this->line("· {$parcela->nombre_parcela}: sin ubicación o sin respuesta de los servicios");
            }
        }

        $this->info("Listo: {$completadas} de {$parcelas->count()} parcelas completadas.");

        return self::SUCCESS;
    }
}
