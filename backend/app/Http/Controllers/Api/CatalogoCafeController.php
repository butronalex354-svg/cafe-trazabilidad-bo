<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Certificacion;
use App\Models\ControlCalidad;
use App\Models\Cosecha;
use App\Models\Parcela;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use OpenApi\Attributes as OA;

/**
 * Catalogo publico (sin cuenta) del cafe ya verificado: lo que ve un
 * comprador nuevo en el inicio, sin tener ningun codigo ni QR. Solo datos
 * publicos: origen, altura, proceso, calidad y certificaciones, y un punto
 * APROXIMADO de la parcela para el mapa (a menos de 1 km; el borde exacto
 * solo sale en la pagina publica de cada lote, la del QR). Nada del CI, la
 * direccion ni el telefono del productor.
 */
class CatalogoCafeController extends Controller
{
    private const POR_PAGINA = 24;

    /** El mapa del comprador pide todos los lotes de una vez (sin paginas), hasta este tope */
    private const MAXIMO_MAPA = 300;

    /** Lo que hay que traer de cada lote para armar su tarjeta */
    public const DATOS_DE_TARJETA = [
        // ubicacion: el punto de la parcela, para los pines del mapa
        'parcela:id,productor_id,ubicacion,tamano_terreno,altitud_msnm,comunidad,municipio,provincia,departamento,deforestacion',
        'parcela.productor:id,nombre_completo',
        'parcela.productor.certificaciones',
        'inventario:id,cosecha_id,cantidad_disponible,estado',
        'controlesCalidad:id,cosecha_id,puntaje_taza,notas_cata,criba',
        'verificacion:id,cosecha_id,estado,fecha_resolucion',
    ];

