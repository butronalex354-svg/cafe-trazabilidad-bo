<?php

namespace App\Support;

use App\Models\Alerta;
use App\Models\CondicionClimatica;
use App\Models\Cosecha;
use App\Models\Diagnostico;
use App\Models\FotoEntrega;
use App\Models\Observacion;
use App\Models\Parcela;
use App\Models\Productor;
use App\Models\User;
use App\Models\Verificacion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cafe DE EJEMPLO para ver como se llena el catalogo, el mapa y los
 * productores mientras todavia no hay lotes reales verificados.
 *
 * No son personas ni lotes reales: los productores se llaman "Ejemplo: ...",
 * sus lotes tienen el codigo EJEMPLO-01, EJEMPLO-02..., (la pantalla les
 * pone la etiqueta "Ejemplo") y no llevan CI, telefonos ni direccion. Los
 * municipios de La Paz si existen; las alturas, los puntajes y los kilos son
 * inventados, solo para probar. quitar() borra todo lo que cargo cargar()
 * (y lo que se haya hecho encima al probar: pedidos, ventas, envios).
 */
class CafeDeEjemplo
{
    /** .invalid nunca es un correo real: ninguna cuenta de ejemplo puede recibir ni entrar */
    private const CORREO = '@ejemplo.invalid';

    private const RESPONSABLE = 'Dato de ejemplo';

    private const PRODUCTORES = [
        [
            'nombre' => 'Ejemplo: Productor de Caranavi',
            'certificaciones' => ['organico', 'comercio_justo'],
            'parcela' => ['nombre_parcela' => 'Parcela de ejemplo 1', 'ubicacion' => '-15.8100, -67.5400', 'tamano_terreno' => 3.5, 'altitud_msnm' => 1450, 'municipio' => 'Caranavi', 'provincia' => 'Caranavi'],
            'lotes' => [
                ['codigo' => '01', 'variedad' => 'Caturra', 'proceso' => 'lavado', 'fecha' => '2026-07-14', 'kg' => 920, 'puntaje' => 84.5, 'notas' => 'Chocolate, panela, naranja', 'criba' => 16],
                ['codigo' => '02', 'variedad' => 'Geisha', 'proceso' => 'natural', 'fecha' => '2026-08-03', 'kg' => 276, 'puntaje' => 88.25, 'notas' => 'Jazmín, durazno, miel', 'criba' => 17],
            ],
        ],
        [
            'nombre' => 'Ejemplo: Productora de Coroico',
            'certificaciones' => ['organico'],
            'parcela' => ['nombre_parcela' => 'Parcela de ejemplo 2', 'ubicacion' => '-16.1700, -67.7000', 'tamano_terreno' => 2, 'altitud_msnm' => 1650, 'municipio' => 'Coroico', 'provincia' => 'Nor Yungas'],
            'lotes' => [
                ['codigo' => '03', 'variedad' => 'Typica', 'proceso' => 'lavado', 'fecha' => '2026-07-28', 'kg' => 690, 'puntaje' => 86, 'notas' => 'Caramelo, manzana roja, floral', 'criba' => 16],
            ],
        ],
        [
            'nombre' => 'Ejemplo: Productor de Irupana',
            'certificaciones' => ['rainforest'],
            'parcela' => ['nombre_parcela' => 'Parcela de ejemplo 3', 'ubicacion' => '-16.4500, -67.4400', 'tamano_terreno' => 4, 'altitud_msnm' => 1780, 'municipio' => 'Irupana', 'provincia' => 'Sud Yungas'],
            'lotes' => [
                ['codigo' => '04', 'variedad' => 'Catuaí', 'proceso' => 'honey', 'fecha' => '2026-08-11', 'kg' => 1150, 'puntaje' => 85.75, 'notas' => 'Miel, ciruela, cacao', 'criba' => 15],
                ['codigo' => '05', 'variedad' => 'Java', 'proceso' => 'natural', 'fecha' => '2026-08-20', 'kg' => 230, 'puntaje' => 90.5, 'notas' => 'Frutilla, rosas, vino tinto', 'criba' => 17],
            ],
        ],
        [
            'nombre' => 'Ejemplo: Productora de Chulumani',
            'certificaciones' => [],
            'parcela' => ['nombre_parcela' => 'Parcela de ejemplo 4', 'ubicacion' => '-16.4300, -67.5000', 'tamano_terreno' => 1.5, 'altitud_msnm' => 1550, 'municipio' => 'Chulumani', 'provincia' => 'Sud Yungas'],
            'lotes' => [
                ['codigo' => '06', 'variedad' => 'Catuaí', 'proceso' => 'lavado', 'fecha' => '2026-06-30', 'kg' => 460, 'puntaje' => 82, 'notas' => 'Nuez, panela, limón', 'criba' => 15],
            ],
        ],
        [
            'nombre' => 'Ejemplo: Productor de Apolo',
            'certificaciones' => ['comercio_justo'],
            'parcela' => ['nombre_parcela' => 'Parcela de ejemplo 5', 'ubicacion' => '-14.7400, -68.4700', 'tamano_terreno' => 2.5, 'altitud_msnm' => 1420, 'municipio' => 'Apolo', 'provincia' => 'Franz Tamayo'],
            'lotes' => [
                ['codigo' => '07', 'variedad' => 'Typica', 'proceso' => 'natural', 'fecha' => '2026-07-08', 'kg' => 575, 'puntaje' => 83.5, 'notas' => 'Cacao, uva pasa, canela', 'criba' => 16],
            ],
        ],
    ];

