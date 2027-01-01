<template>
  <q-layout view="lHh Lpr lFf" :class="{ 'con-barra-celular': celular, 'con-panel-redondo': !celular }">
    <q-header class="bg-header-cafe">
      <q-toolbar>
        <q-btn v-if="!celular" flat dense round icon="menu" aria-label="Menú" @click="alternarMenu" />
        <img :src="logoCafeAndino" alt="Café Andino" class="brand-logo-header q-mx-sm" />
        <q-toolbar-title class="titulo-header">
          <span class="gt-xs">CaféTrace Bolivia</span>
          <!-- En un celular angosto no entra junto a los botones (el comprador tiene además ES/EN): queda el logo -->
          <span v-if="$q.screen.width >= (auth.rol === 'comprador' ? 430 : 350)" class="lt-sm">CaféTrace</span>
        </q-toolbar-title>

        <div v-if="auth.user" class="nombre-header text-caption q-mr-md">{{ auth.user.nombre }} · {{ etiquetaRol }}</div>

        <!-- El comprador puede usar el sistema en español o en inglés -->
        <SelectorIdioma v-if="auth.rol === 'comprador'" class="q-mr-sm" />

        <!-- Modo claro / oscuro, sin tener que entrar a Ajustes -->
        <InterruptorTema :model-value="tema" :ingles="enIngles" class="q-mr-sm" @update:model-value="cambiarTema" />

        <!-- Notificaciones: lo que la persona tiene pendiente según su rol (GET /notificaciones) -->
        <q-btn flat dense round icon="notifications" :aria-label="tl.notificaciones" @click="cargarNotificaciones">
          <q-badge v-if="totalNotificaciones" color="red" floating>{{ totalNotificaciones > 99 ? '99+' : totalNotificaciones }}</q-badge>
          <q-tooltip>{{ totalNotificaciones ? tl.tienesAvisos(totalNotificaciones) : tl.notificaciones }}</q-tooltip>
          <q-menu anchor="bottom right" self="top right" class="caja-tema menu-notificaciones" max-height="70vh">
            <div class="notif-cabecera">
              <div class="text-subtitle2 text-brown-9">{{ tl.notificaciones }}</div>
              <div class="text-caption text-grey-7">{{ tl.pendiente }}</div>
            </div>
            <q-separator />
            <q-list class="notif-lista">
              <q-item v-if="!notificaciones.length">
                <q-item-section avatar><q-icon name="notifications_none" color="grey-6" size="26px" /></q-item-section>
                <q-item-section class="text-grey-7">{{ tl.alDia }}</q-item-section>
              </q-item>
              <q-item v-for="(n, i) in notificaciones" :key="i" clickable v-close-popup class="notif-item" @click="irANotificacion(n)">
                <q-item-section avatar>
                  <q-avatar size="36px" :color="colorNotificacion(n.tipo)" text-color="white" :icon="n.icono" font-size="19px" />
                </q-item-section>
                <q-item-section>
                  <q-item-label class="text-weight-medium text-brown-9">{{ n.titulo }}</q-item-label>
                  <q-item-label caption lines="2">{{ n.texto }}</q-item-label>
                  <q-item-label caption class="text-grey-6">{{ cuandoNotificacion(n) }}</q-item-label>
                </q-item-section>
              </q-item>
              <q-item v-if="totalNotificaciones > notificaciones.length" dense>
                <q-item-section class="text-caption text-grey-7 text-center">
                  {{ tl.masN(totalNotificaciones - notificaciones.length) }}
                </q-item-section>
              </q-item>
            </q-list>
          </q-menu>
        </q-btn>

        <!-- Ajustes: panel completo (como en AutoMaster), ver components/PanelAjustes.vue -->
        <q-btn flat dense round icon="settings" class="q-ml-xs" :aria-label="tl.ajustes" @click="abrirAjustes()">
          <!-- Puntito: le falta registrar algo (celular, etc.) -->
          <q-badge v-if="auth.datosFaltantes.length" color="amber-8" floating rounded class="punto-falta" />
          <q-tooltip>{{ auth.datosFaltantes.length ? textoFaltantes(auth.datosFaltantes, enIngles) : tl.ajustes }}</q-tooltip>
        </q-btn>
      </q-toolbar>
    </q-header>

    <!-- En celular y tablet el menu lateral se reemplaza por la barra de abajo (BarraCelular) -->
    <q-drawer
      v-if="!celular"
      v-model="leftDrawerOpen"
      show-if-above
      :mini="miniState"
      :width="anchoDrawer"
      :mini-width="84"
    >
      <!-- Fondo oscuro continuo con el header y, encima, un panel flotante
           con esquinas redondeadas, efecto vidrio y opciones por grupos
           (diseño de referencia de iconsax, con los colores del sistema). -->
      <div class="column full-height bg-drawer-cafe">
        <div class="panel-menu" :class="{ 'panel-menu--mini': miniState }">
          <div class="panel-cabecera">
            <span class="panel-logo-fondo"><img :src="logoCafeAndino" alt="Café Andino" class="panel-logo" /></span>
            <div v-if="!miniState" class="panel-marca">
              <div class="panel-marca-nombre">CaféTrace</div>
              <div class="panel-marca-sub">{{ etiquetaRol }}</div>
            </div>
            <button
              type="button"
              class="panel-achicar"
              :aria-label="miniState ? 'Mostrar el menú con nombres' : 'Achicar el menú a solo íconos'"
              @click="alternarMini"
            >
              <q-icon :name="miniState ? 'o_keyboard_double_arrow_right' : 'o_keyboard_double_arrow_left'" size="18px" />
              <q-tooltip anchor="center right" self="center left">{{ miniState ? 'Mostrar nombres' : 'Solo íconos' }}</q-tooltip>
            </button>
          </div>

          <div class="panel-separador"></div>

          <div ref="navEl" class="col panel-nav">
            <!-- La "burbuja" dorada que se desliza hasta la opcion activa -->
            <div class="nav-indicador" :class="{ 'nav-indicador--oculto': !indicador.visible }" :style="estiloIndicador"></div>

            <template v-for="(item, idx) in itemsMenu" :key="item.ruta || item.label">
              <!-- linea fina entre grupos de opciones -->
              <div v-if="idx > 0 && item.grupo !== itemsMenu[idx - 1].grupo" class="panel-separador panel-separador--nav"></div>
              <div
                :ref="el => { if (el) itemEls[idx] = el }"
                class="nav-item"
                :class="{ 'nav-item--activo': idx === indiceActivo, 'nav-item--mini': miniState }"
                role="link"
                tabindex="0"
                @click="irA(item)"
                @keydown.enter="irA(item)"
              >
                <q-icon :name="'o_' + item.icono" size="20px" class="nav-item-icono" />
                <span v-if="!miniState" class="nav-item-label">{{ item.label }}</span>
                <span v-if="item.badge" class="nav-badge" :class="{ 'nav-badge--mini': miniState }">{{ item.badge }}</span>
                <!-- Achicado (solo iconos): el nombre aparece flotando al lado -->
                <q-tooltip v-if="miniState" anchor="center right" self="center left" class="bg-brown-9 text-body2">
                  {{ item.label }}
                </q-tooltip>
              </div>
            </template>
          </div>

          <div class="panel-separador"></div>

          <div class="panel-pie">
            <div class="nav-item" :class="{ 'nav-item--mini': miniState }" role="button" tabindex="0" @click="abrirAjustes()" @keydown.enter="abrirAjustes()">
              <q-icon name="o_account_circle" size="20px" class="nav-item-icono" />
              <span v-if="!miniState" class="nav-item-label">{{ auth.user?.nombre || tl.miCuenta }}</span>
              <q-tooltip v-if="miniState" anchor="center right" self="center left" class="bg-brown-9 text-body2">{{ tl.miCuenta }}</q-tooltip>
            </div>
            <div class="nav-item nav-item--salir" :class="{ 'nav-item--mini': miniState }" role="button" tabindex="0" @click="cerrarSesion" @keydown.enter="cerrarSesion">
              <q-icon name="o_logout" size="20px" class="nav-item-icono" />
              <span v-if="!miniState" class="nav-item-label">{{ tl.cerrarSesion }}</span>
              <q-tooltip v-if="miniState" anchor="center right" self="center left" class="bg-brown-9 text-body2">{{ tl.cerrarSesion }}</q-tooltip>
            </div>
          </div>
        </div>
      </div>
    </q-drawer>

    <q-page-container>
      <div v-if="sinNada" class="sin-conexion q-ma-md" role="alert">
        <q-icon name="cloud_off" size="56px" color="brown-6" />
        <div class="text-subtitle1 text-brown-9 q-mt-sm">{{ tl.sinConexion }}</div>
        <div class="text-body2 text-grey-8">{{ tl.sinConexionAyuda }}</div>
        <q-btn unelevated no-caps color="brown-8" icon="refresh" :label="tl.reintentar" class="q-mt-md" @click="cargarDeNuevo" />
      </div>
      <div v-else-if="sinConexion" class="sin-conexion sin-conexion--parte q-mx-md q-mt-md" role="alert">
        <q-icon name="cloud_off" size="22px" color="brown-7" />
        <span class="col text-body2 text-brown-9">{{ tl.sinConexionParte }}</span>
        <q-btn flat dense no-caps color="brown-8" icon="refresh" :label="tl.reintentar" @click="cargarDeNuevo" />
      </div>
      <router-view v-slot="{ Component }">
        <component :is="Component" v-show="!sinNada" :key="vuelta" />
      </router-view>
    </q-page-container>

    <BarraCelular
      v-if="celular"
      :items="itemsBarra"
      :rutas-atajos="atajosBarra"
      :nombre="auth.user?.nombre || ''"
      :rol="etiquetaRol"
      :ingles="enIngles"
      @salir="cerrarSesion"
    />

    <PanelAjustes
      v-model="dlgAjustes"
      :editar="campoAjustes"
      :tamano-texto="tamanoTexto"
      :opciones-tamano="opcionesTamano"
      @cambiar-tamano="cambiarTamanoTexto"
      @abrir-color="abrirColorSistema"
      @abrir-ayuda="dlgAyuda = true"
      @salir="cerrarSesion"
    />

    <!-- Color del sistema (solo Administrador: afecta a todos los usuarios) -->
    <q-dialog v-model="dlgColorSistema">
      <q-card class="caja-tema" style="min-width: 300px; max-width: 400px; width: 100%">
        <q-card-section>
          <div class="text-h6 text-brown-9">Color del sistema</div>
          <div class="text-caption text-grey-7">Este color se aplica para todos los usuarios del sistema</div>
        </q-card-section>
        <q-card-section class="text-center">
          <input type="color" v-model="colorSistema" class="selector-color" />
          <div class="text-caption text-grey-7 q-mt-sm">{{ colorSistema }}</div>
        </q-card-section>
        <q-card-actions align="right" class="q-px-md q-pb-md">
          <q-btn flat label="Restablecer" color="grey-8" no-caps @click="restablecerColorSistema" />
          <q-btn unelevated color="brown-8" label="Guardar" no-caps :loading="guardandoColor" @click="guardarColorSistema" />
        </q-card-actions>
      </q-card>
    </q-dialog>

    <!-- Ayuda y soporte: contenido distinto segun el rol -->
    <q-dialog v-model="dlgAyuda">
      <q-card class="caja-tema" style="min-width: 300px; max-width: 460px; width: 100%">
        <q-card-section>
          <div class="text-h6 text-brown-9">{{ tl.ayuda }}</div>
          <div class="text-caption text-grey-7">{{ etiquetaRol }}</div>
        </q-card-section>
        <q-card-section>
          <q-list>
            <q-item v-for="(item, idx) in ayudaRol" :key="idx">
              <q-item-section avatar><q-icon :name="item.icono" color="brown-7" /></q-item-section>
              <q-item-section>
                <q-item-label class="text-weight-medium">{{ item.titulo }}</q-item-label>
                <q-item-label caption>{{ item.texto }}</q-item-label>
              </q-item-section>
            </q-item>
          </q-list>
        </q-card-section>
        <q-card-actions align="right" class="q-px-md q-pb-md">
          <q-btn flat :label="tl.cerrar" color="grey-8" no-caps v-close-popup />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-layout>
