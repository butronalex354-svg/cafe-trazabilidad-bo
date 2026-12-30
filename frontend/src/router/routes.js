const routes = [
  {
    // Inicio publico (como en AutoMaster): el cafe verificado, consultar un
    // lote por su codigo, ingresar o crear la cuenta. Sin sesion.
    path: '/',
    component: () => import('@/pages/InicioPage.vue'),
    meta: { inicio: true }
  },
  {
    path: '/login',
    component: () => import('@/pages/LoginPage.vue')
  },
  {
    path: '/registro',
    component: () => import('@/pages/RegisterPage.vue')
  },
  {
    // Con contraseña temporal (la puso el Administrador) se entra aqui
    // obligado, a crear la propia, antes de usar el sistema.
    path: '/cambiar-contrasena',
    component: () => import('@/pages/CambiarPasswordPage.vue'),
    meta: { requiresAuth: true }
  },
  {
    // A donde redirige el backend despues de un login con Google exitoso
    // (ver GoogleAuthController::callback), con el token en ?token=...
    path: '/auth/google/callback',
    component: () => import('@/pages/GoogleCallbackPage.vue')
  },
  {
    // RF19: pagina publica (sin login) a la que apunta el QR de cada lote.
    path: '/trazabilidad/:codigo',
    component: () => import('@/pages/TrazabilidadPublicaPage.vue')
  },
  {
    // Pantalla del chofer (sin login): con el enlace que le manda el
    // Administrador, su celular comparte el GPS durante el viaje.
    path: '/chofer/:token',
    component: () => import('@/pages/ChoferPage.vue')
  },
  {
    path: '/productor',
    component: () => import('@/layouts/MainLayout.vue'),
    meta: { requiresAuth: true, rol: 'productor' },
    children: [
      { path: '', component: () => import('@/pages/DashboardPage.vue') },
      { path: 'parcelas', component: () => import('@/pages/ParcelasPage.vue') },
      { path: 'produccion', component: () => import('@/pages/ProduccionPage.vue') },
      { path: 'monitoreo', component: () => import('@/pages/MonitoreoPage.vue') },
      { path: 'procesamiento', component: () => import('@/pages/ProcesamientoPage.vue') },
      { path: 'calidad', component: () => import('@/pages/CalidadPage.vue') },
      { path: 'inventario', component: () => import('@/pages/InventarioPage.vue') },
      { path: 'historial', component: () => import('@/pages/HistorialProductorPage.vue') }
    ]
  },
  {
    // Comprador (cliente): el cafe disponible, quien lo cultiva, lo que guardo,
    // sus pedidos, sus compras y sus avisos
    path: '/comprador',
    component: () => import('@/layouts/MainLayout.vue'),
    meta: { requiresAuth: true, rol: 'comprador' },
    children: [
      { path: '', component: () => import('@/pages/CompradorCatalogoPage.vue') },
      { path: 'mapa', component: () => import('@/pages/CompradorMapaPage.vue') },
      { path: 'productores', component: () => import('@/pages/CompradorProductoresPage.vue') },
      { path: 'guardados', component: () => import('@/pages/CompradorGuardadosPage.vue') },
      { path: 'pedidos', component: () => import('@/pages/CompradorPedidosPage.vue') },
      { path: 'compras', component: () => import('@/pages/CompradorComprasPage.vue') },
      { path: 'avisos', component: () => import('@/pages/CompradorAvisosPage.vue') }
    ]
  },
  {
    path: '/verificador',
    component: () => import('@/layouts/MainLayout.vue'),
    meta: { requiresAuth: true, rol: 'verificador' },
    children: [
      { path: '', component: () => import('@/pages/VerificadorPage.vue'), meta: { estadoFiltro: null } },
      { path: 'pendientes', component: () => import('@/pages/VerificadorPage.vue'), meta: { estadoFiltro: 'pendiente' } },
      { path: 'observados', component: () => import('@/pages/VerificadorPage.vue'), meta: { estadoFiltro: 'observado' } },
      { path: 'verificados', component: () => import('@/pages/VerificadorPage.vue'), meta: { estadoFiltro: 'verificado' } },
      { path: 'rechazados', component: () => import('@/pages/VerificadorPage.vue'), meta: { estadoFiltro: 'rechazado' } },
      { path: 'historial', component: () => import('@/pages/HistorialVerificadorPage.vue') }
    ]
  },
  {
    path: '/administrador',
    component: () => import('@/layouts/MainLayout.vue'),
    meta: { requiresAuth: true, rol: 'administrador' },
    children: [
      { path: '', component: () => import('@/pages/AdministradorPage.vue') },
      { path: 'auditoria', component: () => import('@/pages/AuditoriaPage.vue') },
      // Todo lo hecho por dia/mes/año (descargable) y la copia de seguridad completa
      { path: 'archivo', component: () => import('@/pages/ArchivoPage.vue') },
      { path: 'exportacion', component: () => import('@/pages/ExportacionPage.vue') },
      { path: 'pedidos', component: () => import('@/pages/PedidosCompraPage.vue') },
      { path: 'reclamos', component: () => import('@/pages/ReclamosPage.vue') },
      { path: 'buscar', component: () => import('@/pages/BuscarLotesPage.vue') },
      { path: 'catalogos', component: () => import('@/pages/CatalogosPage.vue') }
    ]
  },
  // Always leave this as last one,
  // but you can also remove it
  {
    path: '/:catchAll(.*)*',
    component: () => import('@/pages/ErrorNotFound.vue'),
  }
]

export default routes
