<?php

namespace App\Support;

use App\Models\ControlCalidad;
use App\Models\Cosecha;
use App\Models\EtapaProcesamiento;
use App\Models\Inventario;
use App\Models\Parcela;
use App\Models\User;
use App\Models\Verificacion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Textos de la Auditoria que entiende cualquier persona.
 *
 * Antes se guardaba "Se creó el registro #9 en la tabla etapaprocesamiento";
 * ahora queda "Registró la etapa Despulpado del lote LOTE-20261202-CYCD con
 * fecha 27/12/2026" y, en "datos", el lote y lo que cambio (antes -> despues)
 * para el boton "Ver" de la pantalla de Auditoria.
 *
 * Las entradas viejas (sin "datos") no se modifican en la base: se traducen
 * al mostrarlas (ver legible()).
 */
class AuditoriaLegible
{
    /** Nombre de cada campo tal como lo ve la persona. */
    public const CAMPOS = [
        'codigo_trazabilidad' => 'Código del lote',
        'nombre_parcela' => 'Nombre de la parcela',
        'parcela_id' => 'Parcela',
        'cosecha_id' => 'Lote',
        'etapa' => 'Etapa',
        'fecha' => 'Fecha',
        'duracion_horas' => 'Duración (horas)',
        'variedad_cafe' => 'Variedad',
        'cantidad' => 'Cantidad (kg)',
        'rendimiento_kg_ha' => 'Rendimiento (kg/ha)',
        'responsable' => 'Responsable',
        'humedad' => 'Humedad (%)',
        'defectos' => 'Defectos',
        'clasificacion' => 'Clasificación',
        'estado' => 'Estado',
        'cantidad_disponible' => 'Cantidad disponible (kg)',
        'stock_minimo' => 'Stock mínimo (kg)',
        'stock_maximo' => 'Stock máximo (kg)',
        'fecha_actualizacion' => 'Última actualización',
        'fecha_solicitud' => 'Fecha de solicitud',
        'fecha_resolucion' => 'Fecha de resolución',
        'verificador_id' => 'Verificador',
        'ubicacion' => 'Ubicación',
        'poligono' => 'Borde dibujado',
        'tamano_terreno' => 'Tamaño (ha)',
        'tipo_suelo' => 'Tipo de suelo',
        'ph_suelo' => 'pH del suelo',
        'humedad_suelo' => 'Humedad del suelo',
        'fertilidad' => 'Fertilidad',
        'altitud_msnm' => 'Altitud (msnm)',
        'comunidad' => 'Comunidad',
        'municipio' => 'Municipio',
        'provincia' => 'Provincia',
        'departamento' => 'Departamento',
        'deforestacion' => 'Revisión de deforestación',
        'deforestacion_revisada_el' => 'Deforestación revisada el',
        'deforestacion_revisada_por' => 'Deforestación revisada por',
        'tipo_proceso' => 'Tipo de beneficio',
        'kg_pergamino' => 'Peso en pergamino (kg)',
        'kg_oro' => 'Peso en oro (kg)',
        'puntaje_taza' => 'Puntaje de taza (SCA)',
        'notas_cata' => 'Notas de cata',
        'criba' => 'Criba (tamaño del grano)',
        'observaciones' => 'Observaciones',
    ];

    public const ETAPAS = [
        'despulpado' => 'Despulpado', 'fermentacion' => 'Fermentación', 'lavado' => 'Lavado',
        'secado' => 'Secado', 'trillado' => 'Trillado', 'tostado' => 'Tostado', 'envasado' => 'Envasado', 'embalaje' => 'Embalaje',
    ];

    public const ESTADOS_ENVIO = [
        'listo_transporte' => 'Listo para transporte', 'en_transito' => 'En tránsito',
        'en_aduana' => 'En aduana', 'entregado' => 'Entregado al comprador',
    ];

    private const VALORES = [
        'etapa' => self::ETAPAS,
        'clasificacion' => ['primera' => 'Primera', 'segunda' => 'Segunda', 'tercera' => 'Tercera', 'exportacion' => 'Exportación'],
        'tipo_proceso' => ['lavado' => 'Lavado', 'natural' => 'Natural', 'honey' => 'Honey'],
        'deforestacion' => ['sin_deforestacion' => 'Sin deforestación después de 2020', 'con_deforestacion' => 'Con deforestación después de 2020'],
    ];

    private const ESTADOS = [
        'verificacion' => ['pendiente' => 'Pendiente', 'observado' => 'Observado', 'verificado' => 'Verificado', 'rechazado' => 'Rechazado'],
        'inventario' => ['en_proceso' => 'En proceso', 'terminado' => 'Terminado', 'exportado' => 'Exportado'],
    ];

