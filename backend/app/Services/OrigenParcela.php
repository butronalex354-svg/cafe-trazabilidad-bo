<?php

namespace App\Services;

use App\Models\Parcela;
use App\Services\Rutas\EstimadorLlegada;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Completa solo el origen de una parcela a partir de sus coordenadas:
 * - altitud (msnm), con el modelo de elevacion de Open-Meteo (Copernicus, 90 m);
 * - comunidad, municipio, provincia y departamento, con OpenStreetMap (Nominatim).
 * Si un servicio no responde, deja el dato como estaba.
 */
class OrigenParcela
{
    public const CAMPOS = ['altitud_msnm', 'comunidad', 'municipio', 'provincia', 'departamento'];

    /** Los datos del origen para un punto, o [] si no se pudo calcular nada. */
    public function datosDe(float $lat, float $lng): array
    {
        if (! config('rutas.servicios_externos')) {
            return [];
        }

        return array_filter(
            array_merge(['altitud_msnm' => $this->altitud($lat, $lng)], $this->lugar($lat, $lng)),
            fn ($v) => $v !== null && $v !== ''
        );
    }

    /** Llena los datos que se pudieron calcular. Devuelve true si cambio algo. */
    public function completar(Parcela $parcela): bool
    {
        $punto = EstimadorLlegada::puntoParcela($parcela);
        if (! $punto) {
            return false;
        }
        $datos = $this->datosDe($punto[0], $punto[1]);
        if (! $datos) {
            return false;
        }
        $parcela->fill($datos);
        $cambio = $parcela->isDirty();
        $parcela->save();

        return $cambio;
    }

    private function altitud(float $lat, float $lng): ?int
    {
        try {
            $r = Http::timeout(10)->get('https://api.open-meteo.com/v1/elevation', [
                'latitude' => round($lat, 6),
                'longitude' => round($lng, 6),
            ]);
            $m = $r->successful() ? $r->json('elevation.0') : null;

            return is_numeric($m) ? (int) round($m) : null;
        } catch (\Throwable $e) {
            Log::warning('Open-Meteo (altitud) no respondio: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * En Bolivia, OpenStreetMap guarda el departamento como "state", la
     * provincia como "county" ("Provincia Sud Yungas") y el municipio como
     * "city" ("Municipio Chulumani"). Se les quita esa palabra del principio.
     */
    private function lugar(float $lat, float $lng): array
    {
        try {
            $r = Http::timeout(10)
                ->withHeaders(['User-Agent' => config('rutas.user_agent')])
                ->get('https://nominatim.openstreetmap.org/reverse', [
                    'lat' => round($lat, 6),
                    'lon' => round($lng, 6),
                    'format' => 'jsonv2',
                    'zoom' => 14,
                    'addressdetails' => 1,
                    'accept-language' => 'es',
                ]);
            $a = $r->successful() ? ($r->json('address') ?? []) : [];
        } catch (\Throwable $e) {
            Log::warning('Nominatim no respondio: ' . $e->getMessage());

            return [];
        }
        if (! $a) {
            return [];
        }

        $limpiar = fn (?string $texto, string $palabra) => $texto === null
            ? null
            : trim(preg_replace('/^' . $palabra . '\s+(de\s+)?/iu', '', $texto));

        $municipio = $limpiar($a['city'] ?? $a['town'] ?? $a['municipality'] ?? null, 'Municipio');
        $comunidad = $a['village'] ?? $a['hamlet'] ?? $a['suburb'] ?? $a['neighbourhood'] ?? $a['locality'] ?? null;
        if ($comunidad !== null && $municipio !== null && mb_strtolower($comunidad) === mb_strtolower($municipio)) {
            $comunidad = null;
        }

        return [
            'comunidad' => $comunidad ? mb_substr($comunidad, 0, 100) : null,
            'municipio' => $municipio ? mb_substr($municipio, 0, 100) : null,
            'provincia' => ($p = $limpiar($a['county'] ?? $a['state_district'] ?? null, 'Provincia')) ? mb_substr($p, 0, 100) : null,
            'departamento' => ($d = $limpiar($a['state'] ?? null, 'Departamento')) ? mb_substr($d, 0, 100) : null,
        ];
    }
}
