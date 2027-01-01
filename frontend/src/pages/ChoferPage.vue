<template>
  <div class="pagina-publica">
    <div class="encabezado-publico">
      <img :src="logoCafeAndino" alt="Café Andino" class="logo-publico" />
      <div class="col">
        <div class="text-h6 text-white">CaféTrace Bolivia</div>
        <div class="text-caption texto-suave">Seguimiento del envío · chofer</div>
      </div>
    </div>

    <div class="contenido-publico">
      <q-inner-loading :showing="cargando" color="brown-8" />

      <div v-if="!cargando && enlaceRoto" class="caja-tema rounded-borders q-pa-xl text-center">
        <q-icon name="link_off" size="48px" color="brown-6" class="q-mb-sm" />
        <div class="text-subtitle1 text-brown-9">Este enlace ya no funciona</div>
        <div class="text-caption text-grey-7">Pide uno nuevo al administrador de CaféTrace.</div>
      </div>

      <!-- En la carretera es común abrirlo sin señal -->
      <div v-else-if="!cargando && !datos" class="caja-tema rounded-borders q-pa-xl text-center" role="alert">
        <q-icon name="signal_cellular_connected_no_internet_0_bar" size="48px" color="brown-6" class="q-mb-sm" />
        <div class="text-subtitle1 text-brown-9">No hay señal</div>
        <div class="text-caption text-grey-7">No se pudo abrir tu viaje. Prueba otra vez cuando vuelva la señal.</div>
        <q-btn unelevated no-caps color="brown-8" icon="refresh" label="Probar otra vez" class="q-mt-md" @click="reintentar" />
      </div>

      <template v-else-if="!cargando && datos">
        <q-card flat bordered class="caja-tema q-pa-md q-mb-md">
          <div class="text-caption text-grey-7">Lote</div>
          <div class="text-h6 text-brown-9">{{ datos.codigo }}</div>
          <div class="text-body2 q-mt-xs">
            <q-icon name="flag" color="green-7" size="18px" />
            Destino: <b>{{ datos.destino.ciudad }}, {{ datos.destino.pais }}</b>
          </div>
          <div v-if="datos.puerto?.nombre" class="text-body2">
            <q-icon name="directions_boat" color="blue-7" size="18px" />
            Lleva el lote hasta el <b>{{ datos.puerto.nombre }}</b>; de ahí sigue en barco.
          </div>
          <div v-if="datos.chofer || datos.placa" class="text-body2">
            <q-icon name="badge" color="brown-7" size="18px" />
            {{ [datos.chofer, datos.placa ? `placa ${datos.placa}` : ''].filter(Boolean).join(' · ') }}
          </div>
        </q-card>

        <!-- Ya dejó la carga: no hace falta seguir -->
        <div v-if="termino" class="caja-tema rounded-borders q-pa-lg text-center q-mb-md">
          <q-icon name="check_circle" size="48px" color="positive" class="q-mb-sm" />
          <div class="text-subtitle1 text-brown-9">{{ entregado ? 'El lote ya fue entregado' : 'Tu viaje con este lote ya terminó' }}</div>
          <div class="text-caption text-grey-7">Gracias. Ya no se comparte tu ubicación: tu viaje de vuelta no se guarda.</div>
        </div>

        <!-- Antes de empezar: qué se comparte, con quién y hasta cuándo -->
        <q-card v-else-if="!datos.acepto_el" flat bordered class="caja-tema q-pa-md q-mb-md">
          <div class="text-subtitle1 text-brown-9 q-mb-sm">Antes de empezar, lee esto</div>
          <ul class="permiso">
            <li><q-icon name="my_location" size="22px" color="green-8" /><span><b>Qué se comparte:</b> la ubicación de tu celular, más o menos cada minuto, mientras esta pantalla esté abierta.</span></li>
            <li><q-icon name="visibility" size="22px" color="brown-7" /><span><b>Quién la ve:</b> el administrador y el comprador de este lote. En la página pública solo sale la ciudad más cercana, nunca tu nombre ni tu placa.</span></li>
            <li><q-icon name="schedule" size="22px" color="brown-7" /><span><b>Hasta cuándo:</b> solo en este viaje, hasta que dejes el café. Los puntos se borran {{ datos.dias_gps }} días después de la entrega.</span></li>
            <li><q-icon name="stop_circle" size="22px" color="negative" /><span><b>Tú decides:</b> puedes dejar de compartir cuando quieras con un botón.</span></li>
          </ul>
          <q-btn unelevated no-caps size="lg" color="green-8" icon="how_to_reg" label="Acepto y empiezo" class="full-width q-mt-md" :loading="aceptando" @click="aceptar" />
          <div class="text-caption text-grey-7 q-mt-sm">Si no estás de acuerdo, cierra esta pantalla: no se manda nada. Igual puedes mandar la foto de los sacos aquí abajo.</div>
          <div v-if="avisoGps" class="text-caption text-negative q-mt-sm" role="alert"><q-icon name="error" size="16px" /> {{ avisoGps }}</div>
        </q-card>

        <!-- Compartir la ubicacion -->
        <q-card v-else flat bordered class="caja-tema q-pa-md q-mb-md">
          <template v-if="!compartiendo">
            <div class="text-body2 q-mb-md">
              Toca el botón y deja esta pantalla abierta durante el viaje. Tu ubicación se manda sola cada minuto;
              solo la ven el administrador y el comprador del lote para saber cuándo llega.
            </div>
            <q-btn unelevated no-caps size="lg" color="green-8" icon="my_location" label="Empezar a compartir mi ubicación" class="full-width" @click="empezar" />
          </template>
          <template v-else>
            <div class="estado-vivo q-mb-sm">
              <span class="estado-vivo__punto" :class="{ 'estado-vivo__punto--espera': !ultimaLectura }"></span>
              <b>{{ ultimaLectura ? 'Compartiendo tu ubicación' : 'Buscando la señal del GPS…' }}</b>
            </div>
            <div class="text-caption text-grey-8">
              <template v-if="ultimoEnvio">Último envío: {{ hace(ultimoEnvio) }}</template>
              <template v-else>Todavía no se mandó ningún punto.</template>
              <template v-if="ultimaLectura"> · precisión ±{{ ultimaLectura.precision }} m</template>
            </div>
            <div v-if="pendientes > 0" class="text-caption text-orange-9 q-mt-xs">
              <q-icon name="signal_cellular_connected_no_internet_0_bar" size="16px" />
              Sin señal: {{ pendientes }} {{ pendientes === 1 ? 'punto guardado' : 'puntos guardados' }}. Se mandan solos cuando vuelva la señal.
            </div>
            <q-btn flat no-caps color="negative" icon="stop_circle" label="Dejar de compartir" class="q-mt-sm" @click="detener" />
          </template>
          <div v-if="avisoGps" class="text-caption text-negative q-mt-sm">
            <q-icon name="error" size="16px" /> {{ avisoGps }}
          </div>
          <div class="text-caption text-grey-6 q-mt-md">
            Deja el celular cargando y esta pantalla encendida. Si lo bloqueas o cambias de aplicación,
            el navegador puede dejar de mandar la ubicación hasta que vuelvas.
          </div>
        </q-card>

        <!-- Foto de la carga al dejarla: la prueba de que llegó -->
        <q-card flat bordered class="caja-tema q-pa-md q-mb-md">
          <div class="text-subtitle1 text-brown-9">
            <q-icon name="photo_camera" color="brown-7" size="22px" class="q-mr-xs" />
            {{ datos.puerto?.nombre ? '¿Ya dejaste el café en el puerto?' : '¿Ya entregaste el café?' }}
          </div>
          <div class="text-body2 text-grey-8 q-mb-md">
            Manda una foto de los sacos donde los dejaste. Queda guardada con la fecha y la hora, y le avisa a la cooperativa.
          </div>
          <div v-if="datos.fotos" class="text-body2 text-green-9 q-mb-sm" role="status">
            <q-icon name="check_circle" size="18px" />
            {{ datos.fotos === 1 ? 'Ya mandaste 1 foto. ¡Gracias!' : `Ya mandaste ${datos.fotos} fotos. ¡Gracias!` }}
          </div>
          <ElegirFotos v-if="(datos.fotos || 0) < MAX_FOTOS" v-model="fotos" :ya="datos.fotos || 0" :ocupado="!!avanceFotos" />
          <q-btn
            v-if="fotos.length" unelevated no-caps size="lg" color="green-8" icon="send" class="full-width q-mt-md"
            :label="fotos.length === 1 ? 'Mandar la foto' : `Mandar las ${fotos.length} fotos`"
            :loading="!!avanceFotos" @click="mandarFotos"
          >
            <template #loading><q-spinner size="20px" class="q-mr-sm" />{{ avanceFotos }}</template>
          </q-btn>
          <div v-if="errorFotos" class="text-negative text-body2 q-mt-sm" role="alert">{{ errorFotos }}</div>
        </q-card>

        <q-card flat bordered class="caja-tema q-pa-md q-mb-md">
          <MapaRutaEnvio
            :exportacion="exportacionMapa"
            :seguimiento="seguimientoMapa"
            height="300px"
          />
        </q-card>
      </template>
    </div>
  </div>
