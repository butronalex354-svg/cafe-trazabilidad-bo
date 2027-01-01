<?php

namespace Database\Seeders;

use App\Models\Comprador;
use App\Models\Cosecha;
use App\Models\Parcela;
use App\Models\PosicionEnvio;
use App\Models\Productor;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Los datos de las pruebas de pantallas (carpeta pruebas/): una persona de
 * cada tipo y un lote en cada estado. Casi todo se crea por la API, igual que
 * lo haria una persona. Solo corre en la base de las pruebas.
 *
 * "Malo" es un productor que escribio codigo en todas las casillas: ninguna
 * pantalla debe ejecutarlo ni dibujarlo.
 */
class PantallasSeeder extends Seeder
{
    /** La misma que pruebas/entorno.js */
    public const CLAVE = 'Clave2026x';

    public const CODIGO = '"><img src=x onerror="window.hackeado=1"><b>';

    private const BUENOS_AIRES = ['pais_destino' => 'Argentina', 'ciudad_destino' => 'Buenos Aires', 'medio_transporte' => 'camion', 'lat_destino' => -34.6037, 'lng_destino' => -58.3816];

    private const HAMBURGO = ['pais_destino' => 'Alemania', 'ciudad_destino' => 'Hamburgo', 'medio_transporte' => 'barco', 'puerto_embarque' => 'arica', 'lat_destino' => 53.5511, 'lng_destino' => 9.9937];

    /** @var array<string, string> */
    private array $tokens = [];