</template>

<script setup>
import { ref, reactive, computed, watch, onMounted, onBeforeUnmount, onBeforeUpdate, nextTick } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { useAuthStore } from '@/stores/auth'
import { useCalidadStore } from '@/stores/calidad'
import { useVerificacionStore } from '@/stores/verificacion'
import { useAdministradorStore } from '@/stores/administrador'
import { useCompradorStore } from '@/stores/comprador'
import { api } from '@/boot/axios'
import { alCambiarDatos, alVolverLaConexion } from '@/utils/enVivo'
import { empezarPantalla, sinConexion, sinNada } from '@/utils/conexion'
import logoCafeAndino from '@/assets/logo-cafe-andino-badge.png'
import BarraCelular from '@/components/BarraCelular.vue'
import PanelAjustes from '@/components/PanelAjustes.vue'
import SelectorIdioma from '@/components/SelectorIdioma.vue'
import InterruptorTema from '@/components/InterruptorTema.vue'
import { idioma, alCambiarIdioma, cambiarIdioma, idiomaElegido } from '@/utils/idioma'
import { textoFaltantes, motivoFaltantes } from '@/utils/datosFaltantes'

const auth = useAuthStore()
const calidad = useCalidadStore()
const verificacion = useVerificacionStore()
const admin = useAdministradorStore()
const comprador = useCompradorStore()
const route = useRoute()
const router = useRouter()
const $q = useQuasar()

// Tamano de letra (como en el celular). Primero se probo con CSS "zoom",
// pero en el navegador del celular no recalculaba bien el ancho de la
// pantalla (dejaba una franja en blanco al costado). Ahora se cambia el
// tamano base de la letra de verdad (font-size del <html>), que es lo que
// usan los navegadores/celulares para su propio "tamano de texto" - eso si
// se recalcula bien el ancho en cualquier pantalla. El resto de las medidas
// clave (alto de filas del menu, iconos, tarjetas) estan en "rem" en vez de
// "px" para que crezcan junto con el texto y no se corten.
const opcionesTamano = [
  { label: 'Pequeño', valor: 0.9 },
  { label: 'Normal', valor: 1 },
  { label: 'Grande', valor: 1.15 }
]
const tamanoTexto = ref(Number(localStorage.getItem('tamanoTexto')) || 1)

