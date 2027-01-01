<?php

use App\Http\Controllers\Api\AdministradorController;
use App\Http\Controllers\Api\AjustesController;
use App\Http\Controllers\Api\AlertaController;
use App\Http\Controllers\Api\ArchivoController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CambiosController;
use App\Http\Controllers\Api\CertificacionController;
use App\Http\Controllers\Api\CatalogoCafeController;
use App\Http\Controllers\Api\CatalogoController;
use App\Http\Controllers\Api\ClimaController;
use App\Http\Controllers\Api\CompradorController;
use App\Http\Controllers\Api\ConfiguracionController;
use App\Http\Controllers\Api\ControlCalidadController;
use App\Http\Controllers\Api\CosechaController;
use App\Http\Controllers\Api\DiagnosticoController;
use App\Http\Controllers\Api\DocumentoExportacionController;
use App\Http\Controllers\Api\FotoEntregaController;
use App\Http\Controllers\Api\EtapaProcesamientoController;
use App\Http\Controllers\Api\GoogleAuthController;
use App\Http\Controllers\Api\InventarioController;
use App\Http\Controllers\Api\NotificacionController;
use App\Http\Controllers\Api\ObservacionController;
use App\Http\Controllers\Api\ParcelaController;
use App\Http\Controllers\Api\PedidoCompraController;
use App\Http\Controllers\Api\PasswordOlvidadaController;
use App\Http\Controllers\Api\ProductorController;
use App\Http\Controllers\Api\RecomendacionController;
use App\Http\Controllers\Api\SeguimientoController;
use App\Http\Controllers\Api\TrazabilidadController;
use App\Http\Controllers\Api\VerificacionController;
use Illuminate\Support\Facades\Route;

// Los {id} de las direcciones son siempre numeros: "/parcelas/abc" es un 404
// normal y no un error del sistema.
foreach (['id', 'documento', 'parcela', 'cosecha', 'observacione', 'control_calidad', 'etapas_procesamiento', 'inventario'] as $numero) {
    Route::pattern($numero, '[0-9]{1,18}');
}

// throttle:6,1 = maximo 6 intentos por minuto por IP, contra fuerza bruta
// en el login y spam de registros. Laravel responde 429 al superarlo.
// El tercer valor (login, catalogo...) es el nombre del contador: cada ruta
// cuenta aparte. Sin el, todas compartian uno solo y mirar el catalogo
// gastaba los intentos del login.
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1,registro');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1,login');
// "¿Olvidaste tu contraseña?": el pedido le llega al Administrador
Route::post('/password/olvide', [PasswordOlvidadaController::class, 'pedir'])->middleware('throttle:3,1,olvide');

// Las pantallas abiertas preguntan si hubo algo nuevo para ponerse al dia solas
Route::get('/cambios', [CambiosController::class, 'version'])->middleware('throttle:240,1,cambios');

// Login con Google (navegacion de pagina completa, no JSON -- ver GoogleAuthController).
Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])->middleware('throttle:10,1,google');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->middleware('throttle:10,1,google');

// Modulo 7 - Exportacion (RF18-22): pagina publica del Comprador, sin login.
Route::get('/trazabilidad/{codigo}', [TrazabilidadController::class, 'porCodigo'])->middleware('throttle:60,1,trazabilidad');
// Catalogo del cafe verificado: lo que ve cualquiera en el inicio, sin cuenta ni codigo
Route::get('/catalogo', [CatalogoCafeController::class, 'index'])->middleware('throttle:60,1,catalogo');
Route::get('/catalogo/filtros', [CatalogoCafeController::class, 'filtros'])->middleware('throttle:60,1,catalogo');
Route::post('/trazabilidad/{codigo}/reclamos', [TrazabilidadController::class, 'registrarReclamo'])->middleware('throttle:5,1,reclamo-publico');
// Donde esta el lote ahora, el camino que falta y la hora estimada de llegada
Route::get('/trazabilidad/{codigo}/seguimiento', [SeguimientoController::class, 'porCodigo'])->middleware('throttle:60,1,seguimiento');
Route::get('/trazabilidad/{codigo}/documentos/{id}', [DocumentoExportacionController::class, 'descargarPublico'])->middleware('throttle:30,1,descargas');
Route::get('/trazabilidad/{codigo}/certificaciones/{id}', [CertificacionController::class, 'descargarPublico'])->middleware('throttle:30,1,descargas');