    private const MODELOS = [
        'parcela' => Parcela::class,
        'cosecha' => Cosecha::class,
        'verificacion' => Verificacion::class,
        'inventario' => Inventario::class,
        'controlcalidad' => ControlCalidad::class,
        'etapaprocesamiento' => EtapaProcesamiento::class,
    ];

    /** Como se nombra algo que ya no existe (se elimino despues). */
    private const UNO = [
        'parcela' => 'una parcela',
        'cosecha' => 'un lote',
        'verificacion' => 'una solicitud de verificación',
        'inventario' => 'un registro de inventario',
        'controlcalidad' => 'un control de calidad',
        'etapaprocesamiento' => 'una etapa de procesamiento',
    ];

    /** Filtro "Tipo" de la pantalla de Auditoria. */
    public const TIPOS = [
        'cuentas' => ['crear_usuario', 'aprobar_usuario', 'rechazar_usuario', 'desactivar_usuario', 'reactivar_usuario',
            'restablecer_password', 'pedir_password', 'recuperar_admin', 'crear_password_propia', 'eliminar_usuario', 'editar_cuenta', 'cambiar_rol'],
        'lotes' => ['parcela', 'cosecha', 'inventario'],
        'procesamiento' => ['etapaprocesamiento', 'controlcalidad'],
        'verificacion' => ['verificacion'],
        'exportacion' => ['autorizar_exportacion', 'corregir_transporte', 'agregar_estado_envio', 'atender_reclamo', 'enlace_chofer', 'quitar_enlace_chofer',
            'subir_documento', 'eliminar_documento', 'cafe_recibido', 'deshacer_recibido', 'foto_entrega', 'eliminar_foto_entrega',
            'datos_carga', 'chofer_acepto'],
        'compras' => ['pedir_lote', 'cancelar_pedido', 'responder_pedido', 'cerrar_pedido', 'asignar_comprador'],
        'respaldos' => ['descargar_respaldo'],
    ];

    private static array $memoria = [];

    /**
     * Para el observer: [descripcion, datos] de algo que se creo, edito o elimino.
     */
    public static function describir(Model $m, string $accion): array
    {
        self::olvidar();
        $tabla = $m->getTable();
        $lote = self::codigoLote($m);
        $datos = array_filter([
            'tabla' => $tabla,
            'registro_id' => $m->getKey(),
            'lote' => $lote,
            'parcela' => $m instanceof Parcela ? $m->nombre_parcela : null,
        ]);

        $cambios = [];
        if ($accion === 'actualizar') {
            foreach ($m->getChanges() as $campo => $nuevo) {
                if (! isset(self::CAMPOS[$campo])) {
                    continue;
                }
                $cambios[] = [
                    'campo' => self::CAMPOS[$campo],
                    'antes' => self::valor($tabla, $campo, $m->getOriginal($campo)),
                    'despues' => self::valor($tabla, $campo, $m->getAttribute($campo)),
                ];
            }
            $datos['cambios'] = $cambios;
        } else {
            $datos['valores'] = self::valores($m);
        }

        return [self::frase($m, $tabla, $accion, $lote, $cambios), $datos];
    }

    /**
     * Para mostrar: las entradas nuevas ya vienen claras; las viejas
     * ("Se creó el registro #9 en la tabla ...") se traducen aca.
     */
    public static function legible(string $accion, string $descripcion, ?array $datos): array
    {
        if ($datos) {
            return [$descripcion, $datos];
        }

        if (preg_match('/^(crear|actualizar|eliminar)_(\w+)$/', $accion, $a)
            && isset(self::MODELOS[$a[2]])
            && preg_match('/#(\d+)/', $descripcion, $n)) {
            return self::legado($a[1], $a[2], (int) $n[1], $descripcion);
        }

        // Envios viejos guardaban el estado en clave: "listo_transporte".
        $texto = preg_replace_callback(
            '/"(' . implode('|', array_keys(self::ESTADOS_ENVIO)) . ')"/',
            fn ($e) => '"' . self::ESTADOS_ENVIO[$e[1]] . '"',
            $descripcion
        );
        $datos = preg_match('/LOTE-\d{8}-[A-Z0-9]+/', $texto, $l) ? ['lote' => $l[0]] : null;

        return [$texto, $datos];
    }

    public static function filtrarTipo(Builder $q, string $tipo): void
    {
        $acciones = [];
        foreach (self::TIPOS[$tipo] ?? [] as $item) {
            if (isset(self::MODELOS[$item])) {
                foreach (['crear', 'actualizar', 'eliminar'] as $verbo) {
                    $acciones[] = "{$verbo}_{$item}";
                }
            } else {
                $acciones[] = $item;
            }
        }
        $q->whereIn('accion', $acciones);
    }

