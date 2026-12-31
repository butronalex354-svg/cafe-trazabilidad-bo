<?php

namespace App\Support;

use App\Mail\AvisoComprador;
use App\Models\Comprador;
use App\Models\Cosecha;
use App\Models\PedidoCompra;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Los avisos al comprador, en su idioma (espanol o ingles): el titulo y el
 * texto de cada uno, para la campana y para el correo. Si el correo no se
 * puede mandar (sin SMTP, sin internet) solo queda en el log: nunca hace
 * fallar lo que lo provoco.
 */
class AvisosComprador
{
    /** [titulo, texto, ruta] de cada aviso en los dos idiomas */
    private const TEXTOS = [
        'respondido' => [
            'es' => ['Te respondieron tu pedido', 'Lote :lote: :respuesta', '/comprador/pedidos'],
            'en' => ['The cooperative replied', 'Lot :lote: :respuesta', '/comprador/pedidos'],
        ],
        'ofertado' => [
            'es' => ['Tienes una oferta por tu café', 'Lote :lote: :precio. Entra a "Mis pedidos" para aceptarla.', '/comprador/pedidos'],
            'en' => ['You have an offer for your coffee', 'Lot :lote: :precio. Open "My requests" to accept it.', '/comprador/pedidos'],
        ],
        'cerrado' => [
            'es' => ['Tu pedido se cerró', 'Lote :lote: :respuesta', '/comprador/pedidos'],
            'en' => ['Your request was closed', 'Lot :lote: :respuesta', '/comprador/pedidos'],
        ],
        'vendido' => [
            'es' => ['¡El café es tuyo!', 'El lote :lote ya es tuyo. Sigue su viaje y baja sus documentos en "Mis compras".', '/comprador/compras'],
            'en' => ['The coffee is yours!', 'Lot :lote is yours. Follow its journey and download its documents in "My purchases".', '/comprador/compras'],
        ],
        'vendido_a_otro' => [
            'es' => ['Ese lote ya se vendió', 'El lote :lote se vendió a otro comprador. Mira el café que sigue disponible.', '/comprador'],
            'en' => ['That lot was sold', 'Lot :lote was sold to another buyer. Take a look at the coffee still available.', '/comprador'],
        ],
        'muestra_enviada' => [
            'es' => ['Tu muestra va en camino', 'Lote :lote: :respuesta', '/comprador/pedidos'],
            'en' => ['Your sample is on its way', 'Lot :lote: :respuesta', '/comprador/pedidos'],
        ],
        'muestra_cerrada' => [
            'es' => ['No te podemos mandar la muestra', 'Lote :lote: :respuesta', '/comprador/pedidos'],
            'en' => ["We can't send the sample", 'Lot :lote: :respuesta', '/comprador/pedidos'],
        ],
        'envio_listo_transporte' => [
            'es' => ['Tu café está listo para viajar', 'Lote :lote:lugar', '/comprador/compras'],
            'en' => ['Your coffee is ready to ship', 'Lot :lote:lugar', '/comprador/compras'],
        ],
        'envio_en_transito' => [
            'es' => ['Tu café está en camino', 'Lote :lote:lugar', '/comprador/compras'],
            'en' => ['Your coffee is on its way', 'Lot :lote:lugar', '/comprador/compras'],
        ],
        'envio_en_aduana' => [
            'es' => ['Tu café está en aduana', 'Lote :lote:lugar', '/comprador/compras'],
            'en' => ['Your coffee is in customs', 'Lot :lote:lugar', '/comprador/compras'],
        ],
        'envio_entregado' => [
            'es' => ['Tu café llegó', 'Lote :lote:lugar. Cuando lo revises, dinos en "Mis compras" cómo llegó.', '/comprador/compras'],
            'en' => ['Your coffee has arrived', 'Lot :lote:lugar. Once you check it, tell us in "My purchases" how it arrived.', '/comprador/compras'],
        ],
        'viaje_llego_puerto' => [
            'es' => ['Tu café llegó al puerto', 'Lote :lote · :lugar, según el GPS del chofer. Lo que sigue es el barco.', '/comprador/compras'],
            'en' => ['Your coffee reached the port', "Lot :lote · :lugar, according to the driver's GPS. Next comes the ship.", '/comprador/compras'],
        ],
        'viaje_llego_destino' => [
            'es' => ['El camión ya llegó a tu ciudad', 'Lote :lote · :lugar, según el GPS del chofer. Cuando lo recibas, toca «Ya me llegó».', '/comprador/compras'],
            'en' => ['The truck has reached your city', "Lot :lote · :lugar, according to the driver's GPS. When you receive it, tap \"It arrived\".", '/comprador/compras'],
        ],
        'reclamo_respondido' => [
            'es' => ['La cooperativa respondió tu reclamo', 'Lote :lote: :respuesta', '/comprador/compras'],
            'en' => ['The cooperative answered your claim', 'Lot :lote: :respuesta', '/comprador/compras'],
        ],
        'cafe_nuevo' => [
            'es' => ['Hay café nuevo como el que buscas', ':variedad de :lugar:puntaje. Lote :lote.', '/comprador'],
            'en' => ['New coffee matching your alert', ':variedad from :lugar:puntaje. Lot :lote.', '/comprador'],
        ],
    ];

