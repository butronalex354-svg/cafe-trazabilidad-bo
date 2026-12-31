<template>
  <div ref="raiz">
    <MapaCafe :height="height" :centro="[-16.5, -66.5]" :zoom="4" :idioma="idioma" :texto-volver="t.verRuta" @listo="alEstarListo" @volver="verRuta" />
    <!-- Un viaje al otro lado del mar no deja ver la carretera de lejos: se acerca a cada parte -->
    <div v-if="partes.length > 1" class="partes-viaje" role="group" :aria-label="t.partes">
      <button v-for="(p, i) in partes" :key="i" type="button" class="parte-viaje" @click="verParte(p)">
        <q-icon :name="p.medio === 'barco' ? 'directions_boat' : 'local_shipping'" size="18px" />
        {{ p.medio === 'barco' ? t.verBarco : t.verCamion }}<span v-if="p.km" class="parte-viaje__km">{{ formatoNumero(Math.round(p.km)) }} km</span>
      </button>
      <button type="button" class="parte-viaje" @click="verRuta">
        <q-icon name="public" size="18px" />
        {{ t.verTodo }}
      </button>
    </div>
    <div class="leyenda-ruta">
      <span v-if="origen"><span class="muestra-pin"></span>{{ t.origen }}</span>
      <span v-if="hayPuntos"><span class="muestra-etapa">1</span>{{ t.etapas }}</span>
      <span v-if="hayVehiculo"><q-icon :name="iconoMedioActual" size="16px" color="amber-8" />{{ t.ahora }}</span>
      <span><span class="muestra-linea muestra-linea--camion"></span>{{ t.camion }}</span>
      <span v-if="hayBarco"><span class="muestra-linea muestra-linea--barco"></span>{{ t.barco }}</span>
      <span v-if="hayPendiente"><span class="muestra-linea muestra-linea--pendiente"></span>{{ t.falta }}</span>
      <span v-if="hayGps"><span class="muestra-linea muestra-linea--gps"></span>{{ t.gps }}</span>
      <span v-if="hayPuerto"><q-icon name="anchor" size="16px" color="light-blue-8" />{{ t.puerto }}</span>
      <span v-if="destino"><span class="muestra-destino">⚑</span>{{ t.destino }}</span>
      <span v-if="parcela && !hayPuntos" class="text-grey-7">{{ t.sinPuntos }}</span>
    </div>

    <!-- Hora estimada de llegada, como en Google Maps -->
    <div v-if="mostrarLlegada && estimacion" class="llegada q-mt-sm" role="status" aria-live="polite">
      <template v-if="estimacion.entregado">
        <q-icon name="check_circle" color="positive" size="22px" />
        <div><b>{{ t.entregado }}</b></div>
      </template>
      <template v-else>
        <q-icon :name="iconoMedioActual" color="amber-8" size="26px" class="llegada__icono" />
        <div class="llegada__texto">
          <div class="text-caption text-grey-8">{{ t.llegada }}</div>
          <div class="llegada__fecha">{{ fechaLlegada }}</div>
          <div class="text-body2">
            {{ t.faltan(formatoNumero(estimacion.km_restantes)) }} · ≈ {{ duracion(estimacion.horas.total) }}
          </div>
          <div class="llegada__desglose">
            <q-chip v-if="estimacion.horas.manejo" dense square icon="local_shipping" color="amber-1" text-color="brown-9">{{ t.manejo }} {{ duracion(estimacion.horas.manejo) }}</q-chip>
            <q-chip v-if="estimacion.horas.descansos" dense square icon="hotel" color="amber-1" text-color="brown-9">{{ t.descansos }} {{ duracion(estimacion.horas.descansos) }}</q-chip>
            <q-chip v-if="estimacion.horas.navegacion" dense square icon="directions_boat" color="blue-1" text-color="blue-10">{{ t.navegacion }} {{ duracion(estimacion.horas.navegacion) }}</q-chip>
            <q-chip v-for="(e, i) in estimacion.esperas" :key="i" dense square icon="schedule" color="orange-1" text-color="deep-orange-10">{{ t.esperas[e.motivo] || e.motivo }} {{ duracion(e.horas) }}</q-chip>
          </div>
          <div class="text-caption text-grey-8">
            <q-icon :name="estimacion.desde?.tipo === 'gps' ? 'my_location' : 'place'" size="14px" />
            {{ textoDesde }}
          </div>
          <div v-if="estimacion.aproximada" class="text-caption text-orange-9">
            <q-icon name="info" size="14px" /> {{ t.aproximada }}
          </div>
          <div class="text-caption text-grey-6">{{ t.aviso }}</div>
        </div>
      </template>
    </div>
  </div>