function aplicarTamanoTexto (valor) {
  document.documentElement.style.fontSize = `${16 * valor}px`
}

function cambiarTamanoTexto (valor) {
  tamanoTexto.value = valor
  localStorage.setItem('tamanoTexto', valor)
  aplicarTamanoTexto(valor)
}

aplicarTamanoTexto(tamanoTexto.value)

// Modo claro/oscuro: preferencia personal de este navegador (a diferencia
// del "Color del sistema", que es una config unica que pone el Administrador
// para todos). Se aplica con un atributo en <html> para que el CSS de
// app.scss lo pueda sobreescribir todo junto.
const tema = ref(localStorage.getItem('tema') || 'claro')

function aplicarTema (valor) {
  document.documentElement.setAttribute('data-tema', valor)
}

function cambiarTema (valor) {
  tema.value = valor
  localStorage.setItem('tema', valor)
  aplicarTema(valor)
}

aplicarTema(tema.value)

// Arranca en false: en pantalla angosta no se quiere tapar el contenido con
// el overlay del menu apenas se carga la pagina. En pantalla ancha da igual
// (show-if-above lo mantiene siempre visible sin importar este valor).
const leftDrawerOpen = ref(false)
// En pantalla ancha (desktop), el boton hamburguesa colapsa el menu a una
// franja angosta de solo iconos (con el nombre en un tooltip al pasar el
// mouse). En pantalla angosta (celular/ventana chica) el menu ya arranca
// oculto por completo, asi que ahi el boton tiene que mostrarlo/ocultarlo
// entero en vez de "encogerlo" - si no, no hay forma de volver a abrirlo.
// Se recuerda en este navegador si el menu quedo achicado (solo iconos).
const miniState = ref((() => { try { return localStorage.getItem('menu_mini') === '1' } catch { return false } })())

function alternarMini () {
  miniState.value = !miniState.value
  try { localStorage.setItem('menu_mini', miniState.value ? '1' : '0') } catch { /* sin almacenamiento */ }
}

function alternarMenu () {
  if ($q.screen.lt.md) {
    leftDrawerOpen.value = !leftDrawerOpen.value
  } else {
    alternarMini()
  }
}

// En celular, 230px tapaba casi toda la pantalla (se veia muy invasivo).
// Se deja un poco de fondo visible siempre, sin pasar de 260px en pantallas
// grandes ni angostarse tanto que el texto de los items no entre.
const anchoDrawer = computed(() => Math.min(268, Math.max(230, $q.screen.width * 0.78)))

// Textos del panel: en inglés solo para el comprador que lo eligió
const TEXTOS_PANEL = {
  es: {
    notificaciones: 'Notificaciones',
    pendiente: 'Lo que tienes pendiente',
    alDia: 'Estás al día: no tienes nada pendiente.',
    tienesAvisos: n => `Tienes ${n} ${n === 1 ? 'aviso' : 'avisos'}`,
    masN: n => `y ${n} más…`,
    ajustes: 'Ajustes',
    miCuenta: 'Mi cuenta',
    cerrarSesion: 'Cerrar sesión',
    sinConexion: 'No hay conexión',
    sinConexionAyuda: 'Tus datos están guardados, pero ahora no se pueden mostrar. Cuando vuelva el internet, esta pantalla se carga sola.',
    sinConexionParte: 'No hay conexión: lo que ves puede estar incompleto.',
    reintentar: 'Reintentar',
    ayuda: 'Ayuda y soporte',
    cerrar: 'Cerrar',
    ahora: 'ahora',
    haceMin: m => `hace ${m} min`,
    haceH: h => `hace ${h} h`,
    hoy: 'hoy',
    ayer: 'ayer',
    comprador: 'Comprador',
    menuComprador: [
      { label: 'Café disponible', detalle: 'Lotes verificados', corto: 'Café' },
      { label: 'Mapa del café', detalle: 'Las parcelas, en vivo', corto: 'Mapa' },
      { label: 'Productores', detalle: 'Quién cultiva el café' },
      { label: 'Guardados', detalle: 'Tus favoritos, para comparar' },
      { label: 'Mis pedidos', detalle: 'Lo que pediste', corto: 'Pedidos' },
      { label: 'Mis compras', detalle: 'Envío y documentos', corto: 'Compras' },
      { label: 'Mis avisos', detalle: 'Cuando haya café así', corto: 'Avisos' }
    ]
  },
  en: {
    notificaciones: 'Notifications',
    pendiente: 'What needs your attention',
    alDia: "You're all caught up.",
    tienesAvisos: n => `You have ${n} ${n === 1 ? 'notice' : 'notices'}`,
    masN: n => `and ${n} more…`,
    ajustes: 'Settings',
    miCuenta: 'My account',
    cerrarSesion: 'Sign out',
    sinConexion: 'No connection',
    sinConexionAyuda: 'Your data is safe, but it cannot be shown right now. When the internet is back, this screen loads by itself.',
    sinConexionParte: 'No connection: what you see may be incomplete.',
    reintentar: 'Try again',
    ayuda: 'Help and support',
    cerrar: 'Close',
    ahora: 'now',
    haceMin: m => `${m} min ago`,
    haceH: h => `${h} h ago`,
    hoy: 'today',
    ayer: 'yesterday',
    comprador: 'Buyer',
    menuComprador: [
      { label: 'Available coffee', detalle: 'Verified lots', corto: 'Coffee' },
      { label: 'Coffee map', detalle: 'The farms, live', corto: 'Map' },
      { label: 'Producers', detalle: 'Who grows the coffee' },
      { label: 'Saved', detalle: 'Your favorites, to compare' },
      { label: 'My requests', detalle: 'What you asked for', corto: 'Requests' },
      { label: 'My purchases', detalle: 'Shipment and documents', corto: 'Purchases' },
      { label: 'My alerts', detalle: 'When there is coffee like this', corto: 'Alerts' }
    ]
  }
}
const enIngles = computed(() => auth.rol === 'comprador' && idioma.value === 'en')
const tl = computed(() => TEXTOS_PANEL[enIngles.value ? 'en' : 'es'])

// La pantalla se queda sin datos por el internet: se carga otra vez entera
const vuelta = ref(0)
function cargarDeNuevo () {
  empezarPantalla()
  vuelta.value++
  cargarNotificaciones()
}
alVolverLaConexion(cargarDeNuevo)

const etiquetaRol = computed(() => {
  const nombres = { productor: 'Productor', verificador: 'Verificador', administrador: 'Administrador', comprador: tl.value.comprador }
  return nombres[auth.rol] || ''
})


const inicialesUsuario = computed(() => {
  const nombre = auth.user?.nombre || ''
  return nombre.split(' ').map(p => p[0]).join('').slice(0, 2).toUpperCase()
})