    public static function lista(array $partes): string
    {
        $partes = array_values($partes);
        if (count($partes) <= 1) {
            return $partes[0] ?? '';
        }
        $ultima = array_pop($partes);

        return implode(', ', $partes) . ' y ' . $ultima;
    }

    // ---------------------------------------------------------------------

    private static function frase(Model $m, string $tabla, string $accion, ?string $lote, array $cambios): string
    {
        $delLote = $lote ? " del lote {$lote}" : '';
        $fecha = isset($m->fecha) ? self::valor($tabla, 'fecha', $m->fecha) : null;

        if ($accion === 'crear') {
            switch ($tabla) {
                case 'parcela':
                    return 'Registró la parcela "' . $m->nombre_parcela . '".';
                case 'cosecha':
                    $parcela = self::valor($tabla, 'parcela_id', $m->parcela_id);
                    return "Registró el lote {$lote}: " . self::valor($tabla, 'cantidad', $m->cantidad)
                        . " kg de {$m->variedad_cafe}, parcela {$parcela}.";
                case 'etapaprocesamiento':
                    return 'Registró la etapa ' . self::valor($tabla, 'etapa', $m->etapa) . "{$delLote} con fecha {$fecha}"
                        . ($m->duracion_horas ? ' (duró ' . self::valor($tabla, 'duracion_horas', $m->duracion_horas) . ' h)' : '') . '.';
                case 'controlcalidad':
                    $extras = array_filter([
                        $m->humedad !== null ? 'humedad ' . self::valor($tabla, 'humedad', $m->humedad) . ' %' : null,
                        $m->defectos !== null ? self::valor($tabla, 'defectos', $m->defectos) . ' defectos' : null,
                        $m->clasificacion ? 'clasificación ' . self::valor($tabla, 'clasificacion', $m->clasificacion) : null,
                    ]);
                    return "Registró un control de calidad{$delLote} con fecha {$fecha}"
                        . ($extras ? ' (' . implode(', ', $extras) . ')' : '') . '.';
                case 'verificacion':
                    return "Pidió la verificación{$delLote}.";
                case 'inventario':
                    return ($lote ? "El lote {$lote} entró" : 'Entró un lote') . ' al inventario con '
                        . self::valor($tabla, 'cantidad_disponible', $m->cantidad_disponible) . ' kg.';
            }

            return 'Registró ' . self::nombreDe($m, $tabla, $lote) . '.';
        }

        $nombre = self::nombreDe($m, $tabla, $lote);

        if ($accion === 'eliminar') {
            return "Eliminó {$nombre}.";
        }

        // Verificacion: lo importante es a que estado paso.
        if ($tabla === 'verificacion' && $m->wasChanged('estado')) {
            return "Marcó la verificación{$delLote} como " . self::valor($tabla, 'estado', $m->estado) . '.';
        }

        $verbo = $tabla === 'inventario' ? 'Actualizó' : 'Editó';

        return "{$verbo} {$nombre}" . self::resumen($cambios) . '.';
    }

    /** "(Fecha: 27/12/2026 → 02/12/2026)" o "(cambió Fecha, Responsable y Observaciones)". */
    private static function resumen(array $cambios): string
    {
        if (! $cambios) {
            return '';
        }

        $cortos = count($cambios) <= 2 && collect($cambios)
            ->every(fn ($c) => mb_strlen($c['antes'] . $c['despues']) <= 40);

        if ($cortos) {
            return ' (' . implode('; ', array_map(fn ($c) => "{$c['campo']}: {$c['antes']} → {$c['despues']}", $cambios)) . ')';
        }

        return ' (cambió ' . self::lista(array_column($cambios, 'campo')) . ')';
    }

    private static function nombreDe(Model $m, string $tabla, ?string $lote): string
    {
        $delLote = $lote ? " del lote {$lote}" : '';

        return match ($tabla) {
            'parcela' => 'la parcela "' . $m->nombre_parcela . '"',
            'cosecha' => "el lote {$lote}",
            'etapaprocesamiento' => 'la etapa ' . self::valor($tabla, 'etapa', $m->etapa) . $delLote,
            'controlcalidad' => 'el control de calidad del ' . self::valor($tabla, 'fecha', $m->fecha) . $delLote,
            'verificacion' => "la verificación{$delLote}",
            'inventario' => "el inventario{$delLote}",
            default => self::UNO[$tabla] ?? 'un registro',
        };
    }

