<?php

namespace App\Services\Entrega;

use App\Models\Auditoria;
use App\Models\Cosecha;
use App\Models\FotoEntrega;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Guardar y mostrar las fotos de la entrega, igual para quien las suba: el
 * comprador, la cooperativa o el chofer (con su enlace, sin cuenta).
 *
 * Van al disco "public" porque en Railway solo esa carpeta es permanente,
 * con un nombre al azar que no se muestra (como los documentos).
 */
class FotosDeEntrega
{
    public const CARPETA = 'documentos_privados/entregas';

    private const QUIEN = [
        'comprador' => 'El comprador subió',
        'cooperativa' => 'Subió',
        'chofer' => 'El chofer subió',
    ];

    public function guardar(Request $request, Cosecha $cosecha, string $quien): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'foto' => 'required|file|mimes:jpg,jpeg,png,webp|max:5120|dimensions:min_width=50,min_height=50,max_width=10000,max_height=10000',
        ], [
            'foto.required' => self::t('Elige una foto.', 'Choose a photo.'),
            'foto.file' => self::t('Elige una foto.', 'Choose a photo.'),
            'foto.mimes' => self::t('La foto tiene que ser JPG, PNG o WEBP.', 'The photo must be JPG, PNG or WEBP.'),
            'foto.max' => self::t('La foto pesa más de 5 MB.', 'The photo is larger than 5 MB.'),
            'foto.uploaded' => self::t('La foto es demasiado grande para subirla.', 'The photo is too large to upload.'),
            'foto.dimensions' => self::t('Ese archivo no es una foto que se pueda mostrar.', 'That file is not a photo we can show.'),
        ]);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        if (FotoEntrega::where('cosecha_id', $cosecha->id)->where('subida_por', $quien)->count() >= FotoEntrega::MAXIMO) {
            return response()->json(['message' => self::t(
                'Ya hay ' . FotoEntrega::MAXIMO . ' fotos: es el máximo.',
                'There are already ' . FotoEntrega::MAXIMO . ' photos, which is the maximum.'
            )], 422);
        }

        $archivo = $request->file('foto');
        $foto = FotoEntrega::create([
            'cosecha_id' => $cosecha->id,
            'subida_por' => $quien,
            'archivo' => $archivo->storeAs(self::CARPETA, Str::random(40) . '.' . $archivo->extension(), 'public'),
            'created_at' => now(),
        ]);

        Auditoria::registrar($request->user()?->id, null, 'foto_entrega',
            self::QUIEN[$quien] . " una foto de la entrega del lote {$cosecha->codigo_trazabilidad}.",
            ['lote' => $cosecha->codigo_trazabilidad]);

        return response()->json($foto, 201);
    }

    public function mostrar(?FotoEntrega $foto)
    {
        if (! $foto || ! Storage::disk('public')->exists($foto->archivo)) {
            return response()->json(['message' => self::t('Esa foto ya no está.', 'That photo is no longer available.')], 404);
        }

        return Storage::disk('public')->response($foto->archivo, null, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function borrar(Request $request, ?FotoEntrega $foto): JsonResponse
    {
        if (! $foto) {
            return response()->json(['message' => self::t('Esa foto ya no está.', 'That photo is no longer available.')], 404);
        }
        $lote = $foto->cosecha?->codigo_trazabilidad;
        $foto->delete();

        Auditoria::registrar($request->user()->id, null, 'eliminar_foto_entrega',
            "Eliminó una foto de la entrega del lote {$lote}.", ['lote' => $lote]);

        return response()->json(['message' => self::t('Foto eliminada.', 'Photo deleted.')]);
    }

    /** En ingles solo al comprador: las pantallas de los demas estan en español */
    private static function t(string $es, string $en): string
    {
        return request()->header('X-Idioma') === 'en' && request()->user()?->rol === 'comprador' ? $en : $es;
    }
}