// El menu lateral, como en el diseño de Figma del usuario: los modulos que
// todavia no estan construidos quedan visibles (para que se vea el mapa
// completo del sistema) pero avisan "proximamente" en vez de dar un 404.
const itemsMenu = computed(() => {
  if (auth.rol === 'administrador') {
    return [
      { label: 'Panel', detalle: 'Usuarios y reportes', icono: 'dashboard', ruta: '/administrador', grupo: 1 },
      { label: 'Buscar lotes', detalle: 'Búsqueda general', icono: 'travel_explore', ruta: '/administrador/buscar', grupo: 1 },
      { label: 'Pedidos', detalle: 'Pedidos de compradores', icono: 'shopping_bag', ruta: '/administrador/pedidos', grupo: 2, badge: admin.pedidosPendientes || null },
      { label: 'Reclamos', detalle: 'Reclamos de compradores', icono: 'support_agent', ruta: '/administrador/reclamos', grupo: 2, badge: admin.reclamosPendientes || null },
      { label: 'Exportación', detalle: 'Autorizar lotes verificados', icono: 'local_shipping', ruta: '/administrador/exportacion', grupo: 2, badge: admin.lotesParaExportar.length || null },
      { label: 'Auditoría', detalle: 'Historial de cambios', icono: 'history', ruta: '/administrador/auditoria', grupo: 3 },
      { label: 'Archivo', detalle: 'Todo lo hecho por fechas', icono: 'folder_open', ruta: '/administrador/archivo', grupo: 3 }
    ]
  }
  if (auth.rol === 'verificador') {
    return [
      { label: 'Todas', detalle: 'Todas las solicitudes', icono: 'list_alt', ruta: '/verificador', grupo: 1 },
      { label: 'Pendientes', detalle: 'Por revisar', icono: 'schedule', ruta: '/verificador/pendientes', grupo: 1, badge: verificacion.pendientes || null },
      { label: 'Observados', detalle: 'Con correcciones pedidas', icono: 'visibility', ruta: '/verificador/observados', grupo: 2 },
      { label: 'Verificados', detalle: 'Ya aprobados', icono: 'check_circle', ruta: '/verificador/verificados', grupo: 2 },
      { label: 'Rechazados', detalle: 'No aprobados', icono: 'cancel', ruta: '/verificador/rechazados', grupo: 2 }
    ]
  }
  if (auth.rol === 'comprador') {
    const [cafe, mapa, productores, guardados, pedidos, compras, avisos] = tl.value.menuComprador
    return [
      { ...cafe, icono: 'local_cafe', ruta: '/comprador', grupo: 1 },
      { ...mapa, icono: 'map', ruta: '/comprador/mapa', grupo: 1 },
      { ...productores, icono: 'agriculture', ruta: '/comprador/productores', grupo: 1 },
      { ...guardados, icono: 'favorite_border', ruta: '/comprador/guardados', grupo: 1 },
      { ...pedidos, icono: 'shopping_bag', ruta: '/comprador/pedidos', grupo: 2, badge: comprador.pedidosAbiertos || null },
      { ...compras, icono: 'local_shipping', ruta: '/comprador/compras', grupo: 2 },
      { ...avisos, icono: 'notifications_active', ruta: '/comprador/avisos', grupo: 2 }
    ]
  }
  if (auth.rol !== 'productor') {
    return [{ label: 'Dashboard', detalle: '', icono: 'dashboard', ruta: `/${auth.rol}` }]
  }
  return [
    { label: 'Inicio', detalle: 'Resumen general', icono: 'home', ruta: '/productor', grupo: 1 },
    { label: 'Parcelas', detalle: 'Gestión de parcelas', icono: 'map', ruta: '/productor/parcelas', grupo: 1 },
    { label: 'Producción', detalle: 'Cosechas y lotes', icono: 'agriculture', ruta: '/productor/produccion', grupo: 1 },
    { label: 'Monitoreo', detalle: 'Clima y observaciones', icono: 'wb_cloudy', ruta: '/productor/monitoreo', grupo: 2 },
    { label: 'Procesamiento', detalle: 'Etapas post-cosecha', icono: 'settings_suggest', ruta: '/productor/procesamiento', grupo: 2 },
    { label: 'Calidad', detalle: 'Diagnóstico IA', icono: 'eco', ruta: '/productor/calidad', grupo: 2 },
    { label: 'Inventario', detalle: 'Stock por lote', icono: 'inventory_2', ruta: '/productor/inventario', grupo: 2 },
    { label: 'Alertas', detalle: 'Plagas y avisos', icono: 'notifications_active', ruta: '/productor/calidad?seccion=alertas', grupo: 3, badge: calidad.alertasNoLeidas }
  ]
})

// Celular y tablet (< 1024px): barra flotante abajo, como una app, en vez del menu lateral.
const celular = computed(() => $q.screen.lt.md)

// La barra usa las mismas secciones del menu lateral, con nombres cortos para
// que entren, mas las que en escritorio estan en el menu de Ajustes.
const NOMBRES_CORTOS = { '/administrador/buscar': 'Buscar', '/administrador/exportacion': 'Exportar' }
const EXTRAS_BARRA = {
  productor: [{ label: 'Historial de verificaciones', icono: 'fact_check', ruta: '/productor/historial' }],
  verificador: [{ label: 'Mi historial', icono: 'history', ruta: '/verificador/historial' }],
  administrador: [{ label: 'Catálogos', icono: 'category', ruta: '/administrador/catalogos' }]
}
const itemsBarra = computed(() => [
  ...itemsMenu.value.map(i => ({ ...i, corto: i.corto || NOMBRES_CORTOS[i.ruta] })),
  ...(EXTRAS_BARRA[auth.rol] || [])
])
// Los 4 accesos fijos de la barra por rol; lo demas va en "Más"
const atajosBarra = computed(() => ({
  productor: ['/productor', '/productor/parcelas', '/productor/produccion', '/productor/calidad'],
  verificador: ['/verificador', '/verificador/pendientes', '/verificador/observados', '/verificador/verificados'],
  administrador: ['/administrador', '/administrador/pedidos', '/administrador/reclamos', '/administrador/exportacion'],
  comprador: ['/comprador', '/comprador/mapa', '/comprador/pedidos', '/comprador/compras']
}[auth.rol] || itemsMenu.value.slice(0, 4).map(i => i.ruta)))

// --- Campana de notificaciones (datos reales del backend) ---
// Productor: alertas sin leer y lo que decidió el verificador.
// Verificador: lotes esperando revisión. Administrador: cuentas por
// aprobar, reclamos, lotes para exportar y copia de seguridad atrasada.
// Se actualiza al entrar, al cambiar de pantalla y cada minuto.
const notificaciones = ref([])
const totalNotificaciones = ref(0)
let temporizadorNotificaciones = null

async function cargarNotificaciones () {
  if (!auth.user || auth.user.debe_cambiar_password) return
  try {
    const { data } = await api.get('/notificaciones')
    notificaciones.value = data.items || []
    totalNotificaciones.value = data.total || 0
  } catch {
    // sin conexión: se queda con lo último que cargó
  }
}

function irANotificacion (n) {
  if (n.ruta) router.push(n.ruta)
}