// Celular del chofer: comparte su GPS con el enlace que le paso el Administrador (sin cuenta)
Route::get('/chofer/{token}', [SeguimientoController::class, 'chofer'])->middleware('throttle:30,1,chofer');
Route::post('/chofer/{token}/aceptar', [SeguimientoController::class, 'aceptarChofer'])->middleware('throttle:12,1,chofer-aceptar');
Route::post('/chofer/{token}/posiciones', [SeguimientoController::class, 'guardarPosiciones'])->middleware('throttle:30,1,chofer');
Route::post('/chofer/{token}/fotos', [SeguimientoController::class, 'subirFotoChofer'])->middleware('throttle:12,1,fotos-chofer');

// cuenta.activa: corta la sesion si el Administrador desactivo la cuenta.
// rol:...: guardia central de roles (app/Http/Middleware/VerificarRol.php).
// password.propia: con contraseña temporal (puesta por el Administrador)
// solo se permite /me, /me/password y /logout hasta que la persona cree la suya.
Route::middleware(['auth:sanctum', 'cuenta.activa', 'password.propia'])->group(function () {
    // Comunes a todos los roles
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/me', [AuthController::class, 'actualizarCuenta']);
    Route::put('/me/preferencias', [AuthController::class, 'actualizarPreferencias']);
    Route::put('/me/password', [AuthController::class, 'cambiarPassword'])->middleware('throttle:6,1,mi-password');
    Route::get('/me/resumen', [AjustesController::class, 'resumen']);
    Route::get('/notificaciones', [NotificacionController::class, 'index']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/configuracion', [ConfiguracionController::class, 'mostrar']);
    Route::get('/catalogos/variedades-cafe', [CatalogoController::class, 'variedadesCafe']);

    Route::middleware('rol:productor')->group(function () {
        // Modulo 1 - Produccion (RF01-03)
        Route::get('/productor/perfil', [ProductorController::class, 'show']);
        Route::put('/productor/perfil', [ProductorController::class, 'update']);

        Route::apiResource('parcelas', ParcelaController::class)->except(['show']);
        Route::apiResource('cosechas', CosechaController::class)->except(['show']);
        Route::put('/cosechas/{id}/beneficio', [CosechaController::class, 'beneficio']);

        // Certificaciones del productor (organico, comercio justo...)
        Route::get('/productor/certificaciones', [CertificacionController::class, 'index']);
        Route::post('/productor/certificaciones', [CertificacionController::class, 'store'])->middleware('throttle:20,1,subir');
        Route::delete('/productor/certificaciones/{id}', [CertificacionController::class, 'destroy']);
        Route::get('/productor/certificaciones/{id}/archivo', [CertificacionController::class, 'descargar']);

        // Modulo 2 - Monitoreo (RF04-05)
        Route::get('/parcelas/{id}/clima', [ClimaController::class, 'porParcela']);
        Route::get('/parcelas/{id}/recomendaciones', [RecomendacionController::class, 'porParcela']);
        Route::apiResource('observaciones', ObservacionController::class)->only(['index', 'store', 'update', 'destroy']);

        // Modulo 4 - Calidad (RF06-10)
        Route::get('/diagnosticos', [DiagnosticoController::class, 'index']);
        Route::post('/diagnosticos', [DiagnosticoController::class, 'store'])->middleware('throttle:20,1,diagnostico');
        Route::delete('/diagnosticos/{id}', [DiagnosticoController::class, 'destroy']);
        Route::get('/alertas', [AlertaController::class, 'index']);
        Route::put('/alertas/{id}/leida', [AlertaController::class, 'marcarLeida']);
        Route::put('/alertas/{id}/resuelta', [AlertaController::class, 'marcarResuelta']);
        Route::apiResource('control-calidad', ControlCalidadController::class)->only(['index', 'store', 'update', 'destroy']);

        // Modulo 5 - Procesamiento (RF11-12)
        Route::apiResource('etapas-procesamiento', EtapaProcesamientoController::class)->only(['index', 'store', 'update', 'destroy']);

        // Modulo 6 - Inventario (RF13)
        Route::apiResource('inventario', InventarioController::class)->only(['index', 'update']);
        Route::put('/inventario/{id}/limites', [InventarioController::class, 'definirLimites']);
        Route::post('/inventario/{id}/salida', [InventarioController::class, 'registrarSalida']);

        // Modulo 6 - Verificacion: lo que pide el productor
        Route::post('/cosechas/{id}/solicitar-verificacion', [VerificacionController::class, 'solicitar']);
        Route::get('/productor/historial-verificaciones', [VerificacionController::class, 'historialProductor']);

        // Que compradores se interesaron en su cafe y como les llego (sin sus datos privados)
        Route::get('/productor/compradores', [ProductorController::class, 'interesCompradores']);
        Route::get('/productor/fotos-entrega/{id}', [FotoEntregaController::class, 'verProductor']);
    });

    // Comprador (cliente): pedir cafe del catalogo y seguir lo que compro
    Route::middleware('rol:comprador')->group(function () {
        Route::get('/comprador/pedidos', [CompradorController::class, 'pedidos']);
        Route::post('/comprador/pedidos', [CompradorController::class, 'pedir'])->middleware('throttle:10,1,pedir');
        Route::put('/comprador/pedidos/{id}/cancelar', [CompradorController::class, 'cancelar']);
        Route::put('/comprador/pedidos/{id}/aceptar', [CompradorController::class, 'aceptar']);
        Route::put('/comprador/pedidos/{id}/muestra-recibida', [CompradorController::class, 'muestraRecibida']);
        Route::put('/comprador/idioma', [CompradorController::class, 'idioma']);
        Route::get('/comprador/compras', [CompradorController::class, 'compras']);
        // Donde esta su compra, con el punto exacto (la pagina del QR solo dice cerca de que ciudad)
        Route::get('/comprador/compras/{id}/seguimiento', [SeguimientoController::class, 'porCompra']);
        Route::put('/comprador/compras/{id}/recibido', [CompradorController::class, 'recibido']);
        Route::delete('/comprador/compras/{id}/recibido', [CompradorController::class, 'deshacerRecibido']);
        Route::post('/comprador/compras/{id}/fotos', [FotoEntregaController::class, 'subirComprador'])->middleware('throttle:20,1,fotos-entrega');
        Route::get('/comprador/fotos-entrega/{id}', [FotoEntregaController::class, 'verComprador']);
        Route::delete('/comprador/fotos-entrega/{id}', [FotoEntregaController::class, 'borrarComprador']);
        Route::post('/comprador/compras/{id}/reclamos', [CompradorController::class, 'reclamar'])->middleware('throttle:10,1,reclamar');
        Route::get('/comprador/compras/{id}/parcela', [CompradorController::class, 'parcelaGeojson'])->middleware('throttle:30,1,descargas');
        Route::get('/comprador/compras/{id}/documentos/{documento}', [CompradorController::class, 'descargarDocumento'])->middleware('throttle:30,1,descargas');
        // "Avisame cuando haya cafe asi"
        Route::get('/comprador/avisos', [CompradorController::class, 'avisos']);
        Route::post('/comprador/avisos', [CompradorController::class, 'crearAviso'])->middleware('throttle:20,1,avisos');
        Route::put('/comprador/avisos/{id}', [CompradorController::class, 'cambiarAviso'])->middleware('throttle:20,1,avisos');
        Route::delete('/comprador/avisos/{id}', [CompradorController::class, 'borrarAviso']);
        // "Guardados" (corazon) y quien cultiva el cafe
        Route::get('/comprador/guardados', [CompradorController::class, 'guardados']);
        Route::post('/comprador/guardados', [CompradorController::class, 'guardar'])->middleware('throttle:60,1,guardados');
        Route::delete('/comprador/guardados/{codigo}', [CompradorController::class, 'quitarGuardado']);
        Route::get('/comprador/productores', [CompradorController::class, 'productores']);
    });

    // Modulo 6 - Verificacion (RF14-17): rol Verificador
    Route::middleware('rol:verificador')->group(function () {
        Route::get('/verificador/solicitudes', [VerificacionController::class, 'index']);
        Route::get('/verificador/solicitudes/{id}', [VerificacionController::class, 'detalle']);
        Route::put('/verificador/solicitudes/{id}', [VerificacionController::class, 'resolver']);
        Route::get('/verificador/mi-historial', [VerificacionController::class, 'miHistorial']);
        Route::put('/verificador/parcelas/{id}/parametros-suelo', [VerificacionController::class, 'definirParametrosSuelo']);
        Route::put('/verificador/parcelas/{id}/deforestacion', [VerificacionController::class, 'revisarDeforestacion']);
    });

    // Administrador (RF23 exportacion, RF24-25 usuarios/roles, RF27 auditoria parcial)
    Route::middleware('rol:administrador')->group(function () {
        Route::put('/configuracion', [ConfiguracionController::class, 'actualizar']);
        Route::post('/administrador/catalogos/variedades-cafe', [CatalogoController::class, 'crearVariedadCafe']);
        Route::put('/administrador/catalogos/variedades-cafe/{id}', [CatalogoController::class, 'actualizarVariedadCafe']);
        Route::get('/administrador/usuarios', [AdministradorController::class, 'usuarios']);
        Route::post('/administrador/usuarios', [AdministradorController::class, 'crearUsuario']);
        Route::put('/administrador/usuarios/{id}/aprobar', [AdministradorController::class, 'aprobarUsuario']);
        Route::put('/administrador/usuarios/{id}/rechazar', [AdministradorController::class, 'rechazarUsuario']);
        Route::put('/administrador/usuarios/{id}/desactivar', [AdministradorController::class, 'desactivarUsuario']);
        Route::put('/administrador/usuarios/{id}/reactivar', [AdministradorController::class, 'reactivarUsuario']);
        // throttle: la confirmacion pide la contraseña del administrador; asi
        // no se puede probar muchas seguidas si alguien encuentra la sesion abierta.
        Route::put('/administrador/usuarios/{id}/password', [AdministradorController::class, 'restablecerPassword'])->middleware('throttle:6,1,password');
        Route::delete('/administrador/usuarios/{id}', [AdministradorController::class, 'eliminarUsuario']);
        Route::put('/administrador/usuarios/{id}/rol', [AdministradorController::class, 'cambiarRol']);
        Route::get('/administrador/reportes', [AdministradorController::class, 'reportes']);
        Route::get('/administrador/auditoria', [AdministradorController::class, 'auditoria']);
        // Archivo: todo lo hecho en un dia/mes/año, y la copia de seguridad completa (pide la contraseña del admin)
        Route::get('/administrador/archivo', [ArchivoController::class, 'periodo']);
        Route::post('/administrador/respaldo', [ArchivoController::class, 'respaldo'])->middleware('throttle:3,1,respaldo');
        Route::get('/administrador/lotes-para-exportar', [AdministradorController::class, 'lotesParaExportar']);
        Route::put('/administrador/lotes/{id}/autorizar-exportacion', [AdministradorController::class, 'autorizarExportacion']);
        Route::put('/administrador/lotes/{id}/carga', [AdministradorController::class, 'datosDeCarga']);
        Route::get('/administrador/lotes-exportados', [AdministradorController::class, 'lotesExportados']);
        Route::post('/administrador/lotes/{id}/envio', [AdministradorController::class, 'agregarEstadoEnvio']);
        Route::get('/administrador/lotes/{id}/seguimiento', [SeguimientoController::class, 'porLote']);
        Route::get('/administrador/lotes/{id}/enlace-chofer', [SeguimientoController::class, 'verEnlaceChofer']);
        Route::post('/administrador/lotes/{id}/enlace-chofer', [SeguimientoController::class, 'crearEnlaceChofer']);
        Route::delete('/administrador/lotes/{id}/enlace-chofer', [SeguimientoController::class, 'quitarEnlaceChofer']);
        // Documentos de exportacion (fitosanitario, certificado de origen, aduana)
        Route::get('/administrador/lotes/{id}/documentos', [DocumentoExportacionController::class, 'index']);
        Route::post('/administrador/lotes/{id}/documentos', [DocumentoExportacionController::class, 'store']);
        Route::delete('/administrador/documentos/{id}', [DocumentoExportacionController::class, 'destroy']);
        Route::get('/administrador/documentos/{id}/archivo', [DocumentoExportacionController::class, 'descargar']);
        // Fotos de los sacos al entregar
        Route::post('/administrador/lotes/{id}/fotos-entrega', [FotoEntregaController::class, 'subirAdministrador'])->middleware('throttle:20,1,fotos-entrega');
        Route::get('/administrador/fotos-entrega/{id}', [FotoEntregaController::class, 'verAdministrador']);
        Route::delete('/administrador/fotos-entrega/{id}', [FotoEntregaController::class, 'borrarAdministrador']);
        // Pedidos de los compradores y a que cuenta se le vendio cada lote
        Route::get('/administrador/pedidos', [PedidoCompraController::class, 'index']);
        Route::put('/administrador/pedidos/{id}/responder', [PedidoCompraController::class, 'responder']);
        Route::get('/administrador/compradores', [PedidoCompraController::class, 'compradores']);
        Route::put('/administrador/lotes/{id}/comprador', [PedidoCompraController::class, 'asignarComprador']);
        Route::get('/administrador/reclamos', [AdministradorController::class, 'reclamos']);
        Route::put('/administrador/reclamos/{id}/atender', [AdministradorController::class, 'atenderReclamo']);
        Route::get('/administrador/lotes/buscar', [AdministradorController::class, 'buscarLotes']);
    });
});