</template>

<script setup>
// Mapa de la ruta de un lote exportado, como Google Maps:
// - la parcela de origen y cada etapa del envio numerada;
// - entre etapa y etapa, el camino real (por carretera en dorado, por mar en
//   azul) que calculo el servidor; los envios viejos sin camino, en recta;
// - el rastro del GPS del celular del chofer (verde) y el camion o barco donde
//   esta ahora;
// - punteado, lo que falta hasta el destino, y abajo la hora estimada de
//   llegada con su desglose (manejo, descansos, mar, frontera, puerto, aduana).
// Con url-seguimiento se actualiza solo cada minuto mientras se ve.
// Se usa en el panel del Administrador, en la pagina publica del QR (que puede
// estar en ingles) y en la pantalla del chofer.
import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import L from 'leaflet'
import { api } from '@/boot/axios'
import MapaCafe from '@/components/mapa/MapaCafe.vue'
import { centro as centroPoligono, bordeValido } from '@/utils/geo'
import { iconoPin, iconoEtapa, iconoDestino, iconoPuerto, lineaRuta, lineaTramo, lineaGps, iconoVehiculo, mismaVuelta, escapar } from '@/utils/capasMapa'

const props = defineProps({
  parcela: { type: Object, default: null }, // { ubicacion: "lat, lng", poligono, nombre_parcela }
  envios: { type: Array, default: () => [] }, // [{ estado, fecha, lugar, lat, lng, medio, ruta, tramos }]
  exportacion: { type: Object, default: null }, // { ciudad_destino, pais_destino, lat_destino, lng_destino, medio_transporte }
  etiquetaEstado: { type: Function, default: e => e },
  formatearFecha: { type: Function, default: f => f },
  height: { type: String, default: '340px' },
  idioma: { type: String, default: 'es' },
  // { recorrido_gps, ultima_posicion_gps, estimacion } ya cargado...
  seguimiento: { type: Object, default: null },
  // ...o de donde pedirlo (y refrescarlo cada minuto)
  urlSeguimiento: { type: String, default: '' },
  mostrarLlegada: { type: Boolean, default: true }
})
const emit = defineEmits(['seguimiento'])

const TEXTOS = {
  es: {
    verRuta: 'Ver toda la ruta',
    origen: 'Parcela de origen',
    etapas: 'Etapas del envío',
    camion: 'Por carretera',
    barco: 'Por mar',
    falta: 'Falta recorrer',
    gps: 'GPS del chofer',
    destino: 'Destino',
    puerto: 'Puerto de embarque',
    partes: 'Ver cada parte del viaje',
    verCamion: 'Ver el camión',
    verBarco: 'Ver el barco',
    verTodo: 'Todo el viaje',
    sinPuntos: 'Todavía no se cargó ninguna etapa del envío con su ubicación.',
    ahora: 'Aquí está ahora',
    entregado: 'El lote ya fue entregado al comprador.',
    llegada: 'Llegada estimada',
    faltan: km => `Faltan ${km} km`,
    manejo: 'Manejo',
    descansos: 'Descansos del chofer',
    navegacion: 'En barco',
    esperas: { frontera: 'Frontera', puerto: 'Puerto', aduana_destino: 'Aduana de destino' },
    desdeGps: (lugar, hace) => `Desde la ubicación del chofer${lugar ? ' (' + lugar + ')' : ''}, ${hace}`,
    desdeEtapa: lugar => `Desde el último estado cargado${lugar ? ': ' + lugar : ''}`,
    desdeOrigen: 'Desde la parcela (todavía no salió)',
    aproximada: 'Distancia aproximada en línea recta: el servicio de rutas no respondió.',
    aviso: 'Es un cálculo: el tiempo real cambia con el tráfico, el clima, los bloqueos y los trámites.',
    hace: m => m < 1 ? 'hace un momento' : m < 60 ? `hace ${m} min` : m < 1440 ? `hace ${Math.round(m / 60)} h` : `hace ${Math.round(m / 1440)} días`,
    dias: (d, h) => h ? `${d} ${d === 1 ? 'día' : 'días'} y ${h} h` : `${d} ${d === 1 ? 'día' : 'días'}`,
    locale: 'es-BO'
  },
  en: {
    verRuta: 'Show the whole route',
    origen: 'Farm of origin',
    etapas: 'Shipping stages',
    camion: 'By road',
    barco: 'By sea',
    falta: 'Still to go',
    gps: "Driver's GPS",
    destino: 'Destination',
    puerto: 'Port of departure',
    partes: 'See each part of the trip',
    verCamion: 'See the truck',
    verBarco: 'See the ship',
    verTodo: 'Whole trip',
    sinPuntos: 'No shipping stage with a location has been recorded yet.',
    ahora: 'It is here now',
    entregado: 'The lot has already been delivered to the buyer.',
    llegada: 'Estimated arrival',
    faltan: km => `${km} km to go`,
    manejo: 'Driving',
    descansos: 'Driver rest',
    navegacion: 'At sea',
    esperas: { frontera: 'Border', puerto: 'Port', aduana_destino: 'Destination customs' },
    desdeGps: (lugar, hace) => `From the driver's location${lugar ? ' (' + lugar + ')' : ''}, ${hace}`,
    desdeEtapa: lugar => `From the last recorded stage${lugar ? ': ' + lugar : ''}`,
    desdeOrigen: 'From the farm (it has not left yet)',
    aproximada: 'Approximate straight-line distance: the routing service did not respond.',
    aviso: 'This is an estimate: traffic, weather, road blocks and paperwork change the real time.',
    hace: m => m < 1 ? 'just now' : m < 60 ? `${m} min ago` : m < 1440 ? `${Math.round(m / 60)} h ago` : `${Math.round(m / 1440)} days ago`,
    dias: (d, h) => h ? `${d} ${d === 1 ? 'day' : 'days'} ${h} h` : `${d} ${d === 1 ? 'day' : 'days'}`,
    locale: 'en-US'
  }
}
const t = computed(() => TEXTOS[props.idioma] || TEXTOS.es)