const COLORES_NOTIFICACION = {
  alerta_plaga: 'negative',
  alerta_stock: 'orange-8',
  alerta_suelo: 'brown-6',
  verificacion_verificado: 'positive',
  verificacion_observado: 'amber-8',
  verificacion_rechazado: 'negative',
  solicitud_pendiente: 'blue-7',
  cuenta_pendiente: 'primary',
  reclamo_pendiente: 'deep-orange-7',
  lote_para_exportar: 'teal-7',
  copia_atrasada: 'indigo-6',
  password_olvidada: 'purple-6',
  pedido_compra: 'teal-7',
  pedido_muestra: 'brown-6',
  oferta_aceptada: 'green-8',
  pedido_respondido: 'blue-7',
  pedido_ofertado: 'green-7',
  pedido_enviada: 'indigo-6',
  pedido_vendido: 'positive',
  pedido_cerrado: 'grey-7',
  reclamo_respondido: 'deep-orange-6',
  cafe_nuevo: 'amber-9',
  interes_comprador: 'teal-7',
  cafe_recibido: 'green-7',
  entrega_confirmada: 'green-8',
  foto_chofer: 'brown-6',
  entrega_no_coincide: 'negative',
  camion_sin_senal: 'orange-9',
  camion_parado: 'amber-9',
  camion_fuera_de_ruta: 'negative',
  camion_llego_puerto: 'light-blue-8',
  camion_llego_destino: 'green-8',
  viaje_llego_puerto: 'light-blue-8',
  viaje_llego_destino: 'green-8',
  envio_listo_transporte: 'grey-7',
  envio_en_transito: 'blue-7',
  envio_en_aduana: 'orange-8',
  envio_entregado: 'positive'
}
const colorNotificacion = tipo => COLORES_NOTIFICACION[tipo] || 'brown-7'

// "hace 5 min" · "hace 3 h" · "hoy" · "ayer" · "28/11/2026" (hora de Bolivia)
function cuandoNotificacion (n) {
  if (!n.fecha) return ''
  const f = new Date(n.fecha)
  const dia = d => d.toLocaleDateString('en-CA', { timeZone: 'America/La_Paz' })
  const ahora = new Date()
  const ayer = new Date(ahora.getTime() - 24 * 3600 * 1000)
  if (!n.solo_dia) {
    const minutos = Math.floor((ahora - f) / 60000)
    if (minutos < 1) return tl.value.ahora
    if (minutos < 60) return tl.value.haceMin(minutos)
    if (minutos < 24 * 60) return tl.value.haceH(Math.floor(minutos / 60))
  }
  if (dia(f) === dia(ahora)) return tl.value.hoy
  if (dia(f) === dia(ayer)) return tl.value.ayer
  return f.toLocaleDateString(enIngles.value ? 'en-US' : 'es-BO', { timeZone: 'America/La_Paz', day: '2-digit', month: '2-digit', year: 'numeric' })
}

onMounted(() => {
  cargarNotificaciones()
  temporizadorNotificaciones = setInterval(cargarNotificaciones, 60000)
})
onBeforeUnmount(() => clearInterval(temporizadorNotificaciones))

// Cuando alguien guarda algo: la campana y los globitos del menú se ponen al
// día solos. Lo que ya recarga la pantalla abierta no se pide dos veces (y
// así tampoco se le cambia el filtro que eligió en esa pantalla).
alCambiarDatos(() => {
  const en = (ruta) => route.path.startsWith(ruta)
  return Promise.all([
    cargarNotificaciones(),
    auth.rol === 'productor' && !en('/productor/calidad') ? calidad.cargarAlertas() : null,
    auth.rol === 'verificador' ? verificacion.cargarContadorPendientes() : null,
    auth.rol === 'administrador' && !en('/administrador/reclamos') ? admin.cargarReclamos('pendiente') : null,
    auth.rol === 'administrador' && !en('/administrador/exportacion') ? admin.cargarLotesParaExportar() : null,
    auth.rol === 'administrador' ? admin.contarPedidosPendientes() : null,
    auth.rol === 'comprador' && !en('/comprador/pedidos') ? comprador.cargarPedidos() : null,
    auth.rol === 'comprador' && !en('/comprador/guardados') ? comprador.cargarGuardados() : null
  ])
})
watch(() => route.fullPath, () => cargarNotificaciones())

// Carga el conteo real de alertas no leidas para el globito del menu
// (Modulo 4 - Calidad, RF09), apenas entra el productor al sistema.
onMounted(() => {
  if (auth.rol === 'productor') {
    calidad.cargarAlertas()
  }
  if (auth.rol === 'verificador') {
    verificacion.cargarContadorPendientes()
  }
  if (auth.rol === 'administrador') {
    admin.cargarReclamos('pendiente')
    admin.cargarLotesParaExportar()
    admin.contarPedidosPendientes().catch(() => {})
  }
  if (auth.rol === 'comprador') {
    comprador.cargarPedidos().catch(() => {})
    comprador.cargarGuardados().catch(() => {})
    sincronizarIdiomaComprador()
  }
})

// Si en este navegador todavía no eligió idioma, se usa el de su cuenta;
// si ya eligió uno distinto, ese pasa a ser el de su cuenta.
function sincronizarIdiomaComprador () {
  const deLaCuenta = auth.user?.idioma
  if (deLaCuenta !== 'es' && deLaCuenta !== 'en') return
  if (!idiomaElegido()) {
    if (deLaCuenta !== idioma.value) cambiarIdioma(deLaCuenta)
  } else if (deLaCuenta !== idioma.value) {
    comprador.guardarIdioma(idioma.value)
    auth.guardarUsuario({ ...auth.user, idioma: idioma.value })
  }
}

// El comprador cambia de idioma: se guarda en su cuenta (sus correos y su
// campana llegan en ese idioma) y la campana se vuelve a cargar
const dejarDeEscucharIdioma = alCambiarIdioma((nuevo) => {
  if (auth.rol !== 'comprador') return
  if (auth.user) auth.guardarUsuario({ ...auth.user, idioma: nuevo })
  comprador.guardarIdioma(nuevo).then(() => cargarNotificaciones())
})
onBeforeUnmount(dejarDeEscucharIdioma)

function esRutaActual (ruta) {
  // "ruta" puede traer un query string pegado (ej. "/productor/calidad?seccion=alertas"),
  // asi que se compara solo la parte del path, no la URL completa.
  return !!ruta && route.path === ruta.split('?')[0]
}

// "Burbuja" flotante que marca SOLO la seccion activa (no sigue al mouse en
// hover, el usuario pidio que el efecto pase nomas al hacer clic/navegar).
// Como entre grupos hay lineas separadoras, la posicion ya no se calcula con
// el indice: se mide la opcion activa en pantalla (tambien sirve cuando
// cambia el tamaño de letra o se achica el menu).
const navEl = ref(null)
const itemEls = ref([])
onBeforeUpdate(() => { itemEls.value = [] })
const indicador = reactive({ y: 0, alto: 0, visible: false })

const indiceActivo = computed(() => itemsMenu.value.findIndex(i => esRutaActual(i.ruta)))