</template>

<script setup>
// Pantalla del chofer: la abre en su celular con el enlace que le manda el
// Administrador por WhatsApp (sin cuenta, como el QR del comprador).
// - Primero le dice que se comparte, con quien y hasta cuando: sin su permiso
//   no se manda nada (el servidor tampoco lo acepta).
// - Lee el GPS mientras la pantalla esta abierta y guarda un punto cada
//   minuto (o antes, si avanzo 300 m).
// - Los manda al servidor de a varios; sin señal los guarda en el celular
//   (localStorage) y los manda al volver, asi el recorrido no tiene huecos.
// - Pide que la pantalla no se apague (Wake Lock) mientras comparte.
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '@/boot/axios'
import MapaRutaEnvio from '@/components/mapa/MapaRutaEnvio.vue'
import ElegirFotos from '@/components/ElegirFotos.vue'
import { MAX_FOTOS, subirFotos } from '@/utils/fotos'
import logoCafeAndino from '@/assets/logo-cafe-andino-badge.png'

const route = useRoute()
const token = String(route.params.token || '')
// Las claves no llevan el enlace completo, solo un pedazo para distinguir envios
const CLAVE_COLA = `chofer_cola_${token.slice(0, 10)}`
const CLAVE_ACTIVO = `chofer_activo_${token.slice(0, 10)}`
const CLAVE_TERMINO = `chofer_termino_${token.slice(0, 10)}`
const MAX_COLA = 2000