    public function run(): void
    {
        if (! app()->environment('testing') || ! str_ends_with(DB::connection()->getDatabaseName(), '_pantallas')) {
            throw new RuntimeException('PantallasSeeder solo corre en la base de las pruebas de pantallas.');
        }

        $sesiones = [];
        foreach (['admin' => 'administrador', 'vera' => 'verificador', 'ana' => 'productor', 'beto' => 'productor', 'malo' => 'productor', 'carla' => 'comprador', 'dario' => 'comprador', 'temporal' => 'productor'] as $quien => $rol) {
            $u = User::create(['nombre' => $quien === 'malo' ? 'Malo ' . self::CODIGO : ucfirst($quien) . ' Prueba', 'email' => "{$quien}@pruebas.test", 'password' => self::CLAVE, 'rol' => $rol, 'estado' => 'aprobado', 'telefono' => '71234567',
                'entidad_verificadora' => $rol === 'verificador' ? 'SENASAG' : null, 'acreditacion' => $rol === 'verificador' ? 'Q Grader 77' : null]);
            if ($rol === 'productor') {
                Productor::create(['usuario_id' => $u->id, 'nombre_completo' => $u->nombre, 'ci' => '1234567 LP', 'telefono' => '71234567', 'whatsapp' => '71234567', 'direccion' => 'Caranavi']);
            }
            if ($rol === 'comprador') {
                Comprador::create(['usuario_id' => $u->id, 'empresa' => $quien === 'carla' ? 'Tostadora Carla' : 'Café Darío', 'pais' => 'Argentina', 'ciudad' => 'Buenos Aires', 'idioma' => 'es']);
            }
            $sesiones[$quien] = $this->api(null, 'POST', '/login', ['email' => $u->email, 'password' => self::CLAVE]);
            $this->tokens[$quien] = $sesiones[$quien]['token'];
        }
        $this->api('admin', 'PUT', '/administrador/usuarios/' . User::where('email', 'temporal@pruebas.test')->value('id') . '/password', ['password' => 'Temporal99', 'password_admin' => self::CLAVE]);
        $this->api(null, 'POST', '/register', ['nombre' => 'Pedro Pendiente', 'email' => 'pendiente@pruebas.test', 'password' => self::CLAVE, 'password_confirmation' => self::CLAVE, 'telefono' => '71234567', 'ci' => '99 LP', 'direccion' => 'Coroico']);

        $ana = $this->productor('ana', 'Santa Rosa', ['ubicacion' => '-15.8370, -67.5660', 'poligono' => [[-15.836, -67.567], [-15.836, -67.565], [-15.838, -67.565], [-15.838, -67.567]], 'comunidad' => 'Santa Fe', 'municipio' => 'Caranavi', 'provincia' => 'Caranavi']);
        $malo = $this->productor('malo', 'Finca ' . self::CODIGO, ['ubicacion' => '-16.2000, -67.7300', 'poligono' => [[-16.199, -67.731], [-16.199, -67.729], [-16.201, -67.729], [-16.201, -67.731]], 'comunidad' => self::CODIGO, 'municipio' => 'Coroico', 'provincia' => 'Nor Yungas'], self::CODIGO);

        $lotes = [
            'nuevo' => $this->lote($ana, 300),
            'pendiente' => $this->lote($ana, 400, 'pendiente'),
            'observado' => $this->lote($ana, 410, 'observado'),
            'rechazado' => $this->lote($ana, 420, 'rechazado'),
            'en_venta' => $this->lote($ana, 920, 'verificado'),
            'malo' => $this->lote($malo, 920, 'verificado', self::CODIGO),
            'malo_pendiente' => $this->lote($malo, 500, 'pendiente', self::CODIGO),
        ];

        // Un pedido esperando respuesta, uno con oferta y una muestra enviada
        $codigo = $lotes['en_venta']->codigo_trazabilidad;
        $this->api('dario', 'POST', '/comprador/pedidos', ['codigo' => $codigo, 'cantidad_qq' => 5, 'mensaje' => '¿Lo tienen para marzo?']);
        $this->oferta('carla', $codigo);
        $muestra = $this->api('carla', 'POST', '/comprador/pedidos', ['codigo' => $codigo, 'tipo' => 'muestra', 'direccion_envio' => 'Av. Corrientes 100'])['pedido']['id'];
        $this->api('admin', 'PUT', "/administrador/pedidos/{$muestra}/responder", ['accion' => 'enviar']);
        $this->api('dario', 'POST', '/comprador/pedidos', ['codigo' => $lotes['malo']->codigo_trazabilidad, 'cantidad_qq' => 2, 'mensaje' => self::CODIGO]);
        $this->api('carla', 'POST', '/comprador/guardados', ['codigo' => $codigo]);
        $this->api('carla', 'POST', '/comprador/avisos', ['departamento' => 'La Paz', 'puntaje_min' => 80]);

        // Vendidos: recien salido, con el GPS del chofer, en barco, entregado y el de "Malo"
        $carla = Comprador::whereHas('usuario', fn ($q) => $q->where('email', 'carla@pruebas.test'))->firstOrFail();
        foreach (['vendido' => self::BUENOS_AIRES, 'gps' => self::BUENOS_AIRES, 'barco' => self::HAMBURGO, 'entregado' => self::BUENOS_AIRES, 'malo_vendido' => self::BUENOS_AIRES] as $clave => $destino) {
            $esMalo = $clave === 'malo_vendido';
            $lote = $lotes[$clave] = $this->lote($esMalo ? $malo : $ana, 500, 'verificado', $esMalo ? self::CODIGO : null);
            $this->api('admin', 'PUT', "/administrador/lotes/{$lote->id}/autorizar-exportacion", $destino + ['comprador_id' => $carla->id, 'sacos' => 10, 'kg' => 500, 'precio_productor_bs' => 1500, 'mostrar_precio' => true]);
            $lote->exportacion()->update(['created_at' => now()->subDays(12)]);
            if ($clave === 'vendido') {
                continue;
            }
            $this->api('admin', 'PUT', "/administrador/lotes/{$lote->id}/carga", ['chofer_nombre' => $esMalo ? self::CODIGO : 'Luis Chofer', 'placa' => '1234-ABC', 'transportista' => 'Trans Yungas', 'precinto' => 'BO-778', 'kg' => 500, 'sacos' => 10]);
            $this->api('admin', 'POST', "/administrador/lotes/{$lote->id}/envio", ['estado' => 'en_transito', 'fecha' => now()->subDays(6)->toDateString(), 'lugar' => $esMalo ? self::CODIGO : 'El Alto', 'lat' => -16.5, 'lng' => -68.15, 'nota' => $esMalo ? self::CODIGO : 'Salió temprano']);
        }
        $chofer = $this->api('admin', 'POST', "/administrador/lotes/{$lotes['gps']->id}/enlace-chofer")['token'];
        $this->api(null, 'POST', "/chofer/{$chofer}/aceptar");
        foreach ([[-16.80, -68.06, 280], [-17.24, -67.92, 200], [-17.95, -67.12, 10]] as [$lat, $lng, $minutos]) {
            PosicionEnvio::create(['cosecha_id' => $lotes['gps']->id, 'lat' => $lat, 'lng' => $lng, 'precision_m' => 12, 'registrado_en' => now()->subMinutes($minutos), 'created_at' => now()]);
        }
        $choferNuevo = $this->api('admin', 'POST', "/administrador/lotes/{$lotes['vendido']->id}/enlace-chofer")['token'];
        foreach (['entregado', 'malo_vendido'] as $clave) {
            $this->api('carla', 'PUT', "/comprador/compras/{$lotes[$clave]->id}/recibido", ['llegada' => $clave === 'entregado' ? 'bien' : 'con_problemas', 'puntaje' => 86, 'comentario' => $clave === 'entregado' ? 'Excelente café' : self::CODIGO, 'sacos_recibidos' => 9, 'precinto_llegada' => 'ok']);
        }
        $this->api('admin', 'POST', "/administrador/lotes/{$lotes['gps']->id}/documentos", ['tipo' => 'fitosanitario', 'entidad' => 'SENASAG', 'numero' => 'F-1', 'publico' => 1], ['archivo' => $this->pdf()]);
        $this->api(null, 'POST', "/trazabilidad/{$lotes['entregado']->codigo_trazabilidad}/reclamos", ['nombre_comprador' => self::CODIGO, 'contacto_comprador' => 'x@x.test', 'mensaje' => self::CODIGO]);

        file_put_contents(env('SESIONES_PRUEBA', storage_path('sesiones.json')), json_encode([
            'sesiones' => $sesiones,
            'lotes' => array_map(fn (Cosecha $c) => ['id' => $c->id, 'codigo' => $c->codigo_trazabilidad], $lotes),
            'chofer' => $chofer,
            'chofer_nuevo' => $choferNuevo,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    private function productor(string $quien, string $nombre, array $lugar, ?string $texto = null): Parcela
    {
        $id = $this->api($quien, 'POST', '/parcelas', ['nombre_parcela' => $nombre, 'tamano_terreno' => 4, 'tipo_suelo' => $texto ?? 'Franco', 'origen_manual' => true, 'altitud_msnm' => 1500, 'departamento' => 'La Paz'] + $lugar);
        $parcela = Parcela::findOrFail($id['id'] ?? $id['parcela']['id']);
        $this->api('vera', 'PUT', "/verificador/parcelas/{$parcela->id}/parametros-suelo", ['ph_suelo' => 4.6, 'humedad_suelo' => 40, 'fertilidad' => 'baja']);
        $this->api('vera', 'PUT', "/verificador/parcelas/{$parcela->id}/deforestacion", ['resultado' => 'sin_deforestacion']);
        $this->api($quien, 'POST', '/observaciones', ['parcela_id' => $parcela->id, 'fecha' => now()->subDays(8)->toDateString(), 'nota' => $texto ?? 'Empezó la floración']);
        $this->api($quien, 'POST', '/productor/certificaciones', ['tipo' => 'otra', 'nombre' => $texto ?? 'Sello orgánico', 'entidad' => $texto ?? 'BOLICERT', 'vence_el' => now()->addYear()->toDateString()], ['archivo' => $this->pdf()]);

        return $parcela;
    }

    private function lote(Parcela $parcela, float $kg, ?string $hasta = null, ?string $texto = null): Cosecha
    {
        $quien = $texto ? 'malo' : 'ana';
        $r = $this->api($quien, 'POST', '/cosechas', ['parcela_id' => $parcela->id, 'fecha' => now()->subDays(40)->toDateString(), 'cantidad' => $kg, 'variedad_cafe' => $texto ?? 'Caturra']);
        $lote = Cosecha::findOrFail($r['id'] ?? $r['cosecha']['id']);
        $this->api($quien, 'PUT', "/cosechas/{$lote->id}/beneficio", ['tipo_proceso' => 'lavado', 'kg_pergamino' => round($kg * 0.5, 2), 'kg_oro' => round($kg * 0.4, 2)]);
        foreach (['despulpado' => 39, 'lavado' => 38, 'secado' => 30] as $etapa => $hace) {
            $this->api($quien, 'POST', '/etapas-procesamiento', ['cosecha_id' => $lote->id, 'etapa' => $etapa, 'fecha' => now()->subDays($hace)->toDateString(), 'duracion_horas' => 12, 'responsable' => $texto ?? 'Ana', 'observaciones' => $texto]);
        }
        $this->api($quien, 'POST', '/control-calidad', ['cosecha_id' => $lote->id, 'fecha' => now()->subDays(20)->toDateString(), 'humedad' => 11, 'defectos' => 3, 'clasificacion' => 'primera', 'puntaje_taza' => 85.5, 'criba' => 17, 'notas_cata' => $texto ?? 'Chocolate y naranja', 'observaciones' => $texto]);
        if ($hasta) {
            $this->api($quien, 'POST', "/cosechas/{$lote->id}/solicitar-verificacion");
            if ($hasta !== 'pendiente') {
                $this->api('vera', 'PUT', "/verificador/solicitudes/{$lote->verificacion()->value('id')}", ['estado' => $hasta, 'observaciones' => $texto ?? ($hasta === 'verificado' ? 'Todo en orden' : 'Falta el peso del secado')]);
            }
        }

        return $lote->fresh();
    }

    private function oferta(string $quien, string $codigo): void
    {
        $id = $this->api($quien, 'POST', '/comprador/pedidos', ['codigo' => $codigo, 'cantidad_qq' => 10])['pedido']['id'];
        $this->api('admin', 'PUT', "/administrador/pedidos/{$id}/responder", ['accion' => 'ofertar', 'precio' => 310, 'moneda' => 'USD', 'unidad_precio' => 'qq', 'entrega' => 'FOB', 'lugar_entrega' => 'Arica', 'cantidad_oferta_qq' => 10, 'oferta_valida_hasta' => now()->addDays(20)->toDateString()]);
    }

    private function pdf(): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'cafe');
        file_put_contents($ruta, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");

        return new UploadedFile($ruta, 'papel.pdf', null, null, true);
    }

    private function api(?string $quien, string $metodo, string $ruta, array $datos = [], array $archivos = []): array
    {
        $app = app();
        $app['auth']->forgetGuards();
        // Cada pedido desde otra direccion: los limites por minuto no frenan al sembrado
        $servidor = ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '10.' . random_int(0, 255) . '.' . random_int(0, 255) . '.' . random_int(1, 254)];
        if ($quien) {
            $servidor['HTTP_AUTHORIZATION'] = 'Bearer ' . $this->tokens[$quien];
        }
        $r = $app->make(Kernel::class)->handle(Request::create("/api{$ruta}", $metodo, $datos, [], $archivos, $servidor));
        if ($r->getStatusCode() >= 300) {
            throw new RuntimeException("{$metodo} {$ruta} → {$r->getStatusCode()}: " . mb_substr((string) $r->getContent(), 0, 500));
        }

        return json_decode((string) $r->getContent(), true) ?? [];
    }
}