function medirIndicador () {
  const el = itemEls.value[indiceActivo.value]
  if (!el) { indicador.visible = false; return }
  indicador.y = el.offsetTop
  indicador.alto = el.offsetHeight
  indicador.visible = true
}
watch([indiceActivo, miniState, tamanoTexto, () => itemsMenu.value.length], () => nextTick(medirIndicador))
let observadorMenu = null
onMounted(() => {
  nextTick(medirIndicador)
  if (navEl.value && window.ResizeObserver) {
    observadorMenu = new ResizeObserver(() => medirIndicador())
    observadorMenu.observe(navEl.value)
  }
})
onBeforeUnmount(() => { if (observadorMenu) observadorMenu.disconnect() })

// Efecto "gota liquida" (video de referencia: se aplasta/estira mientras se
// desliza y recien al llegar recupera su forma normal) en vez de moverse
// como un bloque rigido. Se logra solo con CSS (transform + transition), sin
// necesitar los filtros SVG "goo" del ejemplo.
const apachurrado = ref(false)
let temporizadorForma = null

watch(indiceActivo, (nuevo, anterior) => {
  if (nuevo === anterior || nuevo === -1) return
  apachurrado.value = true
  clearTimeout(temporizadorForma)
  temporizadorForma = setTimeout(() => { apachurrado.value = false }, 260)
})

const estiloIndicador = computed(() => {
  const escalaX = apachurrado.value ? 1.08 : 1
  const escalaY = apachurrado.value ? 0.78 : 1
  return {
    height: indicador.alto + 'px',
    transform: `translateY(${indicador.y}px) scale(${escalaX}, ${escalaY})`
  }
})

function irA (item) {
  if (!item.ruta) {
    proximamente()
    return
  }
  router.push(item.ruta)
}

function proximamente () {
  $q.notify({ message: 'Todavía no está construido — próximamente.', color: 'grey-8', icon: 'schedule' })
}

// Panel de Ajustes (cuenta, contraseña, tu trabajo, avisos, apariencia...)
const dlgAjustes = ref(false)
const campoAjustes = ref(null) // abrir directo un dato para completarlo (ej. 'telefono')

function abrirAjustes (campo = null) {
  campoAjustes.value = campo
  dlgAjustes.value = true
}

watch(dlgAjustes, abierto => { if (!abierto) campoAjustes.value = null })

// Si le falta registrar algo (celular; el verificador ademas su entidad y
// acreditacion), se le avisa una vez cada vez que entra al sistema, con un
// boton que abre Ajustes directo en ese dato. El puntito del engranaje y el
// recuadro de Ajustes siguen hasta que lo complete.
async function revisarDatosFaltantes () {
  if (!auth.user || auth.user.debe_cambiar_password) return
  try {
    await auth.cargarResumen()
  } catch {
    return
  }
  const faltantes = auth.datosFaltantes
  const clave = `aviso_datos_${auth.user?.id}`
  let avisado = false
  try { avisado = sessionStorage.getItem(clave) === '1' } catch { /* sin almacenamiento */ }
  if (!faltantes.length || avisado) return
  try { sessionStorage.setItem(clave, '1') } catch { /* sin almacenamiento */ }
  $q.notify({
    type: 'warning',
    icon: 'warning_amber',
    message: textoFaltantes(faltantes, enIngles.value) + '.',
    caption: motivoFaltantes(auth.rol, enIngles.value),
    timeout: 10000,
    position: 'top',
    actions: [
      { label: enIngles.value ? 'Add now' : 'Agregar ahora', color: 'brown-9', noCaps: true, handler: () => abrirAjustes(faltantes[0]) },
      { label: enIngles.value ? 'Later' : 'Después', color: 'brown-9', noCaps: true }
    ]
  })
}

onMounted(() => { setTimeout(revisarDatosFaltantes, 1200) })

async function cerrarSesion () {
  await auth.logout()
  router.push('/')
}

// --- Color del sistema (solo Administrador, afecta a todos) ---
const dlgColorSistema = ref(false)
const guardandoColor = ref(false)
const colorSistema = ref('#d4a62f')
const COLOR_POR_DEFECTO = '#d4a62f'

function aplicarColorSistema (hex) {
  const r = parseInt(hex.slice(1, 3), 16)
  const g = parseInt(hex.slice(3, 5), 16)
  const b = parseInt(hex.slice(5, 7), 16)
  const oscurecer = (factor) => {
    const rO = Math.round(r * factor)
    const gO = Math.round(g * factor)
    const bO = Math.round(b * factor)
    return `#${rO.toString(16).padStart(2, '0')}${gO.toString(16).padStart(2, '0')}${bO.toString(16).padStart(2, '0')}`
  }
  const raiz = document.documentElement.style
  raiz.setProperty('--color-primario', hex)
  raiz.setProperty('--color-secundario', oscurecer(0.78))
  raiz.setProperty('--color-primario-oscuro', oscurecer(0.5))
  raiz.setProperty('--color-acento', hex)
}

async function cargarColorSistema () {
  try {
    const { data } = await api.get('/configuracion')
    colorSistema.value = data.color_primario
    aplicarColorSistema(data.color_primario)
  } catch {
    // si falla, se queda con el color por defecto del CSS
  }
}

function abrirColorSistema () {
  dlgColorSistema.value = true
}

async function guardarColorSistema () {
  guardandoColor.value = true
  try {
    await api.put('/configuracion', { color_primario: colorSistema.value })
    aplicarColorSistema(colorSistema.value)
    $q.notify({ type: 'positive', message: 'Color del sistema actualizado para todos los usuarios.' })
    dlgColorSistema.value = false
  } catch (err) {
    $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo guardar el color.' })
  } finally {
    guardandoColor.value = false
  }
}

async function restablecerColorSistema () {
  colorSistema.value = COLOR_POR_DEFECTO
  await guardarColorSistema()
}

cargarColorSistema()

