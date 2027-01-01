// Pantallas que se ponen al día solas, sin apretar F5:
//
// 1) Datos nuevos. Cada 15 segundos se pregunta al servidor si alguien
//    guardó algo (GET /api/cambios). Si la marca cambió, cada pantalla
//    abierta vuelve a pedir sus datos en silencio, sin taparse con el
//    "cargando" ni perder lo que la persona está escribiendo.
//    Una pantalla se suscribe con alCambiarDatos(() => volverACargar()).
//
// 2) Versión nueva del sistema. Cada minuto se mira /version.json (lo
//    escribe la compilación, ver quasar.config.js). Si hay otra versión,
//    la página se recarga sola, pero solo cuando es seguro: sin ventanas
//    abiertas ni algo escrito a medias. Si la persona estaba escribiendo,
//    se espera a que guarde o cambie de pantalla.
import { getCurrentInstance, onBeforeUnmount } from 'vue'
import { Notify } from 'quasar'
import { api } from '@/boot/axios'
import { idioma } from '@/utils/idioma'
import { empezarPantalla, sinConexion } from '@/utils/conexion'

const CADA_DATOS = 15000
const CADA_VERSION = 60000
const CADA_REINTENTO = 4000
const MI_VERSION = import.meta.env.VERSION_APP || ''
const RECIEN_ACTUALIZADO = 'sistema_actualizado'

const ingles = () => idioma.value === 'en'

// ---------- 1) Datos nuevos ----------

const oyentes = new Set()
let marca = null
let silencio = 0

// Mientras una pantalla se pone al día sola, los "cargando..." no se muestran
export function enSilencio () {
  return silencio > 0
}

// La pantalla que la usa se da de baja sola al cerrarse
export function alCambiarDatos (fn) {
  const oyente = { fn, ocupado: false }
  oyentes.add(oyente)
  if (getCurrentInstance()) onBeforeUnmount(() => oyentes.delete(oyente))
  return () => oyentes.delete(oyente)
}

async function correr (oyente) {
  if (oyente.ocupado) return
  oyente.ocupado = true
  try {
    await oyente.fn()
  } catch {
    // Si falla (sin internet un momento), se queda lo que ya se veía
  } finally {
    oyente.ocupado = false
  }
}

function ponerAlDia () {
  // Los pedidos salen todos en este mismo instante: así ven el silencio
  silencio++
  let tareas
  try {
    tareas = [...oyentes].map(correr)
  } finally {
    silencio--
  }
  return Promise.all(tareas)
}

// Volvió la conexión: la pantalla que se había quedado sin datos se carga de nuevo
let alVolver = null
export function alVolverLaConexion (fn) {
  alVolver = fn
  if (getCurrentInstance()) onBeforeUnmount(() => { if (alVolver === fn) alVolver = null })
}

let revisandoDatos = false
async function revisarDatos () {
  if (document.hidden || revisandoDatos) return
  revisandoDatos = true
  try {
    const { data } = await api.get('/cambios')
    const nueva = String(data?.version ?? '')
    const cambio = marca !== null && nueva !== marca
    marca = nueva
    if (sinConexion.value && alVolver && !escribio && !hayAlgoAbierto()) alVolver()
    else if (cambio) await ponerAlDia()
  } catch {
    // Sin conexión: se vuelve a intentar en la próxima vuelta
  } finally {
    revisandoDatos = false
  }
}

// ---------- 2) Versión nueva del sistema ----------

let hayVersionNueva = false
let versionDelServidor = ''
let escribio = false
let recargando = false
const YA_RECARGADA = 'version_recargada'

async function revisarVersion () {
  if (!import.meta.env.PROD || !MI_VERSION || hayVersionNueva) return
  try {
    const r = await fetch(`/version.json?v=${Date.now()}`, { cache: 'no-store' })
    if (!r.ok) return
    const { version } = await r.json()
    if (version && version !== MI_VERSION) {
      // Ya se recargó por esta versión y el navegador sigue con la vieja: no dar vueltas
      try { if (sessionStorage.getItem(YA_RECARGADA) === version) return } catch { /* modo privado */ }
      versionDelServidor = version
      hayVersionNueva = true
      intentarRecargar()
    }
  } catch {
    // Sin conexión o sin el archivo: se vuelve a mirar en la próxima vuelta
  }
}