const cargando = ref(true)
const enlaceRoto = ref(false)
const datos = ref(null)
const entregado = computed(() => !!datos.value?.entregado || !!datos.value?.estimacion?.entregado)
// Ya dejó la carga (entregada, o en el puerto): se deja de compartir
const terminoAqui = ref(false) // el GPS mostró que ya llegó y se fue
const termino = computed(() => entregado.value || !!datos.value?.termino || terminoAqui.value)

const compartiendo = ref(false)
const ultimaLectura = ref(null)
const ultimoEnvio = ref(null)
const pendientes = ref(0)
const avisoGps = ref('')
const ahora = ref(Date.now())

let idGps = null
let relojEnvio = null
let relojPantalla = null
let bloqueoPantalla = null
let ultimoGuardado = null
let enviando = false
let ultimaActualizacion = 0

// ---------- Datos del envio ----------
async function cargar () {
  try {
    const { data } = await api.get(`/chofer/${encodeURIComponent(token)}`)
    datos.value = data
    ultimaActualizacion = Date.now()
  } catch (err) {
    if (err.response?.status === 404) enlaceRoto.value = true
  } finally {
    cargando.value = false
  }
}

async function reintentar () {
  cargando.value = true
  await cargar()
  seguirSiCompartia()
}

const exportacionMapa = computed(() => {
  const d = datos.value?.destino
  return d ? { ciudad_destino: d.ciudad, pais_destino: d.pais, lat_destino: d.lat, lng_destino: d.lng, medio_transporte: datos.value.medio_transporte } : null
})
const seguimientoMapa = computed(() => datos.value
  ? { estimacion: datos.value.estimacion, recorrido_gps: [], ultima_posicion_gps: datos.value.ultima_posicion }
  : null)

// ---------- Foto de la carga ----------
const fotos = ref([])
const avanceFotos = ref('')
const errorFotos = ref('')
async function mandarFotos () {
  errorFotos.value = ''
  const { subidas, faltan, error } = await subirFotos(`/chofer/${encodeURIComponent(token)}/fotos`, fotos.value, (i, n) => {
    avanceFotos.value = n === 1 ? 'Mandando la foto…' : `Mandando foto ${i} de ${n}…`
  })
  avanceFotos.value = ''
  fotos.value = faltan
  datos.value.fotos = (datos.value.fotos || 0) + subidas.length
  if (!error) return
  if (error.response?.status === 404) enlaceRoto.value = true
  // Sin señal la foto se queda en la pantalla para volver a intentar
  else errorFotos.value = error.response?.data?.message || 'No hay señal: la foto sigue aquí. Toca otra vez cuando vuelva.'
}

// ---------- Cola de puntos (sobrevive sin señal y si se recarga la pagina) ----------
function leerCola () {
  try {
    const cola = JSON.parse(localStorage.getItem(CLAVE_COLA) || '[]')
    return Array.isArray(cola) ? cola : []
  } catch {
    return []
  }
}
function guardarCola (cola) {
  try {
    localStorage.setItem(CLAVE_COLA, JSON.stringify(cola.slice(-MAX_COLA)))
  } catch { /* sin espacio: se pierde lo mas viejo */ }
  pendientes.value = Math.min(cola.length, MAX_COLA)
}