// --- Ayuda y soporte (contenido distinto por rol) ---
const dlgAyuda = ref(false)
const ayudaPorRol = {
  productor: [
    { icono: 'map', titulo: 'Registrar una parcela', texto: 'Ve a "Parcelas" → "Nueva parcela", marca la ubicación en el mapa y completa el tamaño y tipo de suelo.' },
    { icono: 'agriculture', titulo: 'Registrar una cosecha', texto: 'En "Producción" → "Registrar cosecha". Se genera un código de lote único automáticamente.' },
    { icono: 'eco', titulo: 'Diagnóstico de plagas', texto: 'En "Calidad" sube una foto de la hoja o el fruto, la IA te dice si hay signos de enfermedad.' },
    { icono: 'verified', titulo: 'Solicitar verificación', texto: 'En "Producción", cada lote tiene un botón "Solicitar verificación" para que el Verificador lo revise.' },
    { icono: 'storefront', titulo: 'Compradores interesados', texto: 'En tu Inicio ves cuántos compradores pidieron tus lotes o una muestra, de qué países, y qué dijeron cuando les llegó.' },
    { icono: 'support_agent', titulo: '¿Problemas?', texto: 'Contacta al administrador del sistema desde tu institución o asociación cafetalera.' }
  ],
  verificador: [
    { icono: 'inbox', titulo: 'Bandeja de solicitudes', texto: 'En el menú lateral, "Pendientes" muestra los lotes que los productores enviaron a revisión.' },
    { icono: 'visibility', titulo: 'Revisar un lote', texto: 'Haz clic en "Revisar" para ver el mapa de la parcela, el procesamiento y los controles de calidad antes de decidir.' },
    { icono: 'rule', titulo: 'Resolver una solicitud', texto: 'Elige "Verificado", "Observado" (si falta corregir algo) o "Rechazado", y deja una observación si corresponde.' },
    { icono: 'history', titulo: 'Mi historial', texto: 'En este menú de ajustes puedes ver todas las verificaciones que tú mismo resolviste.' }
  ],
  comprador: [
    { icono: 'local_cafe', titulo: 'Buscar café', texto: 'En "Café disponible" filtra por departamento, proceso, altura o puntaje. "Ver su historia" te muestra la parcela, cada etapa y la calidad.' },
    { icono: 'map', titulo: 'Mapa del café', texto: 'En "Mapa del café" ves dónde está cada parcela. Toca un pin para ver su calidad y su recorrido. Se actualiza solo: el café nuevo aparece sin recargar y, si compraste, ves tu camión o tu barco moverse.' },
    { icono: 'agriculture', titulo: 'Productores', texto: 'En "Productores" ves quién cultiva el café: su zona, sus parcelas, sus certificaciones y todos sus lotes. Para hablar con él, pide su café: la cooperativa te contesta.' },
    { icono: 'favorite_border', titulo: 'Guardar y comparar', texto: 'Toca el corazón de un café para guardarlo. En "Guardados" marca dos o tres y aprieta "Comparar" para verlos lado a lado.' },
    { icono: 'notifications_active', titulo: 'Avisos de café nuevo', texto: 'En "Mis avisos" dices qué café buscas; también con los filtros puestos, en "Avísame cuando haya café así". Cuando se verifique uno, te llega a la campana y al correo. Los cambias o borras cuando quieras.' },
    { icono: 'science', titulo: 'Muestra u oferta', texto: 'En "Me interesa" pide una muestra o el lote. La cooperativa te manda su oferta con precio y entrega; la aceptas en "Mis pedidos".' },
    { icono: 'local_shipping', titulo: 'Seguir tu compra', texto: 'En "Mis compras" ves dónde está, cuándo llega, bajas sus documentos y la ubicación de la parcela (EUDR), y nos dices cómo te llegó.' },
    { icono: 'support_agent', titulo: '¿Algún problema?', texto: 'En "Mis compras", "Tengo un problema" le llega a la cooperativa; te responde ahí y por correo.' }
  ],
  compradorEn: [
    { icono: 'local_cafe', titulo: 'Find coffee', texto: 'In "Available coffee" filter by region, process, altitude or score. "See its story" shows the plot, every step and the quality.' },
    { icono: 'map', titulo: 'Coffee map', texto: 'In "Coffee map" you see where each farm is. Tap a pin to see its quality and its journey. It updates by itself: new coffee shows up without reloading and, if you bought, you see your truck or ship move.' },
    { icono: 'agriculture', titulo: 'Producers', texto: 'In "Producers" you see who grows the coffee: their area, farms, certifications and all their lots. To talk to them, request their coffee: the cooperative replies.' },
    { icono: 'favorite_border', titulo: 'Save and compare', texto: 'Tap the heart on a coffee to save it. In "Saved" pick two or three and press "Compare" to see them side by side.' },
    { icono: 'notifications_active', titulo: 'New coffee alerts', texto: 'In "My alerts" you say what coffee you want; also with filters set, in "Alert me when there is coffee like this". When one is verified, you get it in the bell and by email. Change or delete them any time.' },
    { icono: 'science', titulo: 'Sample or offer', texto: 'In "I\'m interested" ask for a sample or the lot. The cooperative sends its offer with price and delivery terms; you accept it in "My requests".' },
    { icono: 'local_shipping', titulo: 'Track your purchase', texto: 'In "My purchases" see where it is, when it arrives, download its documents and the plot location (EUDR), and tell us how it arrived.' },
    { icono: 'support_agent', titulo: 'Any problem?', texto: 'In "My purchases", "I have a problem" reaches the cooperative; they reply there and by email.' }
  ],
  administrador: [
    { icono: 'shopping_bag', titulo: 'Pedidos de compradores', texto: 'En "Pedidos" ves lo que piden los compradores desde el catálogo. Contéstales, hazles una oferta con precio o mándales la muestra. Cuando aceptan, véndeles el lote con "Venderle".' },
    { icono: 'person_add', titulo: 'Aprobar cuentas nuevas', texto: 'En el Panel, las cuentas de productores recién registrados aparecen como "Pendientes" hasta que las apruebes.' },
    { icono: 'group_add', titulo: 'Crear Verificador/Administrador', texto: 'Esos 2 roles no se auto-registran: los creas tú mismo desde el Panel, botón "Crear cuenta".' },
    { icono: 'local_shipping', titulo: 'Autorizar exportación', texto: 'Un lote aparece en "Exportación" recién cuando el Verificador ya lo marcó como "Verificado".' },
    { icono: 'history', titulo: 'Auditoría', texto: 'Revisa el historial completo de cambios de cuentas y acciones del sistema en "Auditoría".' }
  ]
}
const ayudaRol = computed(() => (enIngles.value ? ayudaPorRol.compradorEn : ayudaPorRol[auth.rol]) || [])
</script>

<style scoped>
/* Sin internet: en lugar de la pantalla, o arriba si llegó una parte */
.sin-conexion {
  padding: 40px 20px;
  text-align: center;
  border: 1px solid rgba(141, 110, 99, .45);
  border-radius: 12px;
  background: var(--fondo-tarjeta, rgba(255, 255, 255, .55));
}
.sin-conexion--parte {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 10px;
  padding: 8px 12px;
  text-align: left;
}
.sin-conexion--parte .col {
  flex: 1 1 200px;
}

/* El header y el drawer deben verse como una sola superficie continua en la
   esquina donde se tocan (antes el header era bg-brown-8 y el drawer un
   degradado mas oscuro con borde propio - se notaba la union, "separado"). */
.bg-header-cafe {
  /* Mismo degradado exacto que el drawer (antes eran 2 degradados distintos
     -uno horizontal, otro diagonal- y en la esquina donde se tocan se notaba
     el cambio de color como si fuera un espacio/costura). */
  background: var(--gradiente-oscuro);
}

/* Fondo del drawer: degradado sutil café oscuro (no un blanco plano, no un
   color plano tampoco), "suavecito" pero con combinacion como se pidio. */
.bg-drawer-cafe {
  background: var(--gradiente-oscuro);
}

.punto-falta {
  width: 10px;
  height: 10px;
  min-height: 10px;
  padding: 0;
  top: 2px;
  right: 2px;
  box-shadow: 0 0 0 2px #2a1f18;
  animation: latido-falta 2s ease-in-out infinite;
}
@keyframes latido-falta {
  0%, 100% { transform: scale(1); }
  50% { transform: scale(1.25); }
}
@media (prefers-reduced-motion: reduce) {
  .punto-falta { animation: none; }
}

.notif-cabecera {
  padding: 12px 16px 10px;
}
.notif-lista {
  width: 360px;
  max-width: 92vw;
}
.notif-item {
  border-radius: 12px;
  margin: 2px 6px;
}

