<?php

namespace App\Console\Commands;

use App\Support\CafeDeEjemplo;
use App\Support\CambiosDeDatos;
use Illuminate\Console\Command;

/** Pone o quita el cafe de ejemplo del catalogo (ver App\Support\CafeDeEjemplo). */
class CargarCafeDeEjemplo extends Command
{
    protected $signature = 'ejemplos:cafe {accion=cargar : cargar o quitar}';

    protected $description = 'Carga (o quita) lotes de café DE EJEMPLO, marcados "Ejemplo", para probar el catálogo';

    public function handle(): int
    {
        switch ($this->argument('accion')) {
            case 'cargar':
                $n = CafeDeEjemplo::cargar();
                $this->info($n ? "Café de ejemplo cargado: {$n} lotes." : 'El café de ejemplo ya estaba cargado.');
                break;
            case 'quitar':
                $n = CafeDeEjemplo::quitar();
                $this->info($n ? "Café de ejemplo quitado: {$n} lotes." : 'No había café de ejemplo.');
                break;
            default:
                $this->error('Usa "cargar" o "quitar".');

                return self::FAILURE;
        }
        if ($n) {
            CambiosDeDatos::marcar();
        }

        return self::SUCCESS;
    }
}