function km (a, b) {
  const r = Math.PI / 180
  const dLat = (b.lat - a.lat) * r
  const dLng = (b.lng - a.lng) * r
  const h = Math.sin(dLat / 2) ** 2 + Math.cos(a.lat * r) * Math.cos(b.lat * r) * Math.sin(dLng / 2) ** 2
  return 12742 * Math.asin(Math.sqrt(h))
}

function alLeer (pos) {
  avisoGps.value = ''
  const { latitude: lat, longitude: lng, accuracy, speed } = pos.coords
  ultimaLectura.value = { lat, lng, precision: Math.round(accuracy) }
  // Un punto muy impreciso (antena de celular, no GPS) solo sirve si no hay otro
  if (accuracy > 1500 && ultimoGuardado) return
  const t = Date.now()
  const avanzo = ultimoGuardado ? km(ultimoGuardado, { lat, lng }) : Infinity
  if (ultimoGuardado && t - ultimoGuardado.t < 60000 && avanzo < 0.3) return

  ultimoGuardado = { lat, lng, t }
  const cola = leerCola()
  cola.push({
    lat: Math.round(lat * 1e7) / 1e7,
    lng: Math.round(lng * 1e7) / 1e7,
    precision_m: Math.round(accuracy),
    velocidad_kmh: Number.isFinite(speed) && speed !== null ? Math.min(300, Math.round(speed * 36) / 10) : null,
    registrado_en: new Date(pos.timestamp || t).toISOString()
  })
  guardarCola(cola)
  // El primer punto se manda enseguida, para que se vea en el mapa
  if (!ultimoEnvio.value) enviar()
}

function alFallar (err) {
  avisoGps.value = err.code === 1
    ? 'El navegador no tiene permiso de ubicación. Actívalo en el candado de la barra de direcciones y vuelve a tocar el botón.'
    : 'No se pudo leer el GPS. Revisa que la ubicación del celular esté encendida.'
  if (err.code === 1) detener()
}

async function enviar () {
  if (enviando || !navigator.onLine) return
  const cola = leerCola()
  if (!cola.length) return
  enviando = true
  let salio = false
  const lote = cola.slice(0, 200)
  try {
    const { data } = await api.post(`/chofer/${encodeURIComponent(token)}/posiciones`, { posiciones: lote })
    guardarCola(leerCola().slice(lote.length))
    salio = true
    if (data.termino) {
      terminar()
      return
    }
    const primero = !ultimoEnvio.value
    ultimoEnvio.value = Date.now()
    // La hora de llegada se recalcula con el primer punto y despues cada pocos minutos
    if (primero || Date.now() - ultimaActualizacion > 3 * 60000) cargar()
  } catch (err) {
    const estado = err.response?.status
    if (estado === 404) {
      enlaceRoto.value = true
      detener()
    } else if (estado === 409) {
      if (err.response.data?.termino) terminar()
      else {
        // Le mandaron un enlace nuevo: tiene que aceptar otra vez
        detener()
        await cargar()
      }
    } else if (estado === 422) {
      // Puntos que el servidor no acepta: se descartan para no trabar la cola
      guardarCola(leerCola().slice(lote.length))
    }
    // Sin conexion u otro error: se quedan guardados y se reintenta
  } finally {
    enviando = false
  }
  // Si quedaron mas puntos, siguen enseguida. Si fallo, se espera a la proxima
  // vuelta (30 s): insistir sin señal solo gasta bateria y datos.
  if (salio && leerCola().length && compartiendo.value) setTimeout(enviar, 1500)
}

// ---------- Empezar y detener ----------
async function mantenerPantalla () {
  try {
    if ('wakeLock' in navigator && !bloqueoPantalla) {
      bloqueoPantalla = await navigator.wakeLock.request('screen')
      bloqueoPantalla.addEventListener('release', () => { bloqueoPantalla = null })
    }
  } catch { /* el navegador no lo permite: igual funciona con la pantalla encendida */ }
}

// Dejó la carga: se borra lo que quedó sin mandar (ya es su viaje de vuelta)
function terminar () {
  guardarCola([])
  terminoAqui.value = true
  try { localStorage.setItem(CLAVE_TERMINO, '1') } catch { /* sin almacenamiento */ }
  detener()
  cargar()
}