// Algo que toma un rato (subir fotos): mientras dura, la página no se recarga
let enCurso = 0
export async function sinRecargar (tarea) {
  enCurso++
  try {
    return await tarea()
  } finally {
    enCurso--
  }
}

function hayAlgoAbierto () {
  if (enCurso) return true
  if (document.querySelector('.q-dialog, .q-menu')) return true
  const activo = document.activeElement
  return !!activo && (activo.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(activo.tagName))
}

function recargar () {
  if (recargando) return
  recargando = true
  try {
    sessionStorage.setItem(RECIEN_ACTUALIZADO, '1')
    if (versionDelServidor) sessionStorage.setItem(YA_RECARGADA, versionDelServidor)
  } catch { /* modo privado */ }
  window.location.reload()
}

function intentarRecargar () {
  if (!hayVersionNueva || recargando || escribio || hayAlgoAbierto()) return
  if (document.hidden) return recargar()
  Notify.create({
    message: ingles() ? 'There is a new version of the system. Updating…' : 'Hay una versión nueva del sistema. Actualizando…',
    icon: 'autorenew',
    color: 'brown-8',
    timeout: 1500,
    position: 'top'
  })
  setTimeout(() => {
    // Por si justo abrió algo en ese segundo y medio
    if (!escribio && !hayAlgoAbierto()) recargar()
  }, 1500)
}

// La página vieja busca un pedazo del sistema que ya no está en el servidor
// (se reemplazó con la versión nueva): se recarga una sola vez para traerla.
function esPedazoViejo (error) {
  return /dynamically imported module|Importing a module script failed|error loading dynamically imported module|Failed to fetch dynamically/i
    .test(String(error?.message || error || ''))
}

function recargarUnaVez (destino) {
  const clave = 'recarga_por_version'
  const ultima = Number(sessionStorage.getItem(clave) || 0)
  if (Date.now() - ultima < 10000) return false // ya se intentó recién: no dar vueltas
  sessionStorage.setItem(clave, String(Date.now()))
  if (destino) window.location.hash = destino
  recargar()
  return true
}

// ---------- Arranque (boot/enVivo.js) ----------

export function iniciarEnVivo (router) {
  // Lo escrito por la persona: no se recarga hasta que guarde o cambie de pantalla
  const alEscribir = (e) => { if (e.isTrusted) escribio = true }
  document.addEventListener('input', alEscribir, true)
  document.addEventListener('change', alEscribir, true)
  api.interceptors.response.use((r) => {
    if (['post', 'put', 'patch', 'delete'].includes(r.config?.method)) {
      escribio = false
      setTimeout(intentarRecargar, 800)
    }
    return r
  })

  router.afterEach((to, from) => {
    escribio = false
    if (to.path !== from.path) empezarPantalla()
    if (hayVersionNueva && from.matched.length) recargar()
  })
  router.onError((error, to) => {
    if (esPedazoViejo(error)) recargarUnaVez(to?.fullPath ? `#${to.fullPath}` : '')
  })
  window.addEventListener('vite:preloadError', (e) => {
    if (recargarUnaVez('')) e.preventDefault()
  })

  document.addEventListener('visibilitychange', () => {
    if (document.hidden) return
    revisarDatos()
    revisarVersion()
    intentarRecargar()
  })

  window.addEventListener('online', revisarDatos)
  setInterval(revisarDatos, CADA_DATOS)
  setInterval(revisarVersion, CADA_VERSION)
  setInterval(intentarRecargar, CADA_REINTENTO)
  revisarDatos()
  revisarVersion()

  // Recién se recargó por la versión nueva: un aviso corto
  let recien = false
  try {
    recien = sessionStorage.getItem(RECIEN_ACTUALIZADO) === '1'
    sessionStorage.removeItem(RECIEN_ACTUALIZADO)
  } catch { /* modo privado */ }
  if (recien) {
    setTimeout(() => Notify.create({
      type: 'positive',
      message: ingles() ? 'The system was updated to its newest version' : 'El sistema se actualizó a su versión más nueva',
      timeout: 2500,
      position: 'top'
    }), 600)
  }
}