    private const UNIDADES = [
        'es' => ['qq' => 'por quintal (46 kg)', 'kg' => 'por kg', 'lb' => 'por libra'],
        'en' => ['qq' => 'per quintal (46 kg)', 'kg' => 'per kg', 'lb' => 'per lb'],
    ];

    /** [titulo, texto, ruta] del aviso en el idioma pedido */
    public static function texto(string $clave, string $idioma, array $datos = []): array
    {
        $idioma = $idioma === 'en' ? 'en' : 'es';
        [$titulo, $texto, $ruta] = self::TEXTOS[$clave][$idioma] ?? self::TEXTOS[$clave]['es'];

        // Primero las claves mas largas (":lote" no debe comerse ":lote_x")
        $reemplazos = [];
        foreach ($datos as $k => $v) {
            $reemplazos[':' . $k] = (string) $v;
        }
        uksort($reemplazos, fn ($a, $b) => strlen($b) <=> strlen($a));

        return [strtr($titulo, $reemplazos), trim(strtr($texto, $reemplazos)), $ruta];
    }

    /** Manda el correo del aviso al comprador, en su idioma */
    public static function enviar(?Comprador $comprador, string $clave, array $datos = []): void
    {
        $email = $comprador?->usuario?->email;
        if (! $email) {
            return;
        }

        $idioma = $comprador->idiomaPreferido();
        [$titulo, $texto, $ruta] = self::texto($clave, $idioma, $datos);

        self::mandar($email, new AvisoComprador(
            asunto: "CaféTrace: {$titulo}",
            titulo: $titulo,
            texto: $texto,
            boton: $idioma === 'en' ? 'Open CaféTrace' : 'Abrir CaféTrace',
            url: self::url($ruta),
            idioma: $idioma,
        ));
    }

    /** Correo a todos los administradores (por ejemplo: aceptaron una oferta) */
    public static function aLosAdministradores(string $titulo, string $texto, string $ruta): void
    {
        $correos = User::where('rol', 'administrador')->where('estado', 'aprobado')->pluck('email')->filter();
        foreach ($correos as $email) {
            self::mandar($email, new AvisoComprador(
                asunto: "CaféTrace: {$titulo}",
                titulo: $titulo,
                texto: $texto,
                boton: 'Abrir CaféTrace',
                url: self::url($ruta),
                idioma: 'es',
            ));
        }
    }

    /** Correo a una persona cualquiera (por ejemplo: aceptaron su solicitud de trabajo) */
    public static function aUnaPersona(?string $email, string $titulo, string $texto, string $ruta): void
    {
        if (! $email) {
            return;
        }
        self::mandar($email, new AvisoComprador(
            asunto: "CaféTrace: {$titulo}",
            titulo: $titulo,
            texto: $texto,
            boton: 'Abrir CaféTrace',
            url: self::url($ruta),
            idioma: 'es',
        ));
    }

    private static function mandar(string $email, AvisoComprador $correo): void
    {
        try {
            Mail::to($email)->send($correo);
        } catch (\Throwable $e) {
            Log::warning("No se pudo enviar el correo \"{$correo->titulo}\" a {$email}: " . $e->getMessage());
        }
    }

    /** Direccion de la pantalla en el sistema (el frontend usa rutas con #) */
    public static function url(string $ruta): string
    {
        return rtrim((string) config('services.google.frontend_url', 'http://localhost:9000'), '/') . '/#' . $ruta;
    }

    /** "USD 230 por quintal (46 kg), FOB Arica" */
    public static function precio(PedidoCompra $p, string $idioma = 'es'): string
    {
        if ($p->precio === null) {
            return '';
        }
        $idioma = $idioma === 'en' ? 'en' : 'es';
        $numero = $idioma === 'en'
            ? number_format($p->precio, 2, '.', ',')
            : number_format($p->precio, 2, ',', '.');
        $numero = preg_replace('/[.,]00$/', '', $numero);
        $texto = trim(($p->moneda ?: 'USD') . ' ' . $numero . ' ' . (self::UNIDADES[$idioma][$p->unidad_precio ?? 'qq'] ?? ''));
        if ($p->entrega) {
            $texto .= ', ' . $p->entrega . ($p->lugar_entrega ? ' ' . $p->lugar_entrega : '');
        }

        return $texto;
    }

    /** Datos de un lote para el aviso de "cafe nuevo" */
    public static function datosLote(Cosecha $c): array
    {
        $p = $c->parcela;
        $lugar = implode(', ', array_values(array_unique(array_filter([$p?->municipio ?: $p?->comunidad, $p?->departamento])))) ?: 'Bolivia';
        $puntaje = $c->controlesCalidad?->max('puntaje_taza');

        return [
            'lote' => $c->codigo_trazabilidad,
            'variedad' => $c->variedad_cafe ?: 'Café',
            'lugar' => $lugar,
            'puntaje' => $puntaje !== null ? ' · ' . rtrim(rtrim(number_format((float) $puntaje, 2, '.', ''), '0'), '.') . ' SCA' : '',
        ];
    }
}