const aceptando = ref(false)
async function aceptar () {
  aceptando.value = true
  avisoGps.value = ''
  try {
    const { data } = await api.post(`/chofer/${encodeURIComponent(token)}/aceptar`)
    datos.value.acepto_el = data.acepto_el
    empezar()
  } catch (err) {
    if (err.response?.status === 404) enlaceRoto.value = true
    else avisoGps.value = 'No hay señal. Prueba otra vez cuando vuelva.'
  } finally {
    aceptando.value = false
  }
}

function empezar () {
  if (!('geolocation' in navigator)) {
    avisoGps.value = 'Este navegador no puede leer la ubicación. Prueba con Chrome.'
    return
  }
  avisoGps.value = ''
  compartiendo.value = true
  try { localStorage.setItem(CLAVE_ACTIVO, '1') } catch { /* sin almacenamiento */ }
  idGps = navigator.geolocation.watchPosition(alLeer, alFallar, { enableHighAccuracy: true, maximumAge: 15000, timeout: 60000 })
  relojEnvio = setInterval(enviar, 30000)
  mantenerPantalla()
}

function detener () {
  compartiendo.value = false
  try { localStorage.removeItem(CLAVE_ACTIVO) } catch { /* sin almacenamiento */ }
  if (idGps !== null) navigator.geolocation.clearWatch(idGps)
  idGps = null
  clearInterval(relojEnvio)
  bloqueoPantalla?.release?.()
  bloqueoPantalla = null
  // Lo que quedo guardado se intenta mandar igual
  enviar()
}

function alVolverAPantalla () {
  if (document.visibilityState === 'visible' && compartiendo.value) {
    mantenerPantalla()
    enviar()
  }
}

function hace (momento) {
  const s = Math.max(0, Math.round((ahora.value - momento) / 1000))
  if (s < 60) return `hace ${s} s`
  const m = Math.round(s / 60)
  return m < 60 ? `hace ${m} min` : `hace ${Math.round(m / 60)} h`
}

// Si estaba compartiendo y se recargo la pagina, sigue solo
function seguirSiCompartia () {
  let estabaActivo = false
  try { estabaActivo = localStorage.getItem(CLAVE_ACTIVO) === '1' } catch { /* sin almacenamiento */ }
  if (datos.value && !termino.value && datos.value.acepto_el && estabaActivo && !compartiendo.value) empezar()
  else if (pendientes.value) enviar()
}

onMounted(async () => {
  try { terminoAqui.value = localStorage.getItem(CLAVE_TERMINO) === '1' } catch { /* sin almacenamiento */ }
  pendientes.value = leerCola().length
  await cargar()
  window.addEventListener('online', enviar)
  document.addEventListener('visibilitychange', alVolverAPantalla)
  relojPantalla = setInterval(() => { ahora.value = Date.now() }, 5000)
  seguirSiCompartia()
})

onBeforeUnmount(() => {
  if (idGps !== null) navigator.geolocation.clearWatch(idGps)
  clearInterval(relojEnvio)
  clearInterval(relojPantalla)
  bloqueoPantalla?.release?.()
  window.removeEventListener('online', enviar)
  document.removeEventListener('visibilitychange', alVolverAPantalla)
})
</script>

<style scoped>
.pagina-publica {
  min-height: 100vh;
  background: var(--gradiente-fondo-pagina);
}
.encabezado-publico {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 1rem 1.25rem;
  background: var(--gradiente-oscuro);
}
.logo-publico {
  width: 44px;
  height: 44px;
  object-fit: contain;
}
.texto-suave {
  color: rgba(255, 255, 255, 0.7);
}
.contenido-publico {
  max-width: 640px;
  margin: 0 auto;
  padding: 1.25rem;
}
.permiso {
  display: grid;
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}
.permiso li {
  display: flex;
  gap: 10px;
  align-items: flex-start;
  line-height: 1.4;
}
.permiso .q-icon {
  flex: none;
}
.estado-vivo {
  display: flex;
  align-items: center;
  gap: 10px;
  color: #1b5e20;
}
.estado-vivo__punto {
  position: relative;
  width: 14px;
  height: 14px;
  border-radius: 50%;
  background: #43a047;
}
.estado-vivo__punto::after {
  content: '';
  position: absolute;
  inset: -8px;
  border-radius: 50%;
  background: rgb(67 160 71 / 0.35);
  animation: pulso-yo 2s ease-out infinite;
}
.estado-vivo__punto--espera {
  background: #fb8c00;
}
.estado-vivo__punto--espera::after {
  background: rgb(251 140 0 / 0.35);
}
@media (prefers-reduced-motion: reduce) {
  .estado-vivo__punto::after {
    animation: none;
  }
}
</style>