    #[OA\Get(
        path: '/catalogo',
        summary: 'Catálogo público del café verificado (sin login)',
        tags: ['Trazabilidad pública'],
        parameters: [
            new OA\Parameter(name: 'buscar', in: 'query', required: false, schema: new OA\Schema(type: 'string'), description: 'Código, variedad, lugar o productor'),
            new OA\Parameter(name: 'departamento', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'proceso', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['lavado', 'natural', 'honey'])),
            new OA\Parameter(name: 'variedad', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'altitud_min', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'puntaje_min', in: 'query', required: false, schema: new OA\Schema(type: 'number')),
            new OA\Parameter(name: 'certificacion', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['organico', 'comercio_justo', 'rainforest', 'otra'])),
            new OA\Parameter(name: 'disponibles', in: 'query', required: false, schema: new OA\Schema(type: 'boolean'), description: 'Solo los que todavía no se vendieron'),
            new OA\Parameter(name: 'orden', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['recientes', 'puntaje', 'altitud'])),
            new OA\Parameter(name: 'pagina', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'mapa', in: 'query', required: false, schema: new OA\Schema(type: 'boolean'), description: 'Todos los lotes de una vez, sin páginas (para el mapa)'),
        ],
        responses: [
            new OA\Response(response: 200, description: '{ total, pagina, por_pagina, items: [...] }'),
            new OA\Response(response: 422, description: 'Filtro inválido'),
        ]
    )]
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'buscar' => 'nullable|string|max:80',
            'departamento' => 'nullable|string|max:80',
            'proceso' => 'nullable|in:lavado,natural,honey',
            'variedad' => 'nullable|string|max:80',
            'altitud_min' => 'nullable|integer|min:0|max:6000',
            'puntaje_min' => 'nullable|numeric|min:0|max:100',
            'certificacion' => 'nullable|in:' . implode(',', array_keys(Certificacion::TIPOS)),
            'disponibles' => 'nullable|boolean',
            'orden' => 'nullable|in:recientes,puntaje,altitud',
            'pagina' => 'nullable|integer|min:1|max:1000',
            'mapa' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $consulta = self::verificados();

        if ($request->filled('buscar')) {
            $texto = '%' . addcslashes(trim($request->buscar), '%_\\') . '%';
            $consulta->where(function (Builder $q) use ($texto) {
                $q->where('codigo_trazabilidad', 'like', $texto)
                    ->orWhere('variedad_cafe', 'like', $texto)
                    ->orWhereHas('parcela', fn ($p) => $p->where(fn ($w) => $w->where('comunidad', 'like', $texto)
                        ->orWhere('municipio', 'like', $texto)
                        ->orWhere('provincia', 'like', $texto)
                        ->orWhere('departamento', 'like', $texto)))
                    ->orWhereHas('parcela.productor', fn ($p) => $p->where('nombre_completo', 'like', $texto));
            });
        }
        if ($request->filled('departamento')) {
            $consulta->whereHas('parcela', fn ($q) => $q->where('departamento', $request->departamento));
        }
        if ($request->filled('proceso')) {
            $consulta->where('tipo_proceso', $request->proceso);
        }
        if ($request->filled('variedad')) {
            $consulta->where('variedad_cafe', $request->variedad);
        }
        if ($request->filled('altitud_min')) {
            $consulta->whereHas('parcela', fn ($q) => $q->where('altitud_msnm', '>=', (int) $request->altitud_min));
        }
        if ($request->filled('puntaje_min')) {
            $consulta->whereHas('controlesCalidad', fn ($q) => $q->where('puntaje_taza', '>=', (float) $request->puntaje_min));
        }
        if ($request->filled('certificacion')) {
            $consulta->whereHas('parcela.productor.certificaciones', fn ($q) => $q->where('tipo', $request->certificacion)
                ->where(fn ($v) => $v->whereNull('vence_el')->orWhere('vence_el', '>=', now()->toDateString())));
        }
        if ($request->boolean('disponibles')) {
            $consulta->whereHas('inventario', fn ($q) => $q->where('estado', '!=', 'exportado')->where('cantidad_disponible', '>', 0));
        }

        $total = (clone $consulta)->count();

        // Primero lo que todavia se puede comprar; despues, el orden elegido
        $consulta->orderByRaw("COALESCE((SELECT inventario.estado = 'exportado' OR inventario.cantidad_disponible <= 0 FROM inventario WHERE inventario.cosecha_id = cosecha.id LIMIT 1), 1)");
        match ($request->input('orden', 'recientes')) {
            'puntaje' => $consulta->orderByDesc(ControlCalidad::selectRaw('MAX(puntaje_taza)')->whereColumn('controlcalidad.cosecha_id', 'cosecha.id')),
            'altitud' => $consulta->orderByDesc(Parcela::select('altitud_msnm')->whereColumn('parcela.id', 'cosecha.parcela_id')->limit(1)),
            default => null,
        };
        $consulta->orderByDesc('cosecha.id');

        // Para el mapa van todos juntos; para la lista, de a una pagina
        $paraMapa = $request->boolean('mapa');
        $pagina = $paraMapa ? 1 : (int) $request->input('pagina', 1);
        $porPagina = $paraMapa ? self::MAXIMO_MAPA : self::POR_PAGINA;
        $lotes = $consulta
            ->with(self::DATOS_DE_TARJETA)
            ->skip(($pagina - 1) * $porPagina)
            ->take($porPagina)
            ->get();

        return response()->json([
            'total' => $total,
            'pagina' => $pagina,
            'por_pagina' => $porPagina,
            'items' => $lotes->map(fn (Cosecha $c) => self::tarjeta($c))->values(),
        ]);
    }

    #[OA\Get(
        path: '/catalogo/filtros',
        summary: 'Opciones de los filtros del catálogo y un resumen (sin login)',
        tags: ['Trazabilidad pública'],
        responses: [new OA\Response(response: 200, description: '{ departamentos, variedades, procesos, certificaciones, resumen }')]
    )]
    public function filtros()
    {
        $parcelas = Parcela::whereIn('id', self::verificados()->select('parcela_id'));

        $hoy = now()->toDateString();
        $certificaciones = Certificacion::whereIn('productor_id', (clone $parcelas)->select('productor_id'))
            ->where(fn ($q) => $q->whereNull('vence_el')->orWhere('vence_el', '>=', $hoy))
            ->distinct()
            ->pluck('tipo')
            ->map(fn ($tipo) => ['valor' => $tipo, 'nombre' => Certificacion::TIPOS[$tipo] ?? $tipo])
            ->values();

        return response()->json([
            'departamentos' => (clone $parcelas)->whereNotNull('departamento')->distinct()->orderBy('departamento')->pluck('departamento'),
            'variedades' => self::verificados()->whereNotNull('variedad_cafe')->where('variedad_cafe', '!=', '')
                ->distinct()->orderBy('variedad_cafe')->pluck('variedad_cafe'),
            'procesos' => self::verificados()->whereNotNull('tipo_proceso')->distinct()->pluck('tipo_proceso'),
            'certificaciones' => $certificaciones,
            'resumen' => [
                'lotes' => self::verificados()->count(),
                'disponibles' => self::verificados()
                    ->whereHas('inventario', fn ($q) => $q->where('estado', '!=', 'exportado')->where('cantidad_disponible', '>', 0))
                    ->count(),
                'productores' => (clone $parcelas)->distinct()->count('productor_id'),
                'departamentos' => (clone $parcelas)->whereNotNull('departamento')->distinct()->count('departamento'),
            ],
        ]);
    }

    /** Solo el cafe que el Verificador ya aprobo */
    public static function verificados(): Builder
    {
        return Cosecha::query()->whereHas('verificacion', fn ($q) => $q->where('estado', 'verificado'));
    }

    /**
     * El punto de la parcela redondeado a 2 decimales (unos 1,1 km): alcanza
     * para ubicar la zona en el mapa sin dar en bloque el lugar exacto de
     * cada finca. Null si la parcela no tiene un punto valido.
     */
    private static function puntoAproximado(?string $ubicacion): ?string
    {
        $partes = array_map('trim', explode(',', (string) $ubicacion));
        if (count($partes) !== 2 || ! is_numeric($partes[0]) || ! is_numeric($partes[1])) {
            return null;
        }
        [$lat, $lng] = [(float) $partes[0], (float) $partes[1]];
        if (abs($lat) > 90 || abs($lng) > 180) {
            return null;
        }

        return round($lat, 2) . ', ' . round($lng, 2);
    }

    /** Lo que se muestra de cada lote (sin datos privados del productor) */
    public static function tarjeta(Cosecha $c): array
    {
        $mejor = $c->controlesCalidad
            ->filter(fn ($q) => $q->puntaje_taza !== null)
            ->sortByDesc('puntaje_taza')
            ->first();
        $inventario = $c->inventario;
        $disponible = $inventario && $inventario->estado !== 'exportado' && (float) $inventario->cantidad_disponible > 0;
        $parcela = $c->parcela;

        return [
            'codigo' => $c->codigo_trazabilidad,
            'variedad' => $c->variedad_cafe,
            'proceso' => $c->tipo_proceso,
            'fecha_cosecha' => $c->fecha,
            'kg_cosechados' => (float) $c->cantidad,
            'kg_oro' => $c->kg_oro,
            'kg_disponibles' => $disponible ? (float) $inventario->cantidad_disponible : 0,
            'disponible' => $disponible,
            'verificado_el' => $c->verificacion?->fecha_resolucion?->toDateString(),
            'puntaje_taza' => $mejor?->puntaje_taza,
            'notas_cata' => $mejor?->notas_cata,
            'criba' => $mejor?->criba,
            'origen' => [
                'comunidad' => $parcela?->comunidad,
                'municipio' => $parcela?->municipio,
                'provincia' => $parcela?->provincia,
                'departamento' => $parcela?->departamento,
                'altitud_msnm' => $parcela?->altitud_msnm,
                // "lat, lng" aproximado de la parcela, para el pin del mapa
                'ubicacion' => self::puntoAproximado($parcela?->ubicacion),
            ],
            'deforestacion' => $parcela?->deforestacion,
            'productor' => $parcela?->productor?->nombre_completo,
            // Para abrir su pagina en "Productores"
            'productor_id' => $parcela?->productor_id,
            'certificaciones' => self::certificacionesVigentes($parcela?->productor?->certificaciones ?? collect()),
        ];
    }

    /** Las certificaciones que no vencieron, una por tipo: [{ tipo, nombre }] */
    public static function certificacionesVigentes(Collection $certificaciones): Collection
    {
        return $certificaciones
            ->filter(fn (Certificacion $cert) => $cert->vigente)
            ->unique('tipo')
            ->map(fn (Certificacion $cert) => [
                'tipo' => $cert->tipo,
                'nombre' => $cert->tipo === 'otra' && $cert->nombre ? $cert->nombre : (Certificacion::TIPOS[$cert->tipo] ?? $cert->tipo),
            ])
            ->values();
    }
}
