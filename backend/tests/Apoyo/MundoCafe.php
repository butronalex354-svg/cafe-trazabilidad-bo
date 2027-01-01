<?php

namespace Tests\Apoyo;

use App\Models\Alerta;
use App\Models\AvisoCafe;
use App\Models\Certificacion;
use App\Models\Comprador;
use App\Models\ControlCalidad;
use App\Models\Cosecha;
use App\Models\Diagnostico;
use App\Models\DocumentoExportacion;
use App\Models\Envio;
use App\Models\EtapaProcesamiento;
use App\Models\Exportacion;
use App\Models\FotoEntrega;
use App\Models\Observacion;
use App\Models\Parcela;
use App\Models\PedidoCompra;
use App\Models\Productor;
use App\Models\Reclamo;
use App\Models\User;
use App\Models\VariedadCafe;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Un sistema completo de mentira para las pruebas de seguridad: dos
 * productores, dos compradores, un verificador, dos administradores y un lote
 * en cada estado posible. Todo lo de "ana" es ajeno para "beto", y todo lo de
 * "carla" es ajeno para "dario".
 */
trait MundoCafe
{
    protected const CLAVE = 'Secreta123';

    /** @var array<string, mixed> */
    protected array $m = [];

    protected function armarMundo(): void
    {
        Storage::fake('public');
        Http::fake(['*/diagnosticar' => Http::response(['resultado' => 'sana', 'confianza' => 91.5, 'reconocido' => true]), '*' => Http::response([], 503)]);

        $m = &$this->m;
        foreach (['ana' => 'productor', 'beto' => 'productor', 'carla' => 'comprador', 'dario' => 'comprador', 'vera' => 'verificador', 'admin' => 'administrador', 'admin2' => 'administrador'] as $quien => $rol) {
            $m[$quien] = User::factory()->create(['nombre' => ucfirst($quien), 'email' => "{$quien}@prueba.test", 'rol' => $rol, 'password' => self::CLAVE]);
        }
        foreach (['ana', 'beto'] as $quien) {
            $m["p_{$quien}"] = Productor::create(['usuario_id' => $m[$quien]->id, 'nombre_completo' => ucfirst($quien) . ' Mamani', 'ci' => "CI-SECRETO-{$quien}", 'telefono' => '22223333', 'whatsapp' => '71234567', 'direccion' => "Calle Secreta de {$quien}"]);
        }
        foreach (['carla', 'dario'] as $quien) {
            $m["c_{$quien}"] = Comprador::create(['usuario_id' => $m[$quien]->id, 'empresa' => "Empresa {$quien}", 'pais' => 'Argentina', 'ciudad' => 'Buenos Aires']);
        }
        $m['nuevo_usuario'] = User::factory()->pendiente()->create(['nombre' => 'Pedro Pendiente', 'email' => 'pendiente@prueba.test']);
        Productor::create(['usuario_id' => $m['nuevo_usuario']->id, 'nombre_completo' => 'Pedro Pendiente']);

        $m['parcela'] = Parcela::create(['productor_id' => $m['p_ana']->id, 'nombre_parcela' => 'Santa Rosa', 'tamano_terreno' => 2, 'ubicacion' => '-15.83, -67.56',
            'poligono' => [[-15.83, -67.56], [-15.83, -67.55], [-15.84, -67.55]], 'departamento' => 'La Paz', 'provincia' => 'Caranavi', 'municipio' => 'Caranavi', 'comunidad' => 'Santa Fe', 'altitud_msnm' => 1500]);
        $m['parcela_vacia'] = Parcela::create(['productor_id' => $m['p_ana']->id, 'nombre_parcela' => 'Sin lotes']);
        $m['parcela_beto'] = Parcela::create(['productor_id' => $m['p_beto']->id, 'nombre_parcela' => 'La de Beto', 'tamano_terreno' => 1]);

        foreach (['nuevo' => null, 'pendiente' => 'pendiente', 'observado' => 'observado', 'verificado' => 'verificado', 'rechazado' => 'rechazado', 'exportado' => 'verificado', 'entregado' => 'verificado'] as $clave => $estado) {
            $m["lote_{$clave}"] = $this->loteDe($m['parcela'], $estado);
        }
        $m['lote_beto'] = $this->loteDe($m['parcela_beto'], null);
        foreach (['exportado', 'entregado'] as $clave) {
            $lote = $m["lote_{$clave}"];
            $lote->inventario->update(['estado' => 'exportado', 'cantidad_disponible' => 0]);
            $m["x_{$clave}"] = Exportacion::create(['cosecha_id' => $lote->id, 'pais_destino' => 'Argentina', 'ciudad_destino' => 'Buenos Aires', 'comprador' => 'Empresa carla', 'comprador_id' => $m['c_carla']->id,
                'medio_transporte' => 'camion', 'lat_destino' => -34.6, 'lng_destino' => -58.4, 'sacos' => 10, 'kg' => 500, 'chofer_nombre' => 'Chofer Secreto', 'placa' => 'SEC-999', 'precinto' => 'PREC-777',
                'token_chofer' => str_repeat($clave === 'exportado' ? 'a' : 'b', 40), 'chofer_acepto_el' => now()]);
            Envio::create(['cosecha_id' => $lote->id, 'estado' => 'en_transito', 'fecha' => now()->subDays(3)->toDateString(), 'lugar' => 'Oruro', 'lat' => -17.96, 'lng' => -67.11, 'medio' => 'camion', 'created_at' => now()]);
        }
        Envio::create(['cosecha_id' => $m['lote_entregado']->id, 'estado' => 'entregado', 'fecha' => now()->toDateString(), 'lugar' => 'Buenos Aires', 'lat' => -34.6, 'lng' => -58.4, 'medio' => 'camion', 'origen' => 'comprador', 'confirmado' => true, 'created_at' => now()]);
        $m['x_entregado']->update(['recibido_el' => now(), 'llegada' => 'bien', 'sacos_recibidos' => 10]);

        $m['etapa'] = EtapaProcesamiento::create(['cosecha_id' => $m['lote_nuevo']->id, 'etapa' => 'despulpado', 'fecha' => now()->subDays(20)->toDateString(), 'responsable' => 'Ana']);
        $m['etapa_verificada'] = EtapaProcesamiento::create(['cosecha_id' => $m['lote_verificado']->id, 'etapa' => 'despulpado', 'fecha' => now()->subDays(20)->toDateString(), 'responsable' => 'Ana']);
        $m['control'] = ControlCalidad::create(['cosecha_id' => $m['lote_nuevo']->id, 'fecha' => now()->subDays(10)->toDateString(), 'humedad' => 11, 'puntaje_taza' => 84]);
        $m['control_verificado'] = ControlCalidad::create(['cosecha_id' => $m['lote_verificado']->id, 'fecha' => now()->subDays(10)->toDateString(), 'humedad' => 11, 'puntaje_taza' => 84]);
        $m['observacion'] = Observacion::create(['parcela_id' => $m['parcela']->id, 'fecha' => now()->subDays(5)->toDateString(), 'nota' => 'Nota secreta de Ana']);
        $m['diagnostico'] = Diagnostico::create(['parcela_id' => $m['parcela']->id, 'fecha' => now()->toDateString(), 'resultado' => 'plaga', 'confianza' => 88]);
        $m['alerta'] = Alerta::create(['tipo' => 'plaga', 'diagnostico_id' => $m['diagnostico']->id, 'productor_id' => $m['p_ana']->id, 'mensaje' => 'Alerta de Ana', 'fecha' => now()->toDateString(), 'leida' => false, 'resuelta' => false]);

        Storage::disk('public')->put('certificaciones/c.pdf', '%PDF-1.4 certificado');
        Storage::disk('public')->put('documentos_privados/d.pdf', '%PDF-1.4 documento privado');
        Storage::disk('public')->put('documentos_privados/entregas/f.jpg', 'foto');
        $m['certificacion'] = Certificacion::create(['productor_id' => $m['p_ana']->id, 'tipo' => 'organico', 'entidad' => 'BOLICERT', 'archivo' => 'certificaciones/c.pdf', 'nombre_archivo' => 'c.pdf']);
        $m['documento'] = DocumentoExportacion::create(['cosecha_id' => $m['lote_exportado']->id, 'tipo' => 'fitosanitario', 'archivo' => 'documentos_privados/d.pdf', 'nombre_archivo' => 'd.pdf', 'publico' => false]);
        $m['foto'] = FotoEntrega::create(['cosecha_id' => $m['lote_entregado']->id, 'subida_por' => 'comprador', 'archivo' => 'documentos_privados/entregas/f.jpg', 'created_at' => now()]);
        $m['foto_coop'] = FotoEntrega::create(['cosecha_id' => $m['lote_entregado']->id, 'subida_por' => 'cooperativa', 'archivo' => 'documentos_privados/entregas/g.jpg', 'created_at' => now()]);

        $m['pedido'] = PedidoCompra::create(['comprador_id' => $m['c_carla']->id, 'cosecha_id' => $m['lote_verificado']->id, 'tipo' => 'compra', 'cantidad_qq' => 5, 'mensaje' => 'Mensaje secreto de Carla', 'estado' => 'ofertado', 'precio' => 300, 'moneda' => 'USD', 'unidad_precio' => 'qq', 'respondido_el' => now()]);
        $m['muestra'] = PedidoCompra::create(['comprador_id' => $m['c_carla']->id, 'cosecha_id' => $m['lote_verificado']->id, 'tipo' => 'muestra', 'direccion_envio' => 'Casa secreta de Carla', 'estado' => 'enviada', 'enviada_el' => now()]);
        $m['aviso'] = AvisoCafe::create(['comprador_id' => $m['c_carla']->id, 'filtros' => ['departamento' => 'La Paz'], 'activo' => true]);
        $m['reclamo'] = Reclamo::create(['cosecha_id' => $m['lote_entregado']->id, 'comprador_id' => $m['c_carla']->id, 'nombre_comprador' => 'Carla', 'contacto_comprador' => 'carla@prueba.test', 'mensaje' => 'Reclamo secreto', 'estado' => 'pendiente', 'created_at' => now()]);
        $m['variedad'] = VariedadCafe::create(['nombre' => 'Variedad de prueba', 'activo' => true]);
    }

