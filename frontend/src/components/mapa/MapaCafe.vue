<template>
  <div class="mapa-cafe">
    <!-- Buscador de lugares (OpenStreetMap / Nominatim). Busca al apretar Enter o
         el botón: sus reglas no permiten buscar mientras se escribe. -->
    <div v-if="buscador" class="buscador-dir">
      <!-- No es un <form>: este mapa puede ir dentro de otro formulario (un
           formulario dentro de otro hace que Enter guarde el de afuera) -->
      <div class="buscador-dir__form" role="search">
        <q-icon name="search" size="18px" class="buscador-dir__icono" aria-hidden="true" />
        <input
          v-model="consulta"
          class="buscador-dir__input"
          type="search"
          :placeholder="textoBuscador"
          :aria-label="textoBuscador"
          @keydown.enter.prevent="buscar"
          @keydown.esc="resultados = []"
        />
        <button type="button" class="buscador-dir__boton" :disabled="buscando || consulta.trim().length < 3" @click="buscar">
          <q-spinner v-if="buscando" size="16px" />
          Buscar
        </button>
      </div>
      <ul v-if="resultados.length" class="resultados" aria-label="Resultados de la búsqueda">
        <li v-for="r in resultados" :key="r.id">
          <button type="button" class="resultado" @click="elegirResultado(r)">
            <q-icon name="place" size="16px" aria-hidden="true" />
            <span>
              <strong>{{ r.titulo }}</strong>
              <small>{{ r.detalle }}</small>
            </span>
          </button>
        </li>
      </ul>
      <p v-else-if="mensajeBusqueda" class="buscador-dir__mensaje">{{ mensajeBusqueda }}</p>
    </div>

    <div class="mapa-ubicacion" :class="[`mapa-ubicacion--${capa}`, { 'mapa-ubicacion--error': error }]" :style="{ height }">
      <!-- (sin :class aquí: Leaflet pone las suyas en este div, y al cambiar una Vue las borraría todas) -->
      <div ref="contenedor" class="mapa-ubicacion__mapa" />

      <!-- Tipo de mapa: estándar, satélite o relieve -->
      <div class="capas" role="group" aria-label="Tipo de mapa">
        <button
          v-for="c in CAPAS"
          :key="c.valor"
          type="button"
          class="capa"
          :class="{ 'capa--activa': capa === c.valor }"
          :aria-pressed="capa === c.valor"
          @click="capa = c.valor"
        >
          <q-icon :name="c.icono" size="15px" aria-hidden="true" />
          <span>{{ tx.capas[c.valor] }}</span>
        </button>
      </div>

      <!-- Aviso del GPS (buscando, sin permiso, aproximada) -->
      <p v-if="avisoGps" class="aviso-gps" role="status">{{ avisoGps }}</p>

      <!-- Mi ubicación en tiempo real (como en Google Maps) -->
      <div class="controles-gps">
        <!-- Volver a lo importante (la parcela, la ruta) si uno se alejo o se perdio -->
        <button
          v-if="textoVolver"
          type="button"
          class="boton-gps"
          :aria-label="textoVolver"
          :title="textoVolver"
          @click="emit('volver')"
        >
          <q-icon name="center_focus_strong" size="18px" aria-hidden="true" />
        </button>
        <button
          v-if="textoMarcarAqui && estadoGps === 'activo'"
          type="button"
          class="boton-gps boton-gps--texto"
          @click="marcarAqui"
        >
          <q-icon name="where_to_vote" size="16px" aria-hidden="true" />
          <span>{{ textoMarcarAqui }}</span>
        </button>
        <button
          type="button"
          class="boton-gps"
          :class="{ 'boton-gps--activo': estadoGps === 'activo' }"
          :aria-label="tx.irAMi"
          :title="tx.irAMi"
          @click="irAMiUbicacion"
        >
          <q-icon name="my_location" size="18px" aria-hidden="true" />
        </button>
      </div>
    </div>
  </div>
