<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Cosecha;
use App\Models\Exportacion;
use App\Models\PosicionEnvio;
use App\Services\Entrega\FotosDeEntrega;
use App\Services\Rutas\EstimadorLlegada;
use App\Services\Rutas\Geo;
use App\Services\Viaje\PasosViaje;
use App\Services\Viaje\PlanViaje;
use App\Services\Viaje\UbicacionPublica;
use App\Services\Viaje\VigilanteViaje;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use OpenApi\Attributes as OA;

/**
 * Seguimiento del envio en vivo, como en Google Maps:
 * - el chofer abre un enlace en su celular (sin cuenta) y su GPS se manda
 *   solo cada pocos minutos; sin señal los guarda y los manda despues;
 * - el Administrador y el comprador del lote ven donde esta el camion, el
 *   camino que falta, la llegada estimada y cada paso con su prueba;
 * - la pagina publica del QR solo dice "cerca de Oruro" (UbicacionPublica).
 */
class SeguimientoController extends Controller
{
    public function __construct(private EstimadorLlegada $estimador, private PlanViaje $plan, private PasosViaje $pasos)
    {
    }

    #[OA\Get(
        path: '/trazabilidad/{codigo}/seguimiento',
        summary: 'Cerca de qué ciudad está el lote y qué día llega (público, sin login)',
        description: 'Nunca da el punto exacto ni el recorrido del GPS: se corre al centro de la ciudad más cercana.',
        tags: ['Trazabilidad pública'],
        parameters: [new OA\Parameter(name: 'codigo', in: 'path', required: true, schema: new OA\Schema(type: 'string'))],
        responses: [
            new OA\Response(response: 200, description: '{ aproximado: true, estimacion, viaje }'),
            new OA\Response(response: 404, description: 'No existe un lote con ese código'),
        ]
    )]
    public function porCodigo(string $codigo, UbicacionPublica $publica)
    {
        $cosecha = Cosecha::with(['parcela', 'exportacion', 'envios'])->where('codigo_trazabilidad', $codigo)->first();
        if (! $cosecha) {
            return response()->json(['message' => 'No se encontró ningún lote con ese código.'], 404);
        }

        $posicion = $publica->posicion($cosecha);
        $estimacion = $this->estimador->estimar($cosecha, $posicion);
        $viaje = $this->viaje($cosecha, $estimacion);

        return response()->json([
            'aproximado' => true,
            'recorrido_gps' => [],
            'ultima_posicion_gps' => null,
            'estimacion' => $estimacion,
            'viaje' => $publica->sinHoras($viaje, $posicion),
        ]);
    }

    #[OA\Get(
        path: '/comprador/compras/{id}/seguimiento',
        summary: 'Dónde está mi compra ahora (punto exacto), cuándo llega y cada paso con su prueba',
        tags: ['Comprador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID del lote')],
        responses: [new OA\Response(response: 200, description: '{ recorrido_gps, ultima_posicion_gps, estimacion, viaje }'), new OA\Response(response: 404, description: 'No es un lote tuyo')]
    )]
    public function porCompra(Request $request, int $id)
    {
        $cosecha = Cosecha::with(['parcela', 'exportacion', 'envios', 'fotosEntrega'])
            ->whereHas('exportacion', fn ($q) => $q->where('comprador_id', $request->user()->comprador?->id ?? 0))
            ->find($id);
        if (! $cosecha) {
            $enIngles = $request->header('X-Idioma') === 'en';

            return response()->json(['message' => $enIngles ? 'That lot is not one of your purchases.' : 'Ese lote no es una compra tuya.'], 404);
        }

        return response()->json($this->datos($cosecha));
    }

    #[OA\Get(
        path: '/administrador/lotes/{id}/seguimiento',
        summary: 'Dónde está el lote ahora y cuándo llega (Administrador)',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: '{ recorrido_gps, ultima_posicion_gps, estimacion, viaje, medio_sugerido }')]
    )]
    public function porLote(int $id)
    {
        $cosecha = Cosecha::with(['parcela', 'exportacion', 'envios', 'fotosEntrega'])->findOrFail($id);

        return response()->json($this->datos($cosecha) + ['medio_sugerido' => $this->estimador->medioSugerido($cosecha)]);
    }

    private function datos(Cosecha $cosecha): array
    {
        $posiciones = $cosecha->posiciones()->orderBy('registrado_en')->orderBy('id')->get();
        $ultima = $posiciones->last();
        $zona = config('app.zona_local');
        $estimacion = $this->estimador->estimar($cosecha);

        return [
            'recorrido_gps' => Geo::simplificar($posiciones->map(fn ($p) => [$p->lat, $p->lng])->all(), 500),
            'ultima_posicion_gps' => $ultima ? [
                'lat' => $ultima->lat,
                'lng' => $ultima->lng,
                'precision_m' => $ultima->precision_m,
                'velocidad_kmh' => $ultima->velocidad_kmh,
                'hora' => $ultima->registrado_en->copy()->setTimezone($zona)->toIso8601String(),
            ] : null,
            'estimacion' => $estimacion,
            'viaje' => $this->viaje($cosecha, $estimacion, $posiciones),
        ];
    }

    private function viaje(Cosecha $cosecha, ?array $estimacion, $posiciones = null): ?array
    {
        return $this->pasos->de($cosecha, $this->plan->de($cosecha), $estimacion,
            $posiciones ?? $cosecha->posiciones()->orderBy('registrado_en')->orderBy('id')->get());
    }

    // ---------- Enlace del chofer (lo crea el Administrador) ----------

    #[OA\Post(
        path: '/administrador/lotes/{id}/enlace-chofer',
        summary: 'Crea (o cambia) el enlace para que el chofer comparta su GPS',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: '{ token }'), new OA\Response(response: 422, description: 'El lote no fue exportado o ya se entregó')]
    )]
    public function crearEnlaceChofer(Request $request, int $id)
    {
        $cosecha = Cosecha::with(['exportacion', 'envios'])->findOrFail($id);
        if (! $cosecha->exportacion) {
            return response()->json(['message' => 'Primero autoriza la exportación de este lote.'], 422);
        }
        if ($cosecha->envios->contains('estado', 'entregado')) {
            return response()->json(['message' => 'Este lote ya fue entregado.'], 422);
        }

        $token = Str::random(40);
        // Enlace nuevo, quizas otro chofer: tiene que aceptar el que lo abra
        $cosecha->exportacion->update(['token_chofer' => $token, 'chofer_acepto_el' => null]);
        // La ruta calculada: con ella se sabe si el camion se sale del camino
        $this->plan->de($cosecha);

        Auditoria::registrar($request->user()->id, null, 'enlace_chofer',
            "Creó el enlace para que el chofer comparta su ubicación en el envío del lote {$cosecha->codigo_trazabilidad}.",
            ['lote' => $cosecha->codigo_trazabilidad]);

        return response()->json(['token' => $token]);
    }

    #[OA\Get(
        path: '/administrador/lotes/{id}/enlace-chofer',
        summary: 'Muestra el enlace del chofer vigente',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: '{ token } o { token: null }')]
    )]
    public function verEnlaceChofer(int $id)
    {
        $exportacion = Exportacion::where('cosecha_id', $id)->firstOrFail();

        return response()->json(['token' => $exportacion->token_chofer]);
    }

    #[OA\Delete(
        path: '/administrador/lotes/{id}/enlace-chofer',
        summary: 'Desactiva el enlace del chofer (deja de recibir su GPS)',
        tags: ['Administrador'],
        security: [['sanctum' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Enlace desactivado')]
    )]
    public function quitarEnlaceChofer(Request $request, int $id)
    {
        $cosecha = Cosecha::with('exportacion')->findOrFail($id);
        $cosecha->exportacion?->update(['token_chofer' => null]);

        Auditoria::registrar($request->user()->id, null, 'quitar_enlace_chofer',
            "Desactivó el enlace del chofer del lote {$cosecha->codigo_trazabilidad}.",
            ['lote' => $cosecha->codigo_trazabilidad]);

        return response()->json(['message' => 'Enlace del chofer desactivado.']);
    }

    // ---------- Lo que usa el celular del chofer (sin cuenta) ----------

    #[OA\Get(
        path: '/chofer/{token}',
        summary: 'Datos del envío para la pantalla del chofer (con su enlace, sin login)',
        tags: ['Trazabilidad pública'],
        parameters: [new OA\Parameter(name: 'token', in: 'path', required: true, schema: new OA\Schema(type: 'string'))],
        responses: [new OA\Response(response: 200, description: 'Lote, destino y lo último enviado'), new OA\Response(response: 404, description: 'Enlace no válido o desactivado')]
    )]
    public function chofer(string $token)
    {
        $cosecha = $this->cosechaDelChofer($token);
        if (! $cosecha) {
            return response()->json(['message' => 'Este enlace ya no funciona. Pide uno nuevo al administrador.'], 404);
        }
        $x = $cosecha->exportacion;
        $ultima = $cosecha->posiciones()->orderByDesc('registrado_en')->first();

        return response()->json([
            'codigo' => $cosecha->codigo_trazabilidad,
            'chofer' => $x->chofer_nombre,
            'placa' => $x->placa,
            // Sin su permiso el celular no manda nada
            'acepto_el' => $x->chofer_acepto_el?->copy()->setTimezone(config('app.zona_local'))->toIso8601String(),
            'dias_gps' => VigilanteViaje::DIAS_GPS,
            // Entregado, o la carga ya quedo en el puerto
            'termino' => $this->estimador->camionTermino($cosecha),
            'destino' => ['ciudad' => $x->ciudad_destino, 'pais' => $x->pais_destino, 'lat' => $x->lat_destino, 'lng' => $x->lng_destino],
            'puerto' => $x->medio_transporte === 'barco' ? ['nombre' => $x->puerto_embarque, 'lat' => $x->lat_puerto, 'lng' => $x->lng_puerto] : null,
            'medio_transporte' => $x->medio_transporte,
            'entregado' => $cosecha->envios->contains('estado', 'entregado'),
            'ultima_posicion' => $ultima ? [
                'lat' => $ultima->lat,
                'lng' => $ultima->lng,
                'hora' => $ultima->registrado_en->copy()->setTimezone(config('app.zona_local'))->toIso8601String(),
            ] : null,
            'estimacion' => $this->estimador->estimar($cosecha),
            // cuantas fotos de la entrega ya mando (no se le vuelven a mostrar)
            'fotos' => $cosecha->fotosEntrega()->where('subida_por', 'chofer')->count(),
        ]);
    }

    #[OA\Post(
        path: '/chofer/{token}/aceptar',
        summary: 'El chofer acepta compartir su ubicación durante este viaje',
        tags: ['Trazabilidad pública'],
        parameters: [new OA\Parameter(name: 'token', in: 'path', required: true, schema: new OA\Schema(type: 'string'))],
        responses: [new OA\Response(response: 200, description: '{ acepto_el }'), new OA\Response(response: 404, description: 'Enlace no válido o desactivado')]
    )]
    public function aceptarChofer(string $token)
    {
        $cosecha = $this->cosechaDelChofer($token);
        if (! $cosecha) {
            return response()->json(['message' => 'Este enlace ya no funciona. Pide uno nuevo al administrador.'], 404);
        }
        $x = $cosecha->exportacion;
        if (! $x->chofer_acepto_el) {
            $x->update(['chofer_acepto_el' => now()]);
            Auditoria::registrar(null, null, 'chofer_acepto',
                'El chofer' . ($x->chofer_nombre ? " {$x->chofer_nombre}" : '') . " aceptó compartir su ubicación en el envío del lote {$cosecha->codigo_trazabilidad}.",
                ['lote' => $cosecha->codigo_trazabilidad]);
        }

        return response()->json(['acepto_el' => $x->chofer_acepto_el->copy()->setTimezone(config('app.zona_local'))->toIso8601String()]);
    }

    #[OA\Post(
        path: '/chofer/{token}/fotos',
        summary: 'El chofer manda una foto de la carga al entregarla (hasta 4)',
        tags: ['Trazabilidad pública'],
        parameters: [new OA\Parameter(name: 'token', in: 'path', required: true, schema: new OA\Schema(type: 'string'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(
            required: ['foto'],
            properties: [new OA\Property(property: 'foto', type: 'string', format: 'binary')]
        ))),
        responses: [
            new OA\Response(response: 201, description: 'Foto guardada'),
            new OA\Response(response: 404, description: 'Enlace no válido o desactivado'),
            new OA\Response(response: 422, description: 'No es una foto, pesa mucho o ya hay 4'),
        ]
    )]
    public function subirFotoChofer(Request $request, string $token, FotosDeEntrega $fotos)
    {
        $cosecha = $this->cosechaDelChofer($token);
        if (! $cosecha) {
            return response()->json(['message' => 'Este enlace ya no funciona. Pide uno nuevo al administrador.'], 404);
        }

        return $fotos->guardar($request, $cosecha, 'chofer');
    }

    #[OA\Post(
        path: '/chofer/{token}/posiciones',
        summary: 'El celular del chofer manda sus puntos GPS (de a uno o varios juntos si estuvo sin señal)',
        tags: ['Trazabilidad pública'],
        parameters: [new OA\Parameter(name: 'token', in: 'path', required: true, schema: new OA\Schema(type: 'string'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['posiciones'],
            properties: [new OA\Property(property: 'posiciones', type: 'array', items: new OA\Items(properties: [
                new OA\Property(property: 'lat', type: 'number'),
                new OA\Property(property: 'lng', type: 'number'),
                new OA\Property(property: 'precision_m', type: 'number', nullable: true),
                new OA\Property(property: 'velocidad_kmh', type: 'number', nullable: true),
                new OA\Property(property: 'registrado_en', type: 'string', format: 'date-time'),
            ]))]
        )),
        responses: [
            new OA\Response(response: 201, description: '{ guardadas, termino }'),
            new OA\Response(response: 404, description: 'Enlace no válido o desactivado'),
            new OA\Response(response: 409, description: 'El chofer todavía no aceptó, o el viaje ya terminó (termino: true)'),
            new OA\Response(response: 422, description: 'Puntos inválidos'),
        ]
    )]
    public function guardarPosiciones(Request $request, string $token, VigilanteViaje $vigilante)
    {
        $cosecha = $this->cosechaDelChofer($token);
        if (! $cosecha) {
            return response()->json(['message' => 'Este enlace ya no funciona. Pide uno nuevo al administrador.'], 404);
        }
        if ($this->estimador->camionTermino($cosecha)) {
            return response()->json(['message' => 'Tu viaje con este lote ya terminó: no hace falta seguir compartiendo la ubicación.', 'termino' => true], 409);
        }
        if (! $cosecha->exportacion->chofer_acepto_el) {
            return response()->json(['message' => 'Primero tienes que aceptar compartir tu ubicación.', 'falta_aceptar' => true], 409);
        }

        $validator = Validator::make($request->all(), [
            'posiciones' => 'required|array|min:1|max:200',
            'posiciones.*.lat' => 'required|numeric|between:-90,90',
            'posiciones.*.lng' => 'required|numeric|between:-180,180',
            'posiciones.*.precision_m' => 'nullable|numeric|min:0|max:100000',
            'posiciones.*.velocidad_kmh' => 'nullable|numeric|min:0|max:300',
            'posiciones.*.registrado_en' => 'required|date',
        ]);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $ahora = now();
        $filas = [];
        // Ya dejo la carga y se va: lo que sigue es su viaje de vuelta, no se guarda
        $meta = $this->estimador->metaDelCamion($cosecha);
        $llego = $vigilante->yaLlego($cosecha);
        $termino = false;
        foreach (collect($request->input('posiciones'))->sortBy(fn ($p) => Carbon::parse($p['registrado_en'])->timestamp) as $p) {
            $hora = Carbon::parse($p['registrado_en'])->setTimezone(config('app.timezone'));
            // Ni del futuro (reloj mal puesto) ni de hace mas de un mes
            if ($hora->greaterThan($ahora->copy()->addMinutes(5)) || $hora->lessThan($ahora->copy()->subDays(30))) {
                continue;
            }
            if ($meta) {
                $falta = Geo::km((float) $p['lat'], (float) $p['lng'], $meta[0], $meta[1]);
                $llego = $llego || $falta <= PasosViaje::KM_LLEGO;
                if ($llego && $falta > 30) {
                    $termino = true;
                    break;
                }
            }
            $filas[] = [
                'cosecha_id' => $cosecha->id,
                'lat' => round((float) $p['lat'], 7),
                'lng' => round((float) $p['lng'], 7),
                'precision_m' => isset($p['precision_m']) ? (int) round($p['precision_m']) : null,
                'velocidad_kmh' => isset($p['velocidad_kmh']) ? round((float) $p['velocidad_kmh'], 1) : null,
                'registrado_en' => $hora->format('Y-m-d H:i:s'),
                'created_at' => $ahora->format('Y-m-d H:i:s'),
            ];
        }
        if ($filas) {
            PosicionEnvio::insert($filas);
        }

        VigilanteViaje::borrarGpsViejo($this->pasos);

        return response()->json(['guardadas' => count($filas), 'termino' => $termino], 201);
    }

    private function cosechaDelChofer(string $token): ?Cosecha
    {
        if (strlen($token) < 30) {
            return null;
        }
        $exportacion = Exportacion::where('token_chofer', $token)->first();

        return $exportacion ? Cosecha::with(['exportacion', 'envios', 'parcela'])->find($exportacion->cosecha_id) : null;
    }
}
