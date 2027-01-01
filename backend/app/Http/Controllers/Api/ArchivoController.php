<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Support\AuditoriaLegible;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use OpenApi\Attributes as OA;

/**
 * "Archivo" del Administrador:
 * - todo lo que se hizo en el sistema en un periodo (un dia, un mes, un año),
 *   para revisarlo y descargarlo (Excel/PDF los arma el navegador);
 * - la copia de seguridad completa de la base de datos (.sql), para
 *   restaurar todo si algun dia se borra o se daña algo.
 */
class ArchivoController extends Controller
{
    // Tablas que NO van en la copia: sesiones abiertas, colas y cache (no son
    // datos del cafe, y las sesiones no deben salir del servidor).
    private const SIN_RESPALDO = [
        'personal_access_tokens', 'sessions', 'cache', 'cache_locks',
        'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens',
    ];

    private const MAXIMO_FILAS = 5000;

    #[OA\Get(
        path: '/administrador/archivo',
        summary: 'Todo lo que se hizo en el sistema entre dos fechas (día, mes o año)',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(name: 'desde', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'hasta', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
        ],
        responses: [new OA\Response(response: 200, description: 'Resumen y listas del periodo'), new OA\Response(response: 422, description: 'Fechas inválidas')]
    )]
    public function periodo(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'desde' => 'bail|required|string|date_format:Y-m-d',
            'hasta' => ['bail', 'required', 'string', 'date_format:Y-m-d', ...(is_string($request->input('desde')) ? ['after_or_equal:desde'] : [])],
        ], ['hasta.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.']);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        // Las fechas que elige el administrador son de Bolivia; las horas
        // guardadas (created_at) estan en UTC.
        $zona = config('app.zona_local');
        $desde = $request->desde;
        $hasta = $request->hasta;
        $iniUtc = Carbon::parse($desde, $zona)->startOfDay()->utc()->format('Y-m-d H:i:s');
        $finUtc = Carbon::parse($hasta, $zona)->endOfDay()->utc()->format('Y-m-d H:i:s');
        $enDias = fn ($q, string $col) => $q->whereBetween($col, [$desde, $hasta]);
        $enHoras = fn ($q, string $col) => $q->whereBetween($col, [$iniUtc, $finUtc]);
        $hora = fn ($valor) => $valor ? Carbon::parse($valor, 'UTC')->setTimezone($zona)->format('Y-m-d H:i') : null;

        $lote = fn (string $alias = 'c') => [
            "{$alias}.codigo_trazabilidad as lote",
        ];

        $lotes = $enDias(DB::table('cosecha as c')
            ->join('parcela as p', 'p.id', '=', 'c.parcela_id')
            ->leftJoin('productor as pr', 'pr.id', '=', 'p.productor_id'), 'c.fecha')
            ->orderBy('c.fecha')->limit(self::MAXIMO_FILAS)
            ->get(['c.fecha', 'c.codigo_trazabilidad as lote', 'c.variedad_cafe as variedad', 'c.cantidad', 'pr.nombre_completo as productor', 'p.nombre_parcela as parcela']);

        $verificaciones = DB::table('verificacion as v')
            ->join('cosecha as c', 'c.id', '=', 'v.cosecha_id')
            ->leftJoin('usuario as u', 'u.id', '=', 'v.verificador_id')
            ->where(function ($q) use ($enHoras) {
                $enHoras($q, 'v.fecha_resolucion');
                $q->orWhere(fn ($q2) => $enHoras($q2->whereNull('v.fecha_resolucion'), 'v.fecha_solicitud'));
            })
            ->orderByRaw('COALESCE(v.fecha_resolucion, v.fecha_solicitud)')->limit(self::MAXIMO_FILAS)
            ->get(['v.fecha_solicitud', 'v.fecha_resolucion', ...$lote(), 'v.estado', 'u.nombre as verificador', 'v.observaciones'])
            ->map(fn ($v) => [
                'fecha' => $hora($v->fecha_resolucion ?? $v->fecha_solicitud),
                'lote' => $v->lote,
                'estado' => $v->estado,
                'verificador' => $v->verificador,
                'observaciones' => $v->observaciones,
            ]);

        $exportaciones = $enHoras(DB::table('exportacion as x')->join('cosecha as c', 'c.id', '=', 'x.cosecha_id'), 'x.created_at')
            ->orderBy('x.created_at')->limit(self::MAXIMO_FILAS)
            ->get(['x.created_at', ...$lote(), 'x.pais_destino as pais', 'x.ciudad_destino as ciudad', 'x.comprador', 'x.medio_transporte as medio', 'x.numero_guia as guia'])
            ->map(fn ($x) => ['fecha' => $hora($x->created_at)] + collect($x)->except('created_at')->all());

        $envios = $enDias(DB::table('envio as e')->join('cosecha as c', 'c.id', '=', 'e.cosecha_id'), 'e.fecha')
            ->orderBy('e.fecha')->orderBy('e.id')->limit(self::MAXIMO_FILAS)
            ->get(['e.fecha', ...$lote(), 'e.estado', 'e.lugar', 'e.nota']);

        $diagnosticos = $enDias(DB::table('diagnostico as d')
            ->join('parcela as p', 'p.id', '=', 'd.parcela_id')
            ->leftJoin('productor as pr', 'pr.id', '=', 'p.productor_id'), 'd.fecha')
            ->orderBy('d.fecha')->limit(self::MAXIMO_FILAS)
            ->get(['d.fecha', 'p.nombre_parcela as parcela', 'pr.nombre_completo as productor', 'd.resultado', 'd.confianza']);

        $controles = $enDias(DB::table('controlcalidad as q')->join('cosecha as c', 'c.id', '=', 'q.cosecha_id'), 'q.fecha')
            ->orderBy('q.fecha')->limit(self::MAXIMO_FILAS)
            ->get(['q.fecha', ...$lote(), 'q.humedad', 'q.defectos', 'q.clasificacion']);

        $procesamiento = $enDias(DB::table('etapaprocesamiento as ep')->join('cosecha as c', 'c.id', '=', 'ep.cosecha_id'), 'ep.fecha')
            ->orderBy('ep.fecha')->limit(self::MAXIMO_FILAS)
            ->get(['ep.fecha', ...$lote(), 'ep.etapa', 'ep.responsable']);

        $observaciones = $enDias(DB::table('observacion as o')->join('parcela as p', 'p.id', '=', 'o.parcela_id'), 'o.fecha')
            ->orderBy('o.fecha')->limit(self::MAXIMO_FILAS)
            ->get(['o.fecha', 'p.nombre_parcela as parcela', 'o.nota']);

        $reclamos = $enHoras(DB::table('reclamo as r')->join('cosecha as c', 'c.id', '=', 'r.cosecha_id'), 'r.created_at')
            ->orderBy('r.created_at')->limit(self::MAXIMO_FILAS)
            ->get(['r.created_at', ...$lote(), 'r.nombre_comprador as comprador', 'r.mensaje', 'r.estado'])
            ->map(fn ($r) => ['fecha' => $hora($r->created_at)] + collect($r)->except('created_at')->all());

        $cuentas = $enHoras(DB::table('usuario'), 'created_at')
            ->orderBy('created_at')->limit(self::MAXIMO_FILAS)
            ->get(['created_at', 'nombre', 'email', 'rol', 'estado'])
            ->map(fn ($u) => ['fecha' => $hora($u->created_at)] + collect($u)->except('created_at')->all());

        $acciones = $enHoras(DB::table('auditoria as a')->leftJoin('usuario as u', 'u.id', '=', 'a.usuario_id'), 'a.created_at')
            ->orderBy('a.created_at')->limit(self::MAXIMO_FILAS)
            ->get(['a.created_at', 'a.accion', 'a.descripcion', 'a.datos', 'u.nombre as por'])
            // Las entradas viejas ("Se creó el registro #9 en la tabla ...") salen con texto claro.
            ->map(fn ($a) => [
                'fecha' => $hora($a->created_at),
                'accion' => $a->accion,
                'descripcion' => AuditoriaLegible::legible($a->accion, $a->descripcion, $a->datos ? json_decode($a->datos, true) : null)[0],
                'por' => $a->por ?? 'Sistema',
            ]);

        $secciones = compact('lotes', 'verificaciones', 'exportaciones', 'envios', 'diagnosticos', 'controles', 'procesamiento', 'observaciones', 'reclamos', 'cuentas', 'acciones');

        return response()->json([
            'desde' => $desde,
            'hasta' => $hasta,
            'resumen' => array_map(fn ($lista) => count($lista), $secciones),
            ...$secciones,
        ]);
    }

    #[OA\Post(
        path: '/administrador/respaldo',
        summary: 'Descarga una copia de seguridad completa de la base de datos (.sql)',
        description: 'Pide la contraseña del administrador. No incluye sesiones ni colas. Queda en la auditoría.',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['password_admin'],
            properties: [new OA\Property(property: 'password_admin', type: 'string', format: 'password')]
        )),
        responses: [new OA\Response(response: 200, description: 'Archivo .sql'), new OA\Response(response: 422, description: 'Contraseña incorrecta')]
    )]
    public function respaldo(Request $request)
    {
        // Es TODA la base (con los datos de todos): se confirma con la
        // contraseña del administrador, como al poner contraseñas temporales.
        $admin = $request->user();
        if (! is_string($request->input('password_admin')) || ! $admin->password || ! Hash::check($request->password_admin, $admin->password)) {
            return response()->json(['message' => 'Tu contraseña de administrador no es correcta.'], 422);
        }

        $pdo = DB::connection()->getPdo();
        $base = DB::connection()->getDatabaseName();
        // Solo las tablas de ESTA base (el servidor puede tener otras bases)
        $tablas = collect(DB::select('SHOW FULL TABLES WHERE Table_type = ?', ['BASE TABLE']))
            ->map(fn ($fila) => array_values((array) $fila)[0])
            ->reject(fn ($t) => in_array($t, self::SIN_RESPALDO, true))
            ->values();

        $ahora = now(config('app.zona_local'));
        $nombre = 'respaldo-cafetrace-'.$ahora->format('Y-m-d-Hi').'.sql';

        Auditoria::registrar($admin->id, null, 'descargar_respaldo', 'Descargó una copia de seguridad completa de la base de datos ('.$tablas->count().' tablas).');

        return response()->streamDownload(function () use ($pdo, $base, $tablas, $ahora) {
            echo "-- Copia de seguridad de CaféTrace Bolivia\n";
            echo "-- Base: {$base} · Generada: {$ahora->format('d/m/Y H:i')} (hora de Bolivia)\n";
            echo "-- Para restaurar: importar este archivo en MySQL (reemplaza las tablas).\n\n";
            echo "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";
            foreach ($tablas as $tabla) {
                $crear = (array) DB::selectOne("SHOW CREATE TABLE `{$tabla}`");
                echo "DROP TABLE IF EXISTS `{$tabla}`;\n".array_values($crear)[1].";\n";
                DB::table($tabla)->orderByRaw('1')->chunk(300, function ($filas) use ($pdo, $tabla) {
                    $columnas = '`'.implode('`, `', array_keys((array) $filas->first())).'`';
                    $valores = $filas->map(function ($fila) use ($pdo) {
                        return '('.implode(', ', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), (array) $fila)).')';
                    })->implode(",\n");
                    echo "INSERT INTO `{$tabla}` ({$columnas}) VALUES\n{$valores};\n";
                });
                echo "\n";
            }
            echo "SET FOREIGN_KEY_CHECKS=1;\n";
        }, $nombre, ['Content-Type' => 'application/sql; charset=utf-8']);
    }
}