    protected function loteDe(Parcela $parcela, ?string $estado, float $kg = 920): Cosecha
    {
        $lote = Cosecha::create(['parcela_id' => $parcela->id, 'fecha' => now()->subDays(30)->toDateString(), 'cantidad' => $kg, 'variedad_cafe' => 'Typica']);
        if ($estado) {
            $lote->verificacion()->create(['estado' => $estado, 'fecha_solicitud' => now()->subDays(5), 'verificador_id' => $estado === 'pendiente' ? null : $this->m['vera']->id,
                'fecha_resolucion' => $estado === 'pendiente' ? null : now()->subDay(), 'observaciones' => $estado === 'pendiente' ? null : 'Nota del verificador']);
        }

        return $lote->fresh(['inventario', 'verificacion']);
    }

    protected function pdf(string $nombre = 'papel.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nombre, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
    }

    protected function fotoDePrueba(string $nombre = 'foto.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($nombre, 200, 150);
    }

    /**
     * Un ejemplo valido de cada formulario y cada boton del sistema.
     * [quien lo usa, metodo, direccion, datos]. Si se agrega una ruta nueva y no
     * se pone su ejemplo aqui, TodasLasRutasTest avisa.
     *
     * @return array<string, array{0: ?string, 1: string, 2: string, 3: array<string, mixed>}>
     */
    protected function formularios(): array
    {
        $m = $this->m;
        $ayer = now()->subDay()->toDateString();
        $hoy = now()->toDateString();
        $parcela = ['nombre_parcela' => 'El Mirador', 'ubicacion' => '-15.8, -67.5', 'poligono' => [[-15.8, -67.5], [-15.8, -67.49], [-15.81, -67.49]], 'tipo_suelo' => 'Franco', 'tamano_terreno' => 3.5,
            'origen_manual' => true, 'altitud_msnm' => 1400, 'comunidad' => 'Uchumachi', 'municipio' => 'Coroico', 'provincia' => 'Nor Yungas', 'departamento' => 'La Paz'];
        $etapa = ['cosecha_id' => $m['lote_nuevo']->id, 'etapa' => 'lavado', 'fecha' => $ayer, 'duracion_horas' => 12, 'responsable' => 'Ana', 'observaciones' => 'Todo bien'];
        $control = ['cosecha_id' => $m['lote_nuevo']->id, 'fecha' => $ayer, 'humedad' => 11.5, 'defectos' => 3, 'clasificacion' => 'primera', 'observaciones' => 'Bien', 'puntaje_taza' => 85.5, 'notas_cata' => 'Chocolate', 'criba' => 17];
        $aviso = ['buscar' => 'caranavi', 'departamento' => 'La Paz', 'proceso' => 'lavado', 'variedad' => 'Typica', 'puntaje_min' => 80, 'altitud_min' => 1200, 'certificacion' => 'organico'];
        $carga = ['kg' => 500, 'sacos' => 10, 'chofer_nombre' => 'Luis', 'placa' => '1234ABC', 'transportista' => 'Trans Yungas', 'precinto' => 'P-1', 'numero_guia' => 'G-1', 'enlace_seguimiento' => 'https://naviera.example/x'];
        $persona = ['nombre' => 'Persona Nueva', 'email' => 'nueva@prueba.test', 'password' => 'cafe12345', 'password_confirmation' => 'cafe12345', 'telefono' => '71234567'];

        return [
            // Sin cuenta
            'solicitud de productor' => [null, 'POST', '/register', $persona + ['ci' => '123 LP', 'whatsapp' => '71234567', 'direccion' => 'Calle 1']],
            'solicitud de verificador' => [null, 'POST', '/register', $persona + ['trabajo' => 'verificador', 'acreditacion' => 'Catador Q', 'entidad_verificadora' => 'SENASAG']],
            'registro de comprador' => [null, 'POST', '/register', $persona + ['tipo' => 'comprador', 'empresa' => 'Tostadora', 'pais' => 'Chile', 'ciudad' => 'Arica']],
            'login' => [null, 'POST', '/login', ['email' => 'ana@prueba.test', 'password' => self::CLAVE]],
            'olvide mi contrasena' => [null, 'POST', '/password/olvide', ['email' => 'ana@prueba.test']],
            'reclamo publico' => [null, 'POST', "/trazabilidad/{$m['lote_verificado']->codigo_trazabilidad}/reclamos", ['nombre_comprador' => 'Juan', 'contacto_comprador' => '7777', 'mensaje' => 'Llego mojado']],
            'chofer acepta' => [null, 'POST', '/chofer/' . $m['x_exportado']->token_chofer . '/aceptar', []],
            'chofer manda gps' => [null, 'POST', '/chofer/' . $m['x_exportado']->token_chofer . '/posiciones', ['posiciones' => [['lat' => -18.1, 'lng' => -67.0, 'precision_m' => 12, 'velocidad_kmh' => 60, 'registrado_en' => now()->subMinute()->toIso8601String()]]]],
            'chofer manda foto' => [null, 'POST', '/chofer/' . $m['x_exportado']->token_chofer . '/fotos', ['foto' => $this->fotoDePrueba()]],

            // De todos
            'mi cuenta' => ['vera', 'PUT', '/me', ['nombre' => 'Vera Nueva', 'telefono' => '71234567', 'entidad_verificadora' => 'SENASAG', 'acreditacion' => 'Q Grader']],
            'mi cuenta de comprador' => ['carla', 'PUT', '/me', ['nombre' => 'Carla', 'telefono' => '+54 11 2345678', 'empresa' => 'Otra', 'pais' => 'Chile', 'ciudad' => 'Arica']],
            'mis preferencias' => ['ana', 'PUT', '/me/preferencias', ['notificar_plagas' => true, 'notificar_stock' => false]],
            'mi contrasena' => ['ana', 'PUT', '/me/password', ['password_actual' => self::CLAVE, 'password_nueva' => 'otraClave9', 'password_nueva_confirmation' => 'otraClave9']],
            'salir' => ['ana', 'POST', '/logout', []],

            // Productor
            'mi perfil' => ['ana', 'PUT', '/productor/perfil', ['nombre_completo' => 'Ana Mamani', 'ci' => '123 LP', 'telefono' => '71234567', 'whatsapp' => '71234567', 'direccion' => 'Calle 1']],
            'crear parcela' => ['ana', 'POST', '/parcelas', $parcela],
            'cambiar parcela' => ['ana', 'PUT', "/parcelas/{$m['parcela_vacia']->id}", $parcela],
            'borrar parcela' => ['ana', 'DELETE', "/parcelas/{$m['parcela_vacia']->id}", []],
            'crear lote' => ['ana', 'POST', '/cosechas', ['parcela_id' => $m['parcela']->id, 'fecha' => $ayer, 'cantidad' => 300, 'variedad_cafe' => 'Geisha']],
            'cambiar lote' => ['ana', 'PUT', "/cosechas/{$m['lote_nuevo']->id}", ['fecha' => now()->subDays(40)->toDateString(), 'cantidad' => 300, 'variedad_cafe' => 'Geisha']],
            'beneficio' => ['ana', 'PUT', "/cosechas/{$m['lote_nuevo']->id}/beneficio", ['tipo_proceso' => 'lavado', 'kg_pergamino' => 200, 'kg_oro' => 150]],
            'borrar lote' => ['ana', 'DELETE', "/cosechas/{$m['lote_nuevo']->id}", []],
            'subir certificacion' => ['ana', 'POST', '/productor/certificaciones', ['tipo' => 'otra', 'nombre' => 'Sello', 'entidad' => 'BOLICERT', 'codigo' => 'B-1', 'vence_el' => now()->addYear()->toDateString(), 'archivo' => $this->pdf()]],
            'borrar certificacion' => ['ana', 'DELETE', "/productor/certificaciones/{$m['certificacion']->id}", []],
            'crear observacion' => ['ana', 'POST', '/observaciones', ['parcela_id' => $m['parcela']->id, 'fecha' => $ayer, 'nota' => 'Floracion', 'foto' => $this->fotoDePrueba()]],
            'cambiar observacion' => ['ana', 'PUT', "/observaciones/{$m['observacion']->id}", ['fecha' => $ayer, 'nota' => 'Otra nota']],
            'borrar observacion' => ['ana', 'DELETE', "/observaciones/{$m['observacion']->id}", []],
            'diagnostico' => ['ana', 'POST', '/diagnosticos', ['parcela_id' => $m['parcela']->id, 'foto' => $this->fotoDePrueba()]],
            'borrar diagnostico' => ['ana', 'DELETE', "/diagnosticos/{$m['diagnostico']->id}", []],
            'alerta leida' => ['ana', 'PUT', "/alertas/{$m['alerta']->id}/leida", []],
            'alerta resuelta' => ['ana', 'PUT', "/alertas/{$m['alerta']->id}/resuelta", []],
            'crear control' => ['ana', 'POST', '/control-calidad', $control],
            'cambiar control' => ['ana', 'PUT', "/control-calidad/{$m['control']->id}", $control],
            'borrar control' => ['ana', 'DELETE', "/control-calidad/{$m['control']->id}", []],
            'crear etapa' => ['ana', 'POST', '/etapas-procesamiento', $etapa],
            'cambiar etapa' => ['ana', 'PUT', "/etapas-procesamiento/{$m['etapa']->id}", $etapa],
            'borrar etapa' => ['ana', 'DELETE', "/etapas-procesamiento/{$m['etapa']->id}", []],
            'estado del inventario' => ['ana', 'PUT', "/inventario/{$m['lote_nuevo']->inventario->id}", ['estado' => 'terminado']],
            'limites del inventario' => ['ana', 'PUT', "/inventario/{$m['lote_nuevo']->inventario->id}/limites", ['stock_minimo' => 10, 'stock_maximo' => 1000]],
            'salida del inventario' => ['ana', 'POST', "/inventario/{$m['lote_nuevo']->inventario->id}/salida", ['cantidad' => 20]],
            'pedir verificacion' => ['ana', 'POST', "/cosechas/{$m['lote_nuevo']->id}/solicitar-verificacion", []],

            // Comprador
            'pedir cafe' => ['dario', 'POST', '/comprador/pedidos', ['codigo' => $m['lote_verificado']->codigo_trazabilidad, 'tipo' => 'compra', 'cantidad_qq' => 5, 'mensaje' => 'Hola']],
            'pedir muestra' => ['dario', 'POST', '/comprador/pedidos', ['codigo' => $m['lote_verificado']->codigo_trazabilidad, 'tipo' => 'muestra', 'direccion_envio' => 'Calle 2', 'mensaje' => 'Hola']],
            'cancelar pedido' => ['carla', 'PUT', "/comprador/pedidos/{$m['pedido']->id}/cancelar", ['motivo' => 'Muy caro']],
            'aceptar oferta' => ['carla', 'PUT', "/comprador/pedidos/{$m['pedido']->id}/aceptar", []],
            'muestra recibida' => ['carla', 'PUT', "/comprador/pedidos/{$m['muestra']->id}/muestra-recibida", ['puntaje' => 86, 'notas' => 'Rico']],
            'idioma' => ['carla', 'PUT', '/comprador/idioma', ['idioma' => 'en']],
            'ya me llego' => ['carla', 'PUT', "/comprador/compras/{$m['lote_exportado']->id}/recibido", ['llegada' => 'con_problemas', 'fecha' => $hoy, 'puntaje' => 80, 'comentario' => 'Un saco roto', 'sacos_recibidos' => 9, 'precinto_llegada' => 'ok']],
            'deshacer recibido' => ['carla', 'DELETE', "/comprador/compras/{$m['lote_entregado']->id}/recibido", []],
            'foto del comprador' => ['carla', 'POST', "/comprador/compras/{$m['lote_entregado']->id}/fotos", ['foto' => $this->fotoDePrueba()]],
            'borrar foto del comprador' => ['carla', 'DELETE', "/comprador/fotos-entrega/{$m['foto']->id}", []],
            'reclamar' => ['carla', 'POST', "/comprador/compras/{$m['lote_exportado']->id}/reclamos", ['mensaje' => 'Falta un saco']],
            'crear aviso' => ['carla', 'POST', '/comprador/avisos', $aviso],
            'cambiar aviso' => ['carla', 'PUT', "/comprador/avisos/{$m['aviso']->id}", $aviso],
            'borrar aviso' => ['carla', 'DELETE', "/comprador/avisos/{$m['aviso']->id}", []],
            'guardar cafe' => ['carla', 'POST', '/comprador/guardados', ['codigo' => $m['lote_verificado']->codigo_trazabilidad]],
            'quitar guardado' => ['carla', 'DELETE', '/comprador/guardados/' . $m['lote_verificado']->codigo_trazabilidad, []],

            // Verificador
            'resolver verificacion' => ['vera', 'PUT', "/verificador/solicitudes/{$m['lote_pendiente']->verificacion->id}", ['estado' => 'verificado', 'observaciones' => 'Todo en orden']],
            'suelo' => ['vera', 'PUT', "/verificador/parcelas/{$m['parcela']->id}/parametros-suelo", ['ph_suelo' => 4.5, 'humedad_suelo' => 40, 'fertilidad' => 'media']],
            'deforestacion' => ['vera', 'PUT', "/verificador/parcelas/{$m['parcela']->id}/deforestacion", ['resultado' => 'sin_deforestacion']],

            // Administrador
            'color del sistema' => ['admin', 'PUT', '/configuracion', ['color_primario' => '#aa7722']],
            'crear variedad' => ['admin', 'POST', '/administrador/catalogos/variedades-cafe', ['nombre' => 'Variedad nueva']],
            'cambiar variedad' => ['admin', 'PUT', "/administrador/catalogos/variedades-cafe/{$m['variedad']->id}", ['nombre' => 'Variedad cambiada', 'activo' => false]],
            'crear usuario' => ['admin', 'POST', '/administrador/usuarios', ['nombre' => 'Otro', 'email' => 'otro@prueba.test', 'password' => 'cafe12345', 'rol' => 'verificador']],
            'aprobar' => ['admin', 'PUT', "/administrador/usuarios/{$m['nuevo_usuario']->id}/aprobar", []],
            'rechazar' => ['admin', 'PUT', "/administrador/usuarios/{$m['nuevo_usuario']->id}/rechazar", []],
            'desactivar' => ['admin', 'PUT', "/administrador/usuarios/{$m['beto']->id}/desactivar", []],
            'reactivar' => ['admin', 'PUT', "/administrador/usuarios/{$m['beto']->id}/reactivar", []],
            'contrasena temporal' => ['admin', 'PUT', "/administrador/usuarios/{$m['beto']->id}/password", ['password' => 'temporal99', 'password_admin' => self::CLAVE]],
            'eliminar usuario' => ['admin', 'DELETE', "/administrador/usuarios/{$m['nuevo_usuario']->id}", []],
            'cambiar rol' => ['admin', 'PUT', "/administrador/usuarios/{$m['admin2']->id}/rol", ['rol' => 'verificador']],
            'copia de seguridad' => ['admin', 'POST', '/administrador/respaldo', ['password_admin' => self::CLAVE]],
            'autorizar exportacion' => ['admin', 'PUT', "/administrador/lotes/{$m['lote_verificado']->id}/autorizar-exportacion", $carga + ['pais_destino' => 'Argentina', 'ciudad_destino' => 'Buenos Aires', 'comprador' => 'Empresa carla', 'comprador_id' => $m['c_carla']->id,
                'medio_transporte' => 'barco', 'puerto_embarque' => 'arica', 'precio_productor_bs' => 1500, 'mostrar_precio' => true, 'lat_destino' => -34.6, 'lng_destino' => -58.4]],
            'datos de la carga' => ['admin', 'PUT', "/administrador/lotes/{$m['lote_exportado']->id}/carga", $carga],
            'estado del envio' => ['admin', 'POST', "/administrador/lotes/{$m['lote_exportado']->id}/envio", ['estado' => 'en_aduana', 'fecha' => $hoy, 'nota' => 'Revision', 'lugar' => 'Villazon', 'lat' => -22.09, 'lng' => -65.59, 'medio' => 'camion']],
            'enlace del chofer' => ['admin', 'POST', "/administrador/lotes/{$m['lote_exportado']->id}/enlace-chofer", []],
            'quitar enlace del chofer' => ['admin', 'DELETE', "/administrador/lotes/{$m['lote_exportado']->id}/enlace-chofer", []],
            'subir documento' => ['admin', 'POST', "/administrador/lotes/{$m['lote_exportado']->id}/documentos", ['tipo' => 'otro', 'nombre' => 'Papel', 'entidad' => 'SENAVEX', 'numero' => 'N-1', 'fecha_emision' => $ayer, 'publico' => true, 'archivo' => $this->pdf()]],
            'borrar documento' => ['admin', 'DELETE', "/administrador/documentos/{$m['documento']->id}", []],
            'foto de la cooperativa' => ['admin', 'POST', "/administrador/lotes/{$m['lote_exportado']->id}/fotos-entrega", ['foto' => $this->fotoDePrueba()]],
            'borrar foto de la cooperativa' => ['admin', 'DELETE', "/administrador/fotos-entrega/{$m['foto_coop']->id}", []],
            'responder pedido' => ['admin', 'PUT', "/administrador/pedidos/{$m['pedido']->id}/responder", ['accion' => 'ofertar', 'respuesta' => 'Te ofrezco', 'precio' => 310, 'moneda' => 'USD', 'unidad_precio' => 'qq', 'entrega' => 'FOB', 'lugar_entrega' => 'Arica', 'cantidad_oferta_qq' => 5, 'fecha_embarque' => now()->addMonth()->toDateString(), 'oferta_valida_hasta' => now()->addDays(10)->toDateString()]],
            'asignar comprador' => ['admin', 'PUT', "/administrador/lotes/{$m['lote_exportado']->id}/comprador", ['comprador_id' => $m['c_dario']->id]],
            'atender reclamo' => ['admin', 'PUT', "/administrador/reclamos/{$m['reclamo']->id}/atender", ['respuesta' => 'Lo vemos']],
        ];
    }