</template>

<script setup>
// Mapa base de todo el sistema, copiado del mapa del panel de negocios de
// AutoMaster (mismo diseño y funciones) con los colores del cafe: buscador
// de lugares, tipo de mapa (estándar, satélite o relieve), el punto azul de
// "mi ubicación" en tiempo real y el boton para marcar el punto donde uno
// esta parado. A diferencia de AutoMaster no se limita a una ciudad: las
// parcelas estan en los Yungas y los envios van a otros paises.
// Cada mapa (parcela, ruta del envio, etc.) recibe el mapa listo con el
// evento "listo" y dibuja encima lo suyo.
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { buscarLugares } from '@/utils/nominatim'
import { crearCapaSatelite, crearCapaAgrandada, ACERCAMIENTO_MAXIMO } from '@/utils/sateliteEsri'

const props = defineProps({
  height: { type: String, default: '380px' },
  error: { type: Boolean, default: false }, // borde rojo si falta la ubicación al guardar
  buscador: { type: Boolean, default: false },
  soloBolivia: { type: Boolean, default: true }, // el buscador solo busca en Bolivia
  textoBuscador: { type: String, default: 'Buscar un lugar (ej. Caranavi, Coroico)' },
  // En los mapas para marcar un punto se pide el GPS apenas abren (como AutoMaster);
  // en los de solo ver, recien cuando la persona toca "Ir a mi ubicación".
  gpsAlInicio: { type: Boolean, default: false },
  textoMarcarAqui: { type: String, default: '' }, // ej. "Marcar mi parcela aquí"
  textoVolver: { type: String, default: '' }, // ej. "Volver a la parcela": boton para re-encuadrar
  centro: { type: Array, default: () => [-16.0, -67.6] }, // Yungas de La Paz
  zoom: { type: Number, default: 8 },
  ruedaZoom: { type: Boolean, default: true },
  idioma: { type: String, default: 'es' } // la pagina publica del QR puede estar en ingles
})

const TEXTOS = {
  es: {
    capas: { estandar: 'Estándar', satelite: 'Satélite', relieve: 'Relieve' },
    irAMi: 'Ir a mi ubicación',
    buscando: 'Buscando tu ubicación…',
    denegado: 'El navegador no tiene permiso de ubicación. Actívalo en el candado de la barra de direcciones.',
    sinGps: 'No se pudo obtener tu ubicación en este dispositivo.',
    aproximada: m => `Ubicación aproximada (±${m} m).`
  },
  en: {
    capas: { estandar: 'Standard', satelite: 'Satellite', relieve: 'Terrain' },
    irAMi: 'Go to my location',
    buscando: 'Finding your location…',
    denegado: 'The browser has no location permission. Allow it from the padlock in the address bar.',
    sinGps: 'Your location could not be obtained on this device.',
    aproximada: m => `Approximate location (±${m} m).`
  }
}
const tx = computed(() => TEXTOS[props.idioma] || TEXTOS.es)

const emit = defineEmits(['listo', 'resultado', 'marcar-aqui', 'volver'])

