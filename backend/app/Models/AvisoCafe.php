<?php

namespace App\Models;

use App\Support\AvisosComprador;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * "Avisame cuando haya cafe asi": el comprador guarda los filtros del
 * catalogo y, cuando el Verificador aprueba un lote que coincide, le llega
 * un aviso (campana y correo).
 */
class AvisoCafe extends Model
{
    protected $table = 'aviso_cafe';

    /** Los filtros del catalogo que se pueden guardar */
    public const FILTROS = ['buscar', 'departamento', 'proceso', 'variedad', 'puntaje_min', 'altitud_min', 'certificacion'];

    public const MAXIMO_POR_COMPRADOR = 10;

    protected $fillable = ['comprador_id', 'filtros', 'activo'];

    protected $casts = [
        'filtros' => 'array',
        'activo' => 'boolean',
    ];

    public function comprador(): BelongsTo
    {
        return $this->belongsTo(Comprador::class, 'comprador_id');
    }

    public function lotes(): HasMany
    {
        return $this->hasMany(AvisoCafeLote::class, 'aviso_cafe_id');
    }

    /**
     * El lote cumple todos los filtros del aviso. La cosecha debe venir con
     * parcela, parcela.productor.certificaciones y controlesCalidad.
     */
    public function coincide(Cosecha $c): bool
    {
        $f = $this->filtros ?? [];
        $parcela = $c->parcela;

        if (! empty($f['departamento']) && $parcela?->departamento !== $f['departamento']) {
            return false;
        }
        if (! empty($f['proceso']) && $c->tipo_proceso !== $f['proceso']) {
            return false;
        }
        if (! empty($f['variedad']) && $c->variedad_cafe !== $f['variedad']) {
            return false;
        }
        if (! empty($f['altitud_min']) && (int) ($parcela?->altitud_msnm ?? 0) < (int) $f['altitud_min']) {
            return false;
        }
        if (! empty($f['puntaje_min'])) {
            $mejor = $c->controlesCalidad->max('puntaje_taza');
            if ($mejor === null || (float) $mejor < (float) $f['puntaje_min']) {
                return false;
            }
        }
        if (! empty($f['certificacion'])) {
            $tiene = ($parcela?->productor?->certificaciones ?? collect())
                ->contains(fn (Certificacion $cert) => $cert->tipo === $f['certificacion'] && $cert->vigente);
            if (! $tiene) {
                return false;
            }
        }
        if (! empty($f['buscar'])) {
            $texto = mb_strtolower(trim($f['buscar']));
            $donde = mb_strtolower(implode(' ', array_filter([
                $c->codigo_trazabilidad, $c->variedad_cafe,
                $parcela?->comunidad, $parcela?->municipio, $parcela?->provincia, $parcela?->departamento,
                $parcela?->productor?->nombre_completo,
            ])));
            if (! str_contains($donde, $texto)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Un lote acaba de ser verificado: avisa a los compradores cuyos avisos
     * coinciden (uno por comprador aunque le coincidan varios). Nunca hace
     * fallar la verificacion.
     */
    public static function revisarLoteNuevo(int $cosechaId): void
    {
        try {
            $cosecha = Cosecha::with(['parcela.productor.certificaciones', 'controlesCalidad', 'inventario'])->find($cosechaId);
            if (! $cosecha) {
                return;
            }

            $avisados = [];
            $avisos = self::where('activo', true)
                ->whereHas('comprador.usuario', fn ($q) => $q->where('rol', 'comprador')->where('estado', 'aprobado'))
                ->with('comprador.usuario')
                ->get();

            foreach ($avisos as $aviso) {
                if (! $aviso->coincide($cosecha)) {
                    continue;
                }
                $nuevo = DB::table('aviso_cafe_lote')->insertOrIgnore([
                    'aviso_cafe_id' => $aviso->id,
                    'cosecha_id' => $cosecha->id,
                    'created_at' => now(),
                ]);
                if ($nuevo && ! isset($avisados[$aviso->comprador_id])) {
                    $avisados[$aviso->comprador_id] = true;
                    AvisosComprador::enviar($aviso->comprador, 'cafe_nuevo', AvisosComprador::datosLote($cosecha));
                }
            }
        } catch (\Throwable $e) {
            Log::warning("No se pudieron revisar los avisos de cafe del lote #{$cosechaId}: " . $e->getMessage());
        }
    }
}
