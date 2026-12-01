<template>
  <div>
    <q-btn-toggle
      v-model="modo"
      spread
      no-caps
      dense
      unelevated
      toggle-color="brown-7"
      color="white"
      text-color="brown-8"
      class="q-mb-sm modo-toggle"
      :options="[
        { label: 'Marcar ubicación', value: 'punto', icon: 'place' },
        { label: 'Dibujar el borde', value: 'borde', icon: 'pentagon' }
      ]"
    />
    <!-- El mismo mapa de todo el sistema (diseño de AutoMaster): buscador de
         lugares, tipo de mapa, "mi ubicación" en tiempo real y el boton para
         marcar la parcela donde uno esta parado -->
    <MapaCafe
      ref="mapaCafe"
      height="320px"
      buscador
      gps-al-inicio
      texto-marcar-aqui="Marcar mi parcela aquí"
      :centro="centroInicial"
      :zoom="zoomInicial"
      @listo="alEstarListo"
      @resultado="r => modo === 'punto' && ubicarMarcador(r.lat, r.lng)"
      @marcar-aqui="p => ubicarMarcador(p.lat, p.lng)"
    />
    <div class="text-caption text-grey-7 q-mt-xs">
      <template v-if="modo === 'punto'">Busca el lugar, toca "Marcar mi parcela aquí" si estás en ella, o haz clic en el mapa para marcar la ubicación exacta.</template>
      <template v-else>Haz clic en cada esquina del terreno, en orden, para dibujar su borde (mínimo 3 puntos).</template>
    </div>
    <div v-if="modo === 'borde' || puntos.length" class="row items-center q-gutter-xs q-mt-xs">
      <span class="text-caption text-brown-8">
        {{ puntos.length }} {{ puntos.length === 1 ? 'punto' : 'puntos' }}
        <template v-if="puntos.length >= 3"> · área marcada: {{ formatoHa(areaHectareas(puntos)) }} ha</template>
      </span>
      <q-space />
      <q-btn flat dense no-caps size="sm" icon="undo" label="Deshacer punto" color="brown-7" :disable="!puntos.length" @click="deshacerPunto" />
      <q-btn flat dense no-caps size="sm" icon="delete_outline" label="Borrar borde" color="negative" :disable="!puntos.length" @click="borrarBorde" />
    </div>
  </div>
</template>

<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'
import L from 'leaflet'
import MapaCafe from '@/components/mapa/MapaCafe.vue'
import { areaHectareas, centro, formatoHa } from '@/utils/geo'
import { areaParcela, lineaBorde, iconoPin, COLOR_BORDE } from '@/utils/capasMapa'

const props = defineProps({
  modelValue: { type: String, default: '' }, // "lat, lng"
  poligono: { type: Array, default: null } // borde: [[lat, lng], ...]
})
const emit = defineEmits(['update:modelValue', 'update:poligono'])

const modo = ref('punto')
const puntos = ref(Array.isArray(props.poligono) ? props.poligono.map(p => [Number(p[0]), Number(p[1])]) : [])
let map = null
let marker = null
let capaBorde = null

function parseCoords (texto) {
  if (!texto) return null
  const partes = texto.split(',').map(p => parseFloat(p.trim()))
  if (partes.length === 2 && !Number.isNaN(partes[0]) && !Number.isNaN(partes[1])) {
    return { lat: partes[0], lng: partes[1] }
  }
  return null
}

// Si la parcela ya tiene ubicacion se abre ahi; si no, en los Yungas de La Paz
const inicial = parseCoords(props.modelValue) || centro(puntos.value)
const centroInicial = inicial ? [inicial.lat, inicial.lng] : [-16.0, -67.6]
const zoomInicial = inicial ? 16 : 8

function ponerPin (lat, lng) {
  if (marker) {
    marker.setLatLng([lat, lng])
  } else {
    marker = L.marker([lat, lng], { icon: iconoPin, title: 'Parcela' }).addTo(map)
  }
}

function ubicarMarcador (lat, lng) {
  if (!map) return
  ponerPin(lat, lng)
  emit('update:modelValue', `${lat.toFixed(6)}, ${lng.toFixed(6)}`)
}

// Dibuja el borde: linea mientras hay 1-2 puntos, poligono desde 3.
function dibujarBorde () {
  if (!map) return
  if (capaBorde) { map.removeLayer(capaBorde); capaBorde = null }
  if (!puntos.value.length) return
  capaBorde = L.featureGroup().addTo(map)
  if (puntos.value.length >= 3) {
    areaParcela(puntos.value).addTo(capaBorde)
  } else {
    lineaBorde(puntos.value).addTo(capaBorde)
  }
  // Cada esquina marcada se ve como un puntito, para saber donde se hizo clic
  puntos.value.forEach(p => L.circleMarker(p, { radius: 5, weight: 2, color: '#3e2723', fillColor: COLOR_BORDE, fillOpacity: 1, interactive: false }).addTo(capaBorde))
}

function avisarBorde () {
  emit('update:poligono', puntos.value.length >= 3 ? puntos.value.map(p => [Number(p[0].toFixed(6)), Number(p[1].toFixed(6))]) : null)
  // La ubicacion de la parcela pasa a ser el centro del borde dibujado,
  // asi el punto y el area siempre coinciden
  if (puntos.value.length >= 3) {
    const c = centro(puntos.value)
    ubicarMarcador(c.lat, c.lng)
  }
}

function deshacerPunto () {
  puntos.value = puntos.value.slice(0, -1)
  dibujarBorde()
  avisarBorde()
}

function borrarBorde () {
  puntos.value = []
  dibujarBorde()
  avisarBorde()
}

function alEstarListo (mapa) {
  map = mapa
  const coords = parseCoords(props.modelValue)
  if (coords) ponerPin(coords.lat, coords.lng)
  if (puntos.value.length >= 3) {
    dibujarBorde()
    map.fitBounds(capaBorde.getBounds(), { padding: [20, 20], maxZoom: 18 })
  }

  map.on('click', (e) => {
    if (modo.value === 'borde') {
      puntos.value = [...puntos.value, [e.latlng.lat, e.latlng.lng]]
      dibujarBorde()
      avisarBorde()
    } else {
      ubicarMarcador(e.latlng.lat, e.latlng.lng)
    }
  })

  // el mapa a veces nace con tamaño incorrecto dentro de un q-dialog: se
  // refuerza con un par de redibujados forzados al toque.
  setTimeout(() => map && map.invalidateSize(), 200)
  setTimeout(() => map && map.invalidateSize(), 500)
}

watch(() => props.modelValue, (nuevo) => {
  const coords = parseCoords(nuevo)
  if (!coords || !map) return
  ponerPin(coords.lat, coords.lng)
  // Si la ubicacion se escribio a mano (o con "mi ubicacion") y queda fuera
  // de lo que se ve, el mapa se mueve hasta alli para poder dibujar el borde
  if (!map.getBounds().contains([coords.lat, coords.lng])) {
    map.setView([coords.lat, coords.lng], Math.max(map.getZoom(), 16))
  }
})

onBeforeUnmount(() => {
  map = null
  marker = null
})
</script>

<style scoped>
.modo-toggle {
  border: 1px solid rgba(139, 69, 19, 0.35);
  border-radius: 12px;
}
</style>
