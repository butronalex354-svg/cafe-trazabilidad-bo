<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Documento de exportacion de un lote (fitosanitario de SENASAG, certificado
 * de origen de SENAVEX, declaracion de la Aduana Nacional u otro).
 * La ruta del archivo no se muestra nunca: se descarga por el controlador.
 */
class DocumentoExportacion extends Model
{
    protected $table = 'documento_exportacion';

    public const TIPOS = [
        'fitosanitario' => 'Certificado fitosanitario',
        'certificado_origen' => 'Certificado de origen',
        'declaracion_aduana' => 'Declaración de exportación',
        'otro' => 'Otro documento',
    ];

    protected $fillable = [
        'cosecha_id',
        'tipo',
        'nombre',
        'entidad',
        'numero',
        'fecha_emision',
        'archivo',
        'nombre_archivo',
        'publico',
    ];

    protected $hidden = ['archivo'];

    protected $casts = [
        'fecha_emision' => 'date:Y-m-d',
        'publico' => 'boolean',
    ];

    public function cosecha(): BelongsTo
    {
        return $this->belongsTo(Cosecha::class, 'cosecha_id');
    }
}