const vivo = ref(props.seguimiento)
watch(() => props.seguimiento, v => { vivo.value = v; dibujar() })
// Se agrego una etapa (o el comprador dijo que ya le llego): se dibuja al
// momento y se vuelve a preguntar por donde va
watch(() => props.envios.map(e => `${e.id}:${e.estado}`).join(), () => {
  const llego = props.envios.some(e => e.estado === 'entregado')
  if (vivo.value && llego !== !!estimacion.value?.entregado) {
    vivo.value = llego ? { ...vivo.value, estimacion: { entregado: true } } : null
  }
  dibujar()
  yaPidio = false
  actualizar()
})
const estimacion = computed(() => vivo.value?.estimacion || null)

const origen = computed(() => {
  const p = props.parcela
  if (!p) return null
  if (p.ubicacion) {
    const [lat, lng] = p.ubicacion.split(',').map(x => parseFloat(x.trim()))
    if (Number.isFinite(lat) && Number.isFinite(lng)) return [lat, lng]
  }
  if (bordeValido(p.poligono)) {
    const c = centroPoligono(p.poligono)
    return [c.lat, c.lng]
  }
  return null
})
const etapas = computed(() => props.envios.filter(e => e.lat !== null && e.lat !== undefined && Number.isFinite(Number(e.lat)) && Number.isFinite(Number(e.lng))))
const destino = computed(() => {
  const x = props.exportacion
  return x && x.lat_destino !== null && x.lat_destino !== undefined ? [Number(x.lat_destino), Number(x.lng_destino)] : null
})
const hayPuntos = computed(() => etapas.value.length > 0)
const hayGps = computed(() => (vivo.value?.recorrido_gps?.length || 0) >= 2)
const hayBarco = computed(() => props.exportacion?.medio_transporte === 'barco' || props.envios.some(e => e.medio === 'barco'))
const hayPendiente = computed(() => (estimacion.value?.tramos?.length || 0) > 0)
const entregado = computed(() => props.envios.some(e => e.estado === 'entregado') || !!estimacion.value?.entregado)
const medioActual = computed(() => estimacion.value?.tramos?.[0]?.medio || [...props.envios].reverse().find(e => e.medio)?.medio || 'camion')
const iconoMedioActual = computed(() => medioActual.value === 'barco' ? 'directions_boat' : 'local_shipping')
// El camion (o barco) se dibuja donde esta ahora, salvo si todavia esta en la parcela
const hayVehiculo = computed(() => {
  const est = estimacion.value
  return !!(est && !est.entregado && est.desde && (est.desde.tipo !== 'origen' || !origen.value))
})

