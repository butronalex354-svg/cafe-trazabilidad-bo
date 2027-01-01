<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\TransformsRequest;

/**
 * Quita de todo lo que llega lo que ninguna persona escribe: el byte nulo y
 * las letras mal codificadas. La base de datos las rechaza, y sin esto
 * terminaban en un error del sistema en vez de un mensaje normal.
 */
class LimpiarTexto extends TransformsRequest
{
    protected function transform($key, $value)
    {
        return is_string($value) ? str_replace("\0", '', mb_scrub($value, 'UTF-8')) : $value;
    }
}