    /** Devuelve cuantos lotes creo (0 si ya estaban todos) */
    public static function cargar(): int
    {
        return DB::transaction(function () {
            $creados = 0;
            foreach (self::PRODUCTORES as $i => $datos) {
                $usuario = User::firstOrCreate(
                    ['email' => 'productor' . ($i + 1) . self::CORREO],
                    // Contrasena al azar que nadie sabe: no se puede entrar con esta cuenta
                    ['nombre' => $datos['nombre'], 'password' => Str::random(48), 'rol' => 'productor', 'estado' => 'aprobado']
                );
                $productor = Productor::firstOrCreate(['usuario_id' => $usuario->id], ['nombre_completo' => $datos['nombre']]);
                foreach ($datos['certificaciones'] as $tipo) {
                    $productor->certificaciones()->firstOrCreate(['tipo' => $tipo], ['entidad' => self::RESPONSABLE]);
                }
                $parcela = Parcela::firstOrCreate(
                    ['productor_id' => $productor->id, 'nombre_parcela' => $datos['parcela']['nombre_parcela']],
                    $datos['parcela'] + ['departamento' => 'La Paz', 'deforestacion' => 'sin_deforestacion']
                );
                foreach ($datos['lotes'] as $lote) {
                    $creados += self::crearLote($parcela, $lote) ? 1 : 0;
                }
            }

            return $creados;
        });
    }

    /** Devuelve cuantos lotes borro */
    public static function quitar(): int
    {
        return DB::transaction(function () {
            $usuarios = User::where('email', 'like', '%' . self::CORREO)->pluck('id');
            $productores = Productor::whereIn('usuario_id', $usuarios)->pluck('id');
            $parcelas = Parcela::whereIn('productor_id', $productores)->pluck('id');

            // Verificacion, calidad, etapas, inventario, pedidos, venta y envios se van con el lote
            FotoEntrega::borrarArchivosDe(Cosecha::whereIn('parcela_id', $parcelas)->pluck('id'));
            $lotes = Cosecha::whereIn('parcela_id', $parcelas)->delete();
            Alerta::whereIn('productor_id', $productores)->delete();
            foreach ([Diagnostico::class, Observacion::class, CondicionClimatica::class] as $modelo) {
                $modelo::whereIn('parcela_id', $parcelas)->delete();
            }
            Parcela::whereIn('id', $parcelas)->delete();
            Productor::whereIn('id', $productores)->delete();
            User::whereIn('id', $usuarios)->delete();

            return $lotes;
        });
    }

    private static function crearLote(Parcela $parcela, array $lote): bool
    {
        $cosecha = Cosecha::firstOrCreate(
            ['codigo_trazabilidad' => Cosecha::PREFIJO_EJEMPLO . $lote['codigo']],
            ['parcela_id' => $parcela->id, 'fecha' => $lote['fecha'], 'cantidad' => $lote['kg'], 'variedad_cafe' => $lote['variedad'], 'tipo_proceso' => $lote['proceso']]
        );
        if (! $cosecha->wasRecentlyCreated) {
            return false;
        }

        // El natural se seca con la cereza entera: no se despulpa, ni fermenta, ni se lava
        $etapas = match ($lote['proceso']) {
            'lavado' => ['despulpado' => 1, 'fermentacion' => 2, 'lavado' => 3, 'secado' => 12, 'trillado' => 40],
            'honey' => ['despulpado' => 1, 'secado' => 18, 'trillado' => 45],
            default => ['secado' => 25, 'trillado' => 55],
        };
        foreach ($etapas as $etapa => $dias) {
            $cosecha->etapasProcesamiento()->create([
                'etapa' => $etapa,
                'fecha' => now()->parse($lote['fecha'])->addDays($dias)->toDateString(),
                'responsable' => self::RESPONSABLE,
            ]);
        }

        $revision = now()->parse($lote['fecha'])->addDays(70);
        $cosecha->controlesCalidad()->create([
            'fecha' => $revision->toDateString(), 'humedad' => 11, 'defectos' => 3, 'clasificacion' => 'exportacion',
            'puntaje_taza' => $lote['puntaje'], 'notas_cata' => $lote['notas'], 'criba' => $lote['criba'],
            'observaciones' => 'Dato de ejemplo, no es una cata real.',
        ]);
        $cosecha->inventario()->update(['estado' => 'terminado']);

        // Sin eventos: no se le avisa a ningun comprador que llego un cafe que no existe
        Verificacion::withoutEvents(fn () => $cosecha->verificacion()->create([
            'estado' => 'verificado', 'observaciones' => 'Lote de ejemplo.',
            'fecha_solicitud' => $revision->copy()->addDay(), 'fecha_resolucion' => $revision->copy()->addDays(3),
        ]));

        return true;
    }
}