// ---------- Textos del recuadro de llegada ----------
const fechaLlegada = computed(() => {
  const iso = estimacion.value?.llegada_estimada
  if (!iso) return ''
  const texto = new Date(iso).toLocaleString(t.value.locale, { weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' })
  return texto.charAt(0).toUpperCase() + texto.slice(1)
})
const ahora = ref(Date.now())
const textoDesde = computed(() => {
  const d = estimacion.value?.desde
  if (!d) return ''
  if (d.tipo === 'gps') {
    const minutos = d.hora ? Math.max(0, Math.round((ahora.value - new Date(d.hora).getTime()) / 60000)) : 0
    return t.value.desdeGps(d.lugar, t.value.hace(minutos))
  }
  if (d.tipo === 'etapa') return t.value.desdeEtapa(d.lugar)
  return t.value.desdeOrigen
})
function duracion (horas) {
  const h = Number(horas) || 0
  if (h < 1) return `${Math.max(1, Math.round(h * 60))} min`
  if (h < 24) return `${Math.round(h)} h`
  const dias = Math.floor(h / 24)
  return t.value.dias(dias, Math.round(h - dias * 24))
}
function formatoNumero (n) {
  return Number(n || 0).toLocaleString(t.value.locale)
}

// ---------- Dibujo ----------
// Las partes del viaje seguidas por el mismo medio: camion hasta el puerto,
// barco hasta la costa... (cada una con su boton para verla de cerca)
const partes = shallowRef([])
const hayPuerto = ref(false)
function sumarParte (lista, medio, puntos, km) {
  const ultima = lista[lista.length - 1]
  if (ultima?.medio === medio) {
    ultima.puntos.push(...puntos)
    ultima.km += Number(km) || 0
  } else {
    lista.push({ medio, puntos: [...puntos], km: Number(km) || 0 })
  }
}
function verParte (parte) {
  if (!mapaActual) return
  usuarioMovio = true // que no se vuelva a alejar solo al refrescar
  mapaActual.fitBounds(L.latLngBounds(parte.puntos), { padding: [36, 36], maxZoom: 12 })
}

// Corre toda una linea una vuelta entera (360°) para que empiece del mismo
// lado del mundo que lo anterior (rutas por el Pacifico hacia Asia).
function alinear (puntos, referenciaLng) {
  if (!puntos?.length || !Number.isFinite(referenciaLng)) return puntos || []
  const [, lng0] = mismaVuelta(puntos[0][0], puntos[0][1], referenciaLng)
  const corrimiento = lng0 - puntos[0][1]
  return corrimiento ? puntos.map(([la, ln]) => [la, ln + corrimiento]) : puntos
}

function popupEtapa (e, i) {
  const partes = [`<b>${i + 1}. ${escapar(props.etiquetaEstado(e.estado))}</b>`]
  if (e.lugar) partes.push(escapar(e.lugar))
  partes.push(escapar(props.formatearFecha(e.fecha)))
  if (e.distancia_km) partes.push(`${Number(e.distancia_km).toLocaleString(t.value.locale)} km`)
  return partes.join('<br>')
}

function dibujar () {
  if (!mapaActual) return
  capa.clearLayers()
  const puntos = []
  const viaje = []
  let previo = null

  if (origen.value) {
    L.marker(origen.value, { icon: iconoPin, title: t.value.origen }).addTo(capa)
      .bindPopup(`<b>${escapar(t.value.origen)}</b><br>${escapar(props.parcela?.nombre_parcela || '')}`)
    puntos.push(origen.value)
    previo = origen.value
  }

  etapas.value.forEach((e, i) => {
    let p = [Number(e.lat), Number(e.lng)]
    // Casi siempre un camino; dos si paso del camion al barco en la misma etapa
    const caminos = (e.tramos?.length ? e.tramos : [{ medio: e.medio, geometria: e.ruta, km: e.distancia_km }])
      .filter(c => Array.isArray(c.geometria) && c.geometria.length >= 2)
    if (caminos.length) {
      let anterior = previo
      for (const c of caminos) {
        const camino = alinear(c.geometria, anterior?.[1])
        lineaTramo(camino, c.medio || 'camion').addTo(capa)
        puntos.push(...camino)
        sumarParte(viaje, c.medio || 'camion', camino, c.km)
        anterior = camino[camino.length - 1]
      }
      p = mismaVuelta(p[0], p[1], anterior[1])
    } else {
      if (previo) p = mismaVuelta(p[0], p[1], previo[1])
      if (previo) lineaRuta([previo, p]).addTo(capa)
    }
    L.marker(p, { icon: iconoEtapa(i + 1, e.estado), zIndexOffset: 100 + i }).addTo(capa).bindPopup(popupEtapa(e, i))
    puntos.push(p)
    previo = p
  })

  // Rastro del GPS del chofer
  if (hayGps.value) {
    const rastro = alinear(vivo.value.recorrido_gps, previo?.[1] ?? origen.value?.[1])
    lineaGps(rastro).addTo(capa)
    puntos.push(...rastro)
  }

  // Donde esta ahora y lo que falta
  const est = estimacion.value
  let finCamino = previo
  if (est && !est.entregado && est.desde) {
    const ref = previo?.[1]
    const aqui = mismaVuelta(Number(est.desde.lat), Number(est.desde.lng), ref)
    let anterior = aqui
    for (const tramo of est.tramos || []) {
      if (!Array.isArray(tramo.geometria) || tramo.geometria.length < 2) continue
      const camino = alinear(tramo.geometria, anterior[1])
      lineaTramo(camino, tramo.medio, { pendiente: true }).addTo(capa)
      puntos.push(...camino)
      sumarParte(viaje, tramo.medio, camino, tramo.km)
      anterior = camino[camino.length - 1]
    }
    finCamino = anterior
    const enVivo = est.desde.tipo === 'gps' && est.desde.hora && (Date.now() - new Date(est.desde.hora).getTime()) < 30 * 60000
    if (hayVehiculo.value) {
      L.marker(aqui, { icon: iconoVehiculo(medioActual.value, { enVivo }), zIndexOffset: 1000, title: t.value.ahora }).addTo(capa)
        .bindPopup(`<b>${escapar(t.value.ahora)}</b>${est.desde.lugar ? '<br>' + escapar(est.desde.lugar) : ''}<br>${escapar(textoDesde.value)}`)
      puntos.push(aqui)
    }
  }

  // Donde pasa del camion al barco
  const cambio = viaje.findIndex((v, i) => v.medio === 'barco' && viaje[i - 1]?.medio === 'camion')
  hayPuerto.value = cambio > 0
  if (cambio > 0) {
    L.marker(viaje[cambio].puntos[0], { icon: iconoPuerto, title: t.value.puerto, zIndexOffset: 40 }).addTo(capa)
      .bindPopup(`<b>${escapar(t.value.puerto)}</b><br>${escapar(props.exportacion?.puerto_embarque || '')}`)
  }
  partes.value = viaje

  if (destino.value) {
    const x = props.exportacion
    const d = mismaVuelta(destino.value[0], destino.value[1], finCamino?.[1])
    L.marker(d, { icon: iconoDestino, zIndexOffset: 50 }).addTo(capa)
      .bindPopup(`<b>${escapar(t.value.destino)}</b><br>${escapar([x.ciudad_destino, x.pais_destino].filter(Boolean).join(', '))}`)
    // Sin calculo de ruta (envios viejos en avion): recta punteada hasta el
    // destino. Mientras el camino todavia se esta pidiendo no se dibuja nada,
    // para no mostrar una recta que no es por donde va.
    const esperando = !!props.urlSeguimiento && !vivo.value
    if (!hayPendiente.value && !esperando && previo && !entregado.value) lineaRuta([previo, d], { pendiente: true }).addTo(capa)
    puntos.push(d)
  }

  limites = puntos.length ? L.latLngBounds(puntos) : null
  encuadrar()
}

const raiz = ref(null)
const capa = L.featureGroup()
let mapaActual = null
let limites = null
let observador = null
let usuarioMovio = false
let reloj = null
let pidiendo = false
let yaPidio = false

function alEstarListo (mapa) {
  mapaActual = mapa
  capa.addTo(mapa)
  dibujar()
  // Dentro de un panel cerrado (q-expansion-item) el mapa nace con tamaño 0 y
  // el encuadre sale mal: se repite cada vez que el contenedor cambia de
  // tamaño (al abrir el panel), hasta que la persona mueve el mapa. Tambien es
  // cuando se pide el seguimiento por primera vez (no antes, para no pedir el
  // de todos los lotes de la lista).
  observador = new ResizeObserver(() => {
    mapaActual?.invalidateSize()
    encuadrar()
    if (!yaPidio) actualizar()
  })
  observador.observe(raiz.value)
  for (const ev of ['mousedown', 'touchstart', 'wheel']) raiz.value.addEventListener(ev, () => { usuarioMovio = true }, { passive: true })
  if (props.urlSeguimiento) {
    reloj = setInterval(() => {
      ahora.value = Date.now()
      if (!entregado.value || !yaPidio) actualizar()
    }, 60000)
  }
}

async function actualizar () {
  if (!props.urlSeguimiento || pidiendo) return
  if (!(raiz.value?.clientWidth > 0) || document.visibilityState === 'hidden') return
  pidiendo = true
  yaPidio = true
  try {
    const { data } = await api.get(props.urlSeguimiento)
    vivo.value = data
    emit('seguimiento', data)
    dibujar()
  } catch {
    // Sin conexion: se queda lo ultimo que se vio y se reintenta al minuto
  } finally {
    pidiendo = false
  }
}

function encuadrar () {
  if (!mapaActual || !limites || usuarioMovio || !(raiz.value?.clientWidth > 0)) return
  if (limites.getNorthEast().equals(limites.getSouthWest())) mapaActual.setView(limites.getCenter(), 10, { animate: false })
  else mapaActual.fitBounds(limites, { padding: [36, 36], maxZoom: 12, animate: false })
}
// boton "Ver toda la ruta": vuelve a encuadrar aunque la persona haya movido el mapa
function verRuta () {
  if (!mapaActual || !limites) return
  if (limites.getNorthEast().equals(limites.getSouthWest())) mapaActual.setView(limites.getCenter(), 10)
  else mapaActual.fitBounds(limites, { padding: [36, 36], maxZoom: 12 })
}
onBeforeUnmount(() => {
  observador?.disconnect()
  clearInterval(reloj)
  mapaActual = null
})
</script>

<style scoped>
.partes-viaje {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 10px;
}
.parte-viaje {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 36px;
  padding: 4px 14px;
  border: 1px solid rgba(184, 132, 42, 0.55);
  border-radius: 999px;
  background: #fff;
  color: #4e342e;
  font: inherit;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  transition: background-color .15s ease;
}
.parte-viaje:hover {
  background: #fff3d6;
}
.parte-viaje:focus-visible {
  outline: 2px solid #b8842a;
  outline-offset: 2px;
}
.parte-viaje__km {
  font-weight: 400;
  opacity: 0.75;
}
html[data-tema="oscuro"] .parte-viaje {
  background: #33261c;
  color: #f3e3c8;
  border-color: rgba(224, 168, 74, 0.4);
}
html[data-tema="oscuro"] .parte-viaje:hover {
  background: #443324;
}
.leyenda-ruta {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 16px;
  margin-top: 8px;
  font-size: 12px;
  color: #6d4c41;
}
.leyenda-ruta > span {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}
.muestra-pin {
  width: 12px;
  height: 12px;
  border: 2px solid #2a1f18;
  border-radius: 50% 50% 50% 0;
  background: #e0a84a;
  transform: rotate(-45deg);
}
.muestra-etapa {
  display: grid;
  place-items: center;
  width: 16px;
  height: 16px;
  border-radius: 50%;
  background: #1e88e5;
  color: #fff;
  font-size: 10px;
  font-weight: 700;
}
.muestra-destino {
  display: grid;
  place-items: center;
  width: 16px;
  height: 16px;
  border-radius: 50%;
  background: #43a047;
  color: #fff;
  font-size: 10px;
}
.muestra-linea {
  display: inline-block;
  width: 26px;
  height: 0;
  border-top: 4px solid #ffb300;
  border-radius: 2px;
}
.muestra-linea--barco {
  border-top: 4px dashed #1e88e5;
}
.muestra-linea--pendiente {
  border-top: 4px dotted #8d6e63;
}
.muestra-linea--gps {
  border-top-color: #66bb6a;
}
.llegada {
  display: flex;
  gap: 12px;
  align-items: flex-start;
  padding: 12px 14px;
  border: 1px solid rgba(184, 132, 42, 0.4);
  border-radius: 14px;
  background: rgba(255, 248, 225, 0.75);
  color: #3e2723;
}
.llegada__icono {
  margin-top: 4px;
}
.llegada__texto {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}
.llegada__fecha {
  font-size: 1.15rem;
  font-weight: 700;
  color: #2e7d32;
}
.llegada__desglose {
  display: flex;
  flex-wrap: wrap;
  margin: 2px -2px;
}
html[data-tema="oscuro"] .leyenda-ruta {
  color: #cabfae;
}
html[data-tema="oscuro"] .llegada {
  background: rgba(255, 255, 255, 0.06);
  border-color: rgba(224, 168, 74, 0.3);
  color: #f0e6d8;
}
html[data-tema="oscuro"] .llegada__fecha {
  color: #a5d6a7;
}
</style>