// Capas gratis y sin API key (con su atribución, como piden sus reglas de uso).
// Las tres se acercan hasta el nivel 20, como Google Maps. Cada una usa su
// foto real más cercana (satélite: hasta el 19 en las ciudades y el 17 en los
// Yungas; estándar: 19; relieve: 17) y más cerca la agranda, así que ahí se
// ve más suave (ver utils/sateliteEsri.js).
const CAPAS = [
  {
    valor: 'estandar',
    nombre: 'Estándar',
    icono: 'map',
    url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
    crear: (url, opciones) => crearCapaAgrandada(url, 19, opciones),
    opciones: { attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>' }
  },
  {
    valor: 'satelite',
    nombre: 'Satélite',
    icono: 'satellite_alt',
    crear: (url, opciones) => crearCapaSatelite(opciones),
    opciones: { attribution: 'Imágenes &copy; Esri, Maxar, Earthstar Geographics' }
  },
  {
    valor: 'relieve',
    nombre: 'Relieve',
    icono: 'terrain',
    url: 'https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png',
    crear: (url, opciones) => crearCapaAgrandada(url, 17, opciones),
    opciones: {
      subdomains: 'abc',
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>, <a href="https://opentopomap.org">OpenTopoMap</a> (CC-BY-SA)'
    }
  }
]
// Se recuerda el tipo de mapa elegido en este navegador; por defecto la foto
// satelital, porque en el campo el mapa estándar casi no tiene detalle.
const CLAVE_CAPA = 'mapa_capa'
function capaGuardada () {
  try { return CAPAS.some(c => c.valor === localStorage.getItem(CLAVE_CAPA)) ? localStorage.getItem(CLAVE_CAPA) : 'satelite' } catch { return 'satelite' }
}

const contenedor = ref(null)
const capa = ref(capaGuardada())
let mapa = null
let capaActual = null
let observador = null

function ponerCapa (valor) {
  const elegida = CAPAS.find(c => c.valor === valor) ?? CAPAS[0]
  capaActual?.remove()
  capaActual = elegida.crear(elegida.url, elegida.opciones).addTo(mapa)
  capaActual.bringToBack()
}

// ---------- Buscador de lugares ----------
const consulta = ref('')
const resultados = ref([])
const buscando = ref(false)
const mensajeBusqueda = ref('')

async function buscar () {
  const texto = consulta.value.trim()
  if (texto.length < 3) return
  buscando.value = true
  mensajeBusqueda.value = ''
  resultados.value = []
  try {
    resultados.value = await buscarLugares(texto, { soloBolivia: props.soloBolivia })
    if (!resultados.value.length) mensajeBusqueda.value = 'No encontré ese lugar. Prueba con otro nombre o marca el punto a mano en el mapa.'
  } catch {
    mensajeBusqueda.value = 'No se pudo buscar ahora. Revisa tu conexión o marca el punto a mano.'
  } finally {
    buscando.value = false
  }
}

function elegirResultado (r) {
  resultados.value = []
  consulta.value = r.titulo
  mapa?.flyTo([r.lat, r.lng], 15, { duration: 0.8 })
  emit('resultado', r)
}

// ---------- Mi ubicación en tiempo real (punto azul) ----------
// inactivo | buscando | activo | denegado (sin permiso) | sin-gps
const estadoGps = ref('inactivo')
const miPosicion = ref(null) // { lat, lng, precision (metros) }
let vigilancia = null
let puntoYo = null
let circuloPrecision = null
let irAlEncontrar = false

const iconoYo = L.divIcon({
  html: '<span class="punto-yo"><span class="punto-yo__pulso"></span></span>',
  className: 'punto-yo__contenedor',
  iconSize: [24, 24],
  iconAnchor: [12, 12]
})

const avisoGps = computed(() => {
  if (estadoGps.value === 'buscando') return tx.value.buscando
  if (estadoGps.value === 'denegado') return tx.value.denegado
  if (estadoGps.value === 'sin-gps') return tx.value.sinGps
  // En la compu la ubicación sale del wifi y puede ser aproximada
  if (miPosicion.value?.precision > 150) return tx.value.aproximada(Math.round(miPosicion.value.precision))
  return ''
})

function pintarYo ({ lat, lng, precision }) {
  if (!mapa) return
  if (!puntoYo) {
    circuloPrecision = L.circle([lat, lng], {
      radius: precision, color: '#4285f4', weight: 1, opacity: 0.5, fillColor: '#4285f4', fillOpacity: 0.12, interactive: false
    }).addTo(mapa)
    puntoYo = L.marker([lat, lng], { icon: iconoYo, interactive: false, keyboard: false, zIndexOffset: -500 }).addTo(mapa)
    return
  }
  puntoYo.setLatLng([lat, lng])
  circuloPrecision.setLatLng([lat, lng]).setRadius(precision)
}

function iniciarGps () {
  if (!('geolocation' in navigator)) {
    estadoGps.value = 'sin-gps'
    return
  }
  if (vigilancia !== null) navigator.geolocation.clearWatch(vigilancia)
  estadoGps.value = 'buscando'
  // watchPosition: se actualiza solo cada vez que la persona se mueve
  vigilancia = navigator.geolocation.watchPosition(
    (pos) => {
      const { latitude: lat, longitude: lng, accuracy } = pos.coords
      miPosicion.value = { lat, lng, precision: accuracy }
      pintarYo(miPosicion.value)
      estadoGps.value = 'activo'
      if (irAlEncontrar) {
        irAlEncontrar = false
        mapa?.flyTo([lat, lng], 16, { duration: 0.8 })
      }
    },
    (error) => {
      estadoGps.value = error.code === error.PERMISSION_DENIED ? 'denegado' : 'sin-gps'
    },
    { enableHighAccuracy: true, maximumAge: 5000, timeout: 20000 }
  )
}

function irAMiUbicacion () {
  if (estadoGps.value === 'activo' && miPosicion.value) {
    mapa.flyTo([miPosicion.value.lat, miPosicion.value.lng], 16, { duration: 0.8 })
    return
  }
  // Si todavia no se pidio, fallo o no hay permiso: se pide (y al encontrarla, se va ahi)
  irAlEncontrar = true
  iniciarGps()
}

function marcarAqui () {
  if (!miPosicion.value) return
  mapa.flyTo([miPosicion.value.lat, miPosicion.value.lng], 16, { duration: 0.8 })
  emit('marcar-aqui', { ...miPosicion.value })
}

// Lo más lejos que se puede ver: el mundo entero llena el mapa, sin franjas
// vacías arriba y abajo ni el mundo repetido a los costados.
function limitarAlejamiento () {
  if (!mapa) return
  const { x, y } = mapa.getSize()
  if (!x || !y) return
  const minimo = Math.max(0, Math.ceil(Math.log2(Math.max(x, y) / 256)))
  if (mapa.getMinZoom() !== minimo) mapa.setMinZoom(minimo)
}

function irA (lat, lng, zoom = 15) {
  mapa?.flyTo([lat, lng], zoom, { duration: 0.8 })
}

defineExpose({ irA, posicion: miPosicion, obtenerMapa: () => mapa })

onMounted(() => {
  mapa = L.map(contenedor.value, {
    center: props.centro,
    zoom: props.zoom,
    maxZoom: ACERCAMIENTO_MAXIMO,
    scrollWheelZoom: props.ruedaZoom,
    worldCopyJump: true,
    // Arriba del polo norte y abajo del polo sur no hay mapa: no se puede arrastrar hasta ahí
    maxBounds: [[-85.0511, -540], [85.0511, 540]],
    maxBoundsViscosity: 1
  })
  mapa.attributionControl.setPrefix(false)
  ponerCapa(capa.value)

  // Si cambia el tamaño (menú que se achica, celular girado, panel que se abre), se recalcula el mapa
  limitarAlejamiento()
  observador = new ResizeObserver(() => {
    mapa?.invalidateSize()
    limitarAlejamiento()
  })
  observador.observe(contenedor.value)

  if (props.gpsAlInicio) iniciarGps()
  emit('listo', mapa)
})

watch(capa, (valor) => {
  try { localStorage.setItem(CLAVE_CAPA, valor) } catch { /* sin almacenamiento */ }
  if (mapa) ponerCapa(valor)
})

onBeforeUnmount(() => {
  // Se deja de seguir la ubicación al salir de la página (ahorra batería)
  if (vigilancia !== null) navigator.geolocation.clearWatch(vigilancia)
  puntoYo = null
  circuloPrecision = null
  observador?.disconnect()
  mapa?.remove()
  mapa = null
  capaActual = null
})
</script>

<style scoped>
.mapa-cafe {
  /* las reglas "compactas" de abajo miran el ancho del mapa, no de la pantalla:
     un mapa chico dentro de una tarjeta tambien muestra solo los iconos */
  container-type: inline-size;
  --acento: #e0a84a;
  --acento-hondo: #c48a2c;
  --vidrio: rgb(30 22 16 / 0.88);
  position: relative;
  display: grid;
  gap: 10px;
}

/* ---------- Buscador de lugares ---------- */
.buscador-dir {
  position: relative;
  z-index: 2; /* los resultados quedan encima del mapa */
}
.buscador-dir__form {
  position: relative;
  display: flex;
  gap: 8px;
  align-items: center;
}
.buscador-dir__icono {
  position: absolute;
  top: 50%;
  left: 14px;
  color: #8a7458;
  transform: translateY(-50%);
  pointer-events: none;
}
.buscador-dir__input {
  flex: 1;
  min-width: 0;
  height: 44px;
  padding: 0 14px 0 42px;
  border: 1px solid rgba(184, 132, 42, 0.45);
  border-radius: 14px;
  background: rgba(255, 255, 255, 0.92);
  color: #3e2723;
  font: inherit;
  outline: none;
  transition: border-color 150ms ease, box-shadow 150ms ease;
}
.buscador-dir__input:focus {
  border-color: var(--acento);
  box-shadow: 0 0 0 3px rgba(224, 168, 74, 0.25);
}
.buscador-dir__boton {
  display: inline-flex;
  gap: 6px;
  align-items: center;
  height: 44px;
  padding: 0 16px;
  border: 0;
  border-radius: 14px;
  background: #5d4037;
  color: #fff6e8;
  font: inherit;
  font-weight: 600;
  cursor: pointer;
}
.buscador-dir__boton:disabled {
  opacity: 0.55;
  cursor: default;
}
.buscador-dir__mensaje {
  margin: 8px 0 0;
  color: #6d4c41;
  font-size: 0.82rem;
}
html[data-tema='oscuro'] .buscador-dir__mensaje {
  color: #cabfae;
}
.resultados {
  position: absolute;
  top: calc(100% + 6px);
  right: 0;
  left: 0;
  display: grid;
  max-height: 280px;
  margin: 0;
  padding: 6px;
  overflow-y: auto;
  border: 1px solid rgb(255 255 255 / 0.1);
  border-radius: 16px;
  background: #241a12;
  list-style: none;
  box-shadow: 0 12px 30px rgb(0 0 0 / 0.35);
}
.resultado {
  display: flex;
  gap: 10px;
  align-items: flex-start;
  width: 100%;
  padding: 10px 12px;
  border: 0;
  border-radius: 12px;
  background: transparent;
  color: #f5ead8;
  font: inherit;
  text-align: left;
  cursor: pointer;
}
.resultado .q-icon {
  flex: none;
  margin-top: 2px;
  color: var(--acento);
}
.resultado span {
  display: grid;
  gap: 2px;
}
.resultado small {
  color: #b5a48c;
  font-size: 0.8rem;
}
.resultado:hover,
.resultado:focus-visible {
  outline: none;
  background: rgba(224, 168, 74, 0.12);
}

/* ---------- Mapa ---------- */
.mapa-ubicacion {
  position: relative;
  z-index: 0; /* para que los controles de Leaflet no queden encima del menú y el header */
  width: 100%;
  overflow: hidden;
  border: 1px solid rgba(184, 132, 42, 0.4);
  border-radius: 18px;
}
.mapa-ubicacion--error {
  border-color: rgb(255 138 128 / 0.6);
}
.mapa-ubicacion__mapa {
  width: 100%;
  height: 100%;
}
/* Mientras cargan las fotos, el fondo es del color del mar de cada mapa (no el gris de Leaflet) */
.mapa-ubicacion--satelite .mapa-ubicacion__mapa {
  background: #0d2433;
}
.mapa-ubicacion--estandar .mapa-ubicacion__mapa {
  background: #aad3df;
}
.mapa-ubicacion--relieve .mapa-ubicacion__mapa {
  background: #97d2e3;
}

/* ---------- Selector de tipo de mapa ---------- */
.capas {
  position: absolute;
  top: 12px;
  right: 12px;
  z-index: 1000; /* encima de las capas de Leaflet */
  display: flex;
  gap: 2px;
  padding: 4px;
  border: 1px solid rgb(255 255 255 / 0.1);
  border-radius: 999px;
  background: var(--vidrio);
  backdrop-filter: blur(10px);
}
.capa {
  display: inline-flex;
  gap: 6px;
  align-items: center;
  min-height: 32px;
  padding: 0 12px;
  border: 0;
  border-radius: 999px;
  background: transparent;
  color: #c9b79a;
  font: inherit;
  font-size: 0.82rem;
  font-weight: 600;
  cursor: pointer;
  transition: color 150ms ease, background-color 150ms ease;
}
.capa--activa {
  background: var(--acento);
  color: #2a1f18;
}
.capa:focus-visible {
  outline: 2px solid var(--acento);
  outline-offset: 2px;
}
@media (hover: hover) and (pointer: fine) {
  .capa:not(.capa--activa):hover {
    color: #fff;
  }
}

/* ---------- Mi ubicación ---------- */
.controles-gps {
  position: absolute;
  right: 12px;
  bottom: 30px; /* encima de la atribución del mapa */
  z-index: 1000;
  display: flex;
  gap: 8px;
  align-items: center;
}
.boton-gps {
  display: grid;
  place-items: center;
  width: 42px;
  height: 42px;
  border: 1px solid rgb(255 255 255 / 0.1);
  border-radius: 999px;
  background: var(--vidrio);
  color: #c9b79a;
  cursor: pointer;
  backdrop-filter: blur(10px);
  transition: color 150ms ease, background-color 150ms ease;
}
.boton-gps--activo {
  color: #4285f4; /* el mismo azul del punto */
}
.boton-gps--texto {
  display: inline-flex;
  gap: 8px;
  width: auto;
  padding: 0 16px;
  background: var(--acento);
  color: #2a1f18;
  font: inherit;
  font-size: 0.85rem;
  font-weight: 700;
}
.boton-gps:focus-visible {
  outline: 2px solid var(--acento);
  outline-offset: 2px;
}
@media (hover: hover) and (pointer: fine) {
  .boton-gps:not(.boton-gps--texto):hover {
    color: #fff;
  }
  .boton-gps--texto:hover {
    background: var(--acento-hondo);
  }
}
.aviso-gps {
  position: absolute;
  bottom: 30px;
  left: 12px;
  z-index: 1000;
  max-width: min(360px, calc(100% - 140px));
  margin: 0;
  padding: 8px 12px;
  border: 1px solid rgb(255 255 255 / 0.1);
  border-radius: 12px;
  background: var(--vidrio);
  color: #f0e3cc;
  font-size: 0.8rem;
  line-height: 1.4;
  backdrop-filter: blur(10px);
}

/* En el celular (o en un mapa angosto), solo los íconos para que no tape el mapa */
@container (max-width: 480px) {
  .capa span,
  .boton-gps--texto span {
    display: none;
  }
  .capa {
    padding: 0 10px;
  }
  .boton-gps--texto {
    width: 42px;
    padding: 0;
  }
  .aviso-gps {
    right: 12px;
    bottom: 80px;
    max-width: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .capa,
  .boton-gps {
    transition: none;
  }
}
</style>
