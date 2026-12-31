<?php

namespace App\Support;

use App\Models\Exportacion;

/**
 * Que va y quien lo lleva: kg, sacos, chofer, placa, empresa, precinto y
 * contenedor. Se llenan al autorizar o despues (casi nunca se sabe todo ese
 * dia). Aqui estan sus reglas y como se nombran en Auditoria.
 */
class DatosDeCarga
{
    public const CAMPOS = [
        'kg' => 'Kilos que se mandan',
        'sacos' => 'Sacos',
        'transportista' => 'Empresa de transporte',
        'chofer_nombre' => 'Chofer',
        'placa' => 'Placa del camión',
        'precinto' => 'Número de precinto',
        'numero_guia' => 'Número de contenedor',
        'enlace_seguimiento' => 'Enlace de la naviera',
    ];

    public static function reglas(): array
    {
        return [
            'kg' => 'nullable|numeric|min:0.1|max:1000000',
            'sacos' => 'nullable|integer|min:1|max:100000',
            'chofer_nombre' => 'nullable|string|max:120',
            'placa' => 'nullable|string|max:20',
            'transportista' => 'nullable|string|max:120',
            'precinto' => 'nullable|string|max:60',
            'numero_guia' => 'nullable|string|max:80',
            'enlace_seguimiento' => 'nullable|url:http,https|max:500',
        ];
    }

    public static function mensajes(): array
    {
        return [
            'kg.min' => 'Los kilos tienen que ser más de 0.',
            'kg.numeric' => 'Los kilos tienen que ser un número.',
            'sacos.integer' => 'Los sacos tienen que ser un número entero.',
            'sacos.min' => 'Tiene que ir al menos 1 saco.',
            'enlace_seguimiento.url' => 'El enlace de seguimiento tiene que ser una dirección web (https://...).',
        ];
    }

    /** Vacio = null; la placa y el precinto siempre en mayusculas y sin espacios de mas. */
    public static function limpiar(array $datos): array
    {
        $limpio = [];
        foreach (array_keys(self::CAMPOS) as $campo) {
            if (! array_key_exists($campo, $datos)) {
                continue;
            }
            $v = is_string($datos[$campo]) ? trim(preg_replace('/\s+/u', ' ', $datos[$campo])) : $datos[$campo];
            $limpio[$campo] = $v === '' ? null : (in_array($campo, ['placa', 'precinto'], true) && $v !== null ? mb_strtoupper($v) : $v);
        }

        return $limpio;
    }

    public static function mostrar(string $campo, mixed $valor): string
    {
        if ($valor === null || $valor === '') {
            return 'Sin dato';
        }

        return $campo === 'kg' ? rtrim(rtrim(number_format((float) $valor, 2, ',', '.'), '0'), ',') . ' kg' : (string) $valor;
    }

    /** Lo que se cargo, para Auditoria (al autorizar) */
    public static function valores(Exportacion $x, array $campos): array
    {
        $lista = [];
        foreach ($campos as $campo) {
            if ($x->$campo !== null && $x->$campo !== '') {
                $lista[] = ['campo' => self::CAMPOS[$campo], 'valor' => self::mostrar($campo, $x->$campo)];
            }
        }

        return $lista;
    }
}