.brand-logo-header {
  height: 42px;
  width: auto;
  flex-shrink: 0;
}
.titulo-header {
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
/* Si falta lugar, lo que se acorta es el nombre de la persona (también está en el menú) */
.nombre-header {
  min-width: 0;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
@media (min-width: 600px) {
  .titulo-header { flex: 1 0 auto; }
}
@media (max-width: 767.98px) {
  .nombre-header { display: none; }
}
/* En el celular comparte la barra con el sol y la luna: un poco más chico para que no se corte */
@media (max-width: 599.98px) {
  .titulo-header { font-size: 17px; padding: 0 4px; }
}
@media (max-width: 349.98px) {
  .brand-logo-header { height: 36px; margin: 0 2px; }
}

/* ===== Menu lateral: panel flotante con esquinas redondeadas, efecto
   vidrio y grupos (referencia iconsax), con los colores del sistema. ===== */
.panel-menu {
  flex: 1 1 auto;
  min-height: 0;
  display: flex;
  flex-direction: column;
  margin: 12px 10px 12px 12px;
  border-radius: 22px;
  background: linear-gradient(180deg, rgba(255, 240, 220, 0.07) 0%, rgba(255, 240, 220, 0.025) 100%);
  border: 1px solid rgba(224, 168, 74, 0.22);
  box-shadow: 0 12px 32px rgba(0, 0, 0, 0.35), inset 0 1px 0 rgba(255, 255, 255, 0.06);
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
  overflow: hidden;
}
.panel-menu--mini {
  margin: 12px 9px;
}

.panel-cabecera {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 16px 14px 12px;
}
.panel-menu--mini .panel-cabecera {
  flex-direction: column;
  padding: 14px 0 10px;
}
/* resplandor claro detras del logo: su texto es oscuro y se perderia sobre el fondo */
.panel-logo-fondo {
  flex: none;
  display: grid;
  place-items: center;
  width: 42px;
  height: 42px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(255, 226, 178, 0.9) 0%, rgba(224, 168, 74, 0.35) 60%, transparent 76%);
}
.panel-logo {
  width: 36px;
  height: 36px;
  object-fit: contain;
}
.panel-marca {
  min-width: 0;
  line-height: 1.2;
}
.panel-marca-nombre {
  font-size: 15px;
  font-weight: 700;
  color: #fbe6c4;
  letter-spacing: .2px;
}
.panel-marca-sub {
  font-size: 11px;
  color: rgba(255, 255, 255, 0.5);
}
.panel-achicar {
  margin-left: auto;
  flex: none;
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  border-radius: 10px;
  border: 1px solid rgba(224, 168, 74, 0.25);
  background: rgba(255, 255, 255, 0.04);
  color: #e8cf9a;
  cursor: pointer;
  transition: background .2s ease, border-color .2s ease, color .2s ease;
}
.panel-achicar:hover {
  background: rgba(224, 168, 74, 0.14);
  border-color: rgba(240, 200, 120, 0.55);
  color: #fff3d6;
}
.panel-menu--mini .panel-achicar {
  margin-left: 0;
}

/* linea fina entre grupos */
.panel-separador {
  flex: none;
  height: 1px;
  margin: 6px 16px;
  background: linear-gradient(90deg, transparent, rgba(224, 168, 74, 0.3), transparent);
}
.panel-separador--nav {
  margin: 8px 6px;
}

.panel-nav {
  position: relative;
  min-height: 0;
  padding: 4px 10px;
  /* Si la ventana es baja, el menu hace su propio scroll en vez de desbordarse */
  overflow-y: auto;
  overflow-x: hidden;
  scrollbar-width: thin;
  scrollbar-color: #d6a84a transparent;
}
.panel-nav::-webkit-scrollbar {
  width: 6px;
}
.panel-nav::-webkit-scrollbar-thumb {
  background: linear-gradient(180deg, #e0a84a, #8a5a1e);
  border-radius: 6px;
}
.panel-pie {
  padding: 4px 10px 12px;
}

/* La burbuja dorada que se desliza hasta la opcion activa, con la rayita
   brillante al costado (como en la referencia, pero en dorado). */
.nav-indicador {
  position: absolute;
  left: 10px;
  right: 10px;
  top: 0;
  border-radius: 14px;
  background: linear-gradient(90deg, rgba(224, 168, 74, 0.3) 0%, rgba(224, 168, 74, 0.1) 100%);
  border: 1px solid rgba(240, 200, 120, 0.5);
  box-shadow: 0 0 18px rgba(224, 168, 74, 0.32), inset 0 0 14px rgba(224, 168, 74, 0.14);
  transition: transform .3s cubic-bezier(.4, 0, .2, 1), height .3s ease, opacity .2s ease;
  transform-origin: center;
  z-index: 0;
  pointer-events: none;
}
.nav-indicador::before {
  content: '';
  position: absolute;
  left: -9px;
  top: 22%;
  bottom: 22%;
  width: 3px;
  border-radius: 3px;
  background: #f3c969;
  box-shadow: 0 0 10px 1px rgba(243, 201, 105, 0.8);
}
.nav-indicador--oculto {
  opacity: 0;
}

.nav-item {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: center;
  gap: 12px;
  height: 2.75rem;
  margin: 2px 0;
  padding: 0 14px;
  border-radius: 14px;
  cursor: pointer;
  color: rgba(255, 255, 255, 0.62);
  transition: color .2s ease, background .2s ease;
  outline: none;
}
.nav-item:hover,
.nav-item:focus-visible {
  color: rgba(255, 255, 255, 0.92);
  background: rgba(255, 255, 255, 0.045);
}
.nav-item--activo,
.nav-item--activo:hover {
  color: #fff6e8;
  background: transparent;
}
.nav-item-icono {
  flex-shrink: 0;
  color: inherit;
  transition: color .2s ease, filter .2s ease;
}
.nav-item--activo .nav-item-icono {
  color: #f3d38a;
  filter: drop-shadow(0 0 6px rgba(243, 201, 105, 0.6));
}
.nav-item-label {
  flex: 1;
  min-width: 0;
  font-size: 0.875rem;
  font-weight: 500;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
/* numerito de pendientes/alertas: pastilla con borde dorado */
.nav-badge {
  margin-left: auto;
  flex: none;
  min-width: 22px;
  height: 20px;
  padding: 0 7px;
  border-radius: 10px;
  border: 1px solid rgba(240, 200, 120, 0.55);
  background: rgba(0, 0, 0, 0.25);
  color: #f3d38a;
  font-size: 11px;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}
.nav-item--salir {
  color: rgba(255, 150, 130, 0.85);
}
.nav-item--salir:hover,
.nav-item--salir:focus-visible {
  color: #ff9e8a;
  background: rgba(255, 82, 82, 0.08);
}

/* Achicado: solo iconos centrados (el nombre sale en el tooltip) */
.nav-item--mini {
  justify-content: center;
  padding: 0;
}
.nav-badge--mini {
  position: absolute;
  top: 3px;
  right: 3px;
  min-width: 16px;
  height: 16px;
  padding: 0 4px;
  font-size: 10px;
  border: 0;
  background: #e0a84a;
  color: #2a1f18;
}
</style>