    private static function legado(string $verbo, string $tabla, int $id, string $descripcion): array
    {
        $campos = preg_match('/\[([^\]]*)\]/', $descripcion, $c)
            ? array_values(array_filter(array_map(fn ($x) => self::CAMPOS[trim($x)] ?? null, explode(',', $c[1]))))
            : [];
        $cambio = $campos ? ' (cambió ' . self::lista($campos) . ')' : '';
        $modelo = $verbo === 'eliminar' ? null : self::buscar(self::MODELOS[$tabla], $id);
        $datos = ['tabla' => $tabla, 'registro_id' => $id, 'anterior' => true];

        if ($campos) {
            $datos['campos'] = $campos;
        }

        if ($modelo) {
            $lote = self::codigoLote($modelo);
            $nombre = self::nombreDe($modelo, $tabla, $lote);
            if ($tabla === 'controlcalidad' && $verbo === 'crear') {
                $nombre = 'un control de calidad' . ($lote ? " del lote {$lote}" : '');
            }
            if ($tabla === 'verificacion' && $verbo === 'crear') {
                $texto = 'Pidió la verificación' . ($lote ? " del lote {$lote}" : '') . '.';
            } else {
                $texto = ($verbo === 'crear' ? 'Registró ' : ($tabla === 'inventario' ? 'Actualizó ' : 'Editó ')) . $nombre . ($verbo === 'crear' ? '' : $cambio) . '.';
            }

            return [$texto, array_filter($datos + ['lote' => $lote])];
        }

        $uno = self::UNO[$tabla];
        $texto = match ($verbo) {
            'crear' => "Registró {$uno} que después se eliminó.",
            'actualizar' => "Editó {$uno} que después se eliminó{$cambio}.",
            default => "Eliminó {$uno}.",
        };

        return [$texto, $datos];
    }

    private static function valores(Model $m): array
    {
        $tabla = $m->getTable();
        $atributos = $m->getAttributes();
        $valores = [];

        foreach (self::CAMPOS as $campo => $etiqueta) {
            if (! array_key_exists($campo, $atributos) || $atributos[$campo] === null || $atributos[$campo] === '') {
                continue;
            }
            $valores[] = ['campo' => $etiqueta, 'valor' => self::valor($tabla, $campo, $m->getAttribute($campo))];
        }

        return $valores;
    }

    private static function valor(string $tabla, string $campo, mixed $v): string
    {
        if ($v === null || $v === '' || $v === []) {
            return $campo === 'poligono' ? 'sin borde' : '—';
        }

        if ($campo === 'poligono') {
            $puntos = is_array($v) ? $v : json_decode((string) $v, true);
            return 'dibujado (' . (is_array($puntos) ? count($puntos) : 0) . ' puntos)';
        }
        if ($campo === 'estado') {
            return self::ESTADOS[$tabla][$v] ?? (string) $v;
        }
        if (isset(self::VALORES[$campo])) {
            return self::VALORES[$campo][$v] ?? (string) $v;
        }
        if ($campo === 'parcela_id') {
            return '"' . (self::buscar(Parcela::class, (int) $v)?->nombre_parcela ?? "#{$v}") . '"';
        }
        if ($campo === 'cosecha_id') {
            return self::buscar(Cosecha::class, (int) $v)?->codigo_trazabilidad ?? "#{$v}";
        }
        if ($campo === 'verificador_id') {
            return self::buscar(User::class, (int) $v)?->nombre ?? "#{$v}";
        }
        if ($v instanceof \DateTimeInterface) {
            return Carbon::instance($v)->setTimezone(config('app.zona_local'))->format('d/m/Y H:i');
        }
        if (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}( 00:00:00)?$/', $v)) {
            return Carbon::createFromFormat('Y-m-d', substr($v, 0, 10))->format('d/m/Y');
        }
        if (is_bool($v)) {
            return $v ? 'Sí' : 'No';
        }
        if (is_numeric($v) && ! preg_match('/^0\d/', (string) $v)) {
            return (string) ($v + 0); // "300.00" -> "300", "11.50" -> "11.5"
        }
        if (is_array($v)) {
            return json_encode($v, JSON_UNESCAPED_UNICODE);
        }

        return (string) $v;
    }

    private static function codigoLote(Model $m): ?string
    {
        if ($m instanceof Cosecha) {
            return $m->codigo_trazabilidad;
        }
        $cosechaId = $m->getAttribute('cosecha_id');

        return $cosechaId ? self::buscar(Cosecha::class, (int) $cosechaId)?->codigo_trazabilidad : null;
    }

    /** find() con memoria: una pagina de la auditoria repite los mismos lotes. */
    private static function buscar(string $clase, int $id): ?Model
    {
        $clave = "{$clase}#{$id}";
        if (! array_key_exists($clave, self::$memoria)) {
            if (count(self::$memoria) > 500) {
                self::$memoria = [];
            }
            self::$memoria[$clave] = $clase::find($id);
        }

        return self::$memoria[$clave];
    }

    /** Se limpia antes de cada uso (por si un lote se elimino o se reusa un id). */
    public static function olvidar(): void
    {
        self::$memoria = [];
    }
}