    /**
     * Cada pantalla que solo lee: [quien, direccion, filtros que acepta].
     *
     * @return array<int, array{0: ?string, 1: string, 2: array<string, mixed>}>
     */
    protected function lecturas(): array
    {
        $m = $this->m;
        $verificado = $m['lote_verificado']->codigo_trazabilidad;
        $exportado = $m['lote_exportado']->codigo_trazabilidad;

        return [
            [null, '/cambios', []],
            [null, "/trazabilidad/{$verificado}", []],
            [null, "/trazabilidad/{$exportado}", []],
            [null, "/trazabilidad/{$exportado}/seguimiento", []],
            [null, '/catalogo', ['buscar' => 'x', 'departamento' => 'La Paz', 'proceso' => 'lavado', 'variedad' => 'Typica', 'altitud_min' => 1000, 'puntaje_min' => 80, 'certificacion' => 'organico', 'disponibles' => 1, 'orden' => 'puntaje', 'pagina' => 1, 'mapa' => 0]],
            [null, '/catalogo/filtros', []],
            [null, "/trazabilidad/{$verificado}/certificaciones/{$m['certificacion']->id}", []],
            [null, '/chofer/' . $m['x_exportado']->token_chofer, []],
            ['ana', '/me', []],
            ['ana', '/me/resumen', []],
            ['vera', '/me/resumen', []],
            ['carla', '/me/resumen', []],
            ['admin', '/me/resumen', []],
            ['ana', '/notificaciones', []],
            ['vera', '/notificaciones', []],
            ['carla', '/notificaciones', []],
            ['admin', '/notificaciones', []],
            ['ana', '/configuracion', []],
            ['ana', '/catalogos/variedades-cafe', ['todas' => 1]],
            ['ana', '/productor/perfil', []],
            ['ana', '/parcelas', []],
            ['ana', '/cosechas', ['parcela_id' => $m['parcela']->id]],
            ['ana', '/productor/certificaciones', []],
            ['ana', "/productor/certificaciones/{$m['certificacion']->id}/archivo", []],
            ['ana', "/parcelas/{$m['parcela']->id}/clima", []],
            ['ana', "/parcelas/{$m['parcela']->id}/recomendaciones", []],
            ['ana', '/observaciones', ['parcela_id' => $m['parcela']->id]],
            ['ana', '/diagnosticos', ['parcela_id' => $m['parcela']->id]],
            ['ana', '/alertas', []],
            ['ana', '/control-calidad', ['cosecha_id' => $m['lote_nuevo']->id]],
            ['ana', '/etapas-procesamiento', ['cosecha_id' => $m['lote_nuevo']->id]],
            ['ana', '/inventario', ['parcela_id' => $m['parcela']->id, 'estado' => 'en_proceso']],
            ['ana', '/productor/historial-verificaciones', []],
            ['ana', '/productor/compradores', []],
            ['ana', "/productor/fotos-entrega/{$m['foto']->id}", []],
            ['carla', '/comprador/pedidos', []],
            ['carla', '/comprador/compras', []],
            ['carla', "/comprador/compras/{$m['lote_exportado']->id}/seguimiento", []],
            ['carla', "/comprador/fotos-entrega/{$m['foto']->id}", []],
            ['carla', "/comprador/compras/{$m['lote_exportado']->id}/parcela", []],
            ['carla', "/comprador/compras/{$m['lote_exportado']->id}/documentos/{$m['documento']->id}", []],
            ['carla', '/comprador/avisos', []],
            ['carla', '/comprador/guardados', []],
            ['carla', '/comprador/productores', []],
            ['vera', '/verificador/solicitudes', ['estado' => 'pendiente']],
            ['vera', "/verificador/solicitudes/{$m['lote_pendiente']->verificacion->id}", []],
            ['vera', '/verificador/mi-historial', []],
            ['admin', '/administrador/usuarios', ['rol' => 'productor', 'estado' => 'aprobado']],
            ['admin', '/administrador/reportes', []],
            ['admin', '/administrador/auditoria', ['buscar' => 'lote', 'desde' => now()->subYear()->toDateString(), 'hasta' => now()->addDay()->toDateString(), 'tipo' => 'lotes', 'pagina' => 1]],
            ['admin', '/administrador/archivo', ['desde' => now()->subDays(40)->toDateString(), 'hasta' => now()->toDateString()]],
            ['admin', '/administrador/lotes-para-exportar', []],
            ['admin', '/administrador/lotes-exportados', []],
            ['admin', "/administrador/lotes/{$m['lote_exportado']->id}/seguimiento", []],
            ['admin', "/administrador/lotes/{$m['lote_exportado']->id}/enlace-chofer", []],
            ['admin', "/administrador/lotes/{$m['lote_exportado']->id}/documentos", []],
            ['admin', "/administrador/documentos/{$m['documento']->id}/archivo", []],
            ['admin', "/administrador/fotos-entrega/{$m['foto']->id}", []],
            ['admin', '/administrador/pedidos', ['estado' => 'todos']],
            ['admin', '/administrador/compradores', []],
            ['admin', '/administrador/reclamos', ['estado' => 'pendiente']],
            ['admin', '/administrador/lotes/buscar', ['q' => 'LOTE', 'estado_inventario' => 'exportado', 'estado_verificacion' => 'verificado', 'desde' => now()->subYear()->toDateString(), 'hasta' => now()->toDateString()]],
        ];
    }

    /** Manda una peticion como alguien del mundo (o sin cuenta). Los archivos viajan como formulario. */
    protected function pedir(?string $quien, string $metodo, string $ruta, array $datos = [], array $cabeceras = [])
    {
        // Con un token de verdad, igual que el navegador
        $this->app['auth']->forgetGuards();
        if ($quien) {
            $cabeceras['Authorization'] = 'Bearer ' . $this->m[$quien]->createToken('prueba')->plainTextToken;
        }
        $archivos = array_filter($datos, fn ($v) => $v instanceof UploadedFile);
        if ($archivos) {
            return $this->call($metodo, "/api{$ruta}", array_diff_key($datos, $archivos), [], $archivos, $this->transformHeadersToServerVars(['Accept' => 'application/json'] + $cabeceras));
        }

        return $this->json($metodo, "/api{$ruta}", $datos, $cabeceras);
    }
}
