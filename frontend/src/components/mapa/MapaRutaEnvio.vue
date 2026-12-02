<template>
  <div ref="raiz">
    <MapaCafe :height="height" :centro="[-16.5, -66.5]" :zoom="4" :idioma="idioma" :texto-volver="t.verRuta" @listo="alEstarListo" @volver="verRuta" />
    <div class="leyenda-ruta">
      <span><span class="muestra-pin"></span>{{ t.origen }}</span>
      <span><span class="muestra-etapa">1</span>{{ t.etapas }}</span>
      <span v-if="destino"><span class="muestra-destino">⚑</span>{{ t.destino }}</span>
      <span v-if="!hayPuntos" class="text-grey-7">{{ t.sinPuntos }}</span>
    </div>
  </div>
</template>

<script setup>
// Mapa de la ruta de un lote exportado: la parcela de origen, cada etapa del
// envio con su punto GPS (numeradas en orden), la linea por donde ya paso y,
// punteada, lo que falta hasta el destino. Se usa en el panel del
// Administrador y en la pagina publica del QR (que puede estar en ingles).
import { computed, onBeforeUnmount, ref } from 'vue'
import L from 'leaflet'
import MapaCafe from '@/components/mapa/MapaCafe.vue'
import { centro as centroPoligono, bordeValido } from '@/utils/geo'
import { iconoPin, iconoEtapa, iconoDestino, lineaRuta, escapar } from '@/utils/capasMapa'

const props = defineProps({
  parcela: { type: Object, default: null }, // { ubicacion: "lat, lng", poligono, nombre_parcela }
  envios: { type: Array, default: () => [] }, // [{ estado, fecha, lugar, lat, lng }]
  exportacion: { type: Object, default: null }, // { ciudad_destino, pais_destino, lat_destino, lng_destino }
  etiquetaEstado: { type: Function, default: e => e },
  formatearFecha: { type: Function, default: f => f },
  height: { type: String, default: '340px' },
  idioma: { type: String, default: 'es' }
})

const TEXTOS = {
  es: { verRuta: 'Ver toda la ruta', origen: 'Parcela de origen', etapas: 'Etapas del envío', destino: 'Destino', sinPuntos: 'Todavía no hay puntos GPS cargados en el envío.' },
  en: { verRuta: 'Show the whole route', origen: 'Farm of origin', etapas: 'Shipping stages', destino: 'Destination', sinPuntos: 'No GPS points have been recorded for this shipment yet.' }
}
const t = computed(() => TEXTOS[props.idioma] || TEXTOS.es)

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
const etapas = computed(() => props.envios.filter(e => Number.isFinite(Number(e.lat)) && Number.isFinite(Number(e.lng)) && e.lat !== null && e.lng !== null))
const destino = computed(() => {
  const x = props.exportacion
  return x && x.lat_destino !== null && x.lat_destino !== undefined ? [Number(x.lat_destino), Number(x.lng_destino)] : null
})
const hayPuntos = computed(() => etapas.value.length > 0)

function alEstarListo (mapa) {
  const puntos = []
  if (origen.value) {
    L.marker(origen.value, { icon: iconoPin, title: t.value.origen }).addTo(mapa)
      .bindPopup(`<b>${escapar(t.value.origen)}</b><br>${escapar(props.parcela?.nombre_parcela || '')}`)
    puntos.push(origen.value)
  }
  etapas.value.forEach((e, i) => {
    const p = [Number(e.lat), Number(e.lng)]
    L.marker(p, { icon: iconoEtapa(i + 1, e.estado), zIndexOffset: 100 + i }).addTo(mapa)
      .bindPopup(`<b>${i + 1}. ${escapar(props.etiquetaEstado(e.estado))}</b>${e.lugar ? '<br>' + escapar(e.lugar) : ''}<br>${escapar(props.formatearFecha(e.fecha))}`)
    puntos.push(p)
  })
  if (puntos.length >= 2) lineaRuta(puntos).addTo(mapa)

  if (destino.value) {
    const x = props.exportacion
    L.marker(destino.value, { icon: iconoDestino, zIndexOffset: 50 }).addTo(mapa)
      .bindPopup(`<b>${escapar(t.value.destino)}</b><br>${escapar([x.ciudad_destino, x.pais_destino].filter(Boolean).join(', '))}`)
    const ultimo = puntos[puntos.length - 1]
    const entregado = props.envios.some(e => e.estado === 'entregado')
    if (ultimo) lineaRuta([ultimo, destino.value], { pendiente: !entregado }).addTo(mapa)
    puntos.push(destino.value)
  }

  limites = puntos.length ? L.latLngBounds(puntos) : null
  mapaActual = mapa
  encuadrar()
  // Dentro de un panel cerrado (q-expansion-item) el mapa nace con tamaño 0 y
  // el encuadre sale mal: se repite cada vez que el contenedor cambia de
  // tamaño (al abrir el panel), hasta que la persona mueve el mapa.
  observador = new ResizeObserver(() => { mapaActual?.invalidateSize(); encuadrar() })
  observador.observe(raiz.value)
  for (const ev of ['mousedown', 'touchstart', 'wheel']) raiz.value.addEventListener(ev, () => { usuarioMovio = true }, { passive: true })
}

const raiz = ref(null)
let mapaActual = null
let limites = null
let observador = null
let usuarioMovio = false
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
onBeforeUnmount(() => { observador?.disconnect(); mapaActual = null })
</script>

<style scoped>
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
</style>
