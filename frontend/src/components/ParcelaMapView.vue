<template>
  <div v-if="coords" class="map-view-wrap" :class="{ 'map-view-wrap--fill': fill }">
    <div class="map-view-col">
      <!-- El mismo mapa de todo el sistema (diseño de AutoMaster): tipo de mapa,
           "mi ubicación" en tiempo real y el pin de la parcela -->
      <div ref="mapEl" class="map-view-el">
        <MapaCafe :height="altura + 'px'" :centro="[coords.lat, coords.lng]" :zoom="15" :idioma="idioma" :texto-volver="idioma === 'en' ? 'Back to the farm' : 'Volver a la parcela'" @listo="alEstarListo" @volver="volver" />
      </div>
      <div v-if="leyenda" class="map-view-leyenda">
        <span class="muestra" :class="tieneBorde ? 'muestra--borde' : 'muestra--aprox'"></span>
        {{ leyenda }}
      </div>
      <div v-if="perdidaBosque" class="map-view-leyenda">
        <span class="muestra-bosque muestra-bosque--reciente"></span> Bosque perdido desde 2021
        <span class="muestra-bosque q-ml-sm"></span> 2001 a 2020
      </div>
    </div>
  </div>
</template>

<script setup>
import { onBeforeUnmount, ref, computed, watch } from 'vue'
import L from 'leaflet'
import MapaCafe from '@/components/mapa/MapaCafe.vue'
import { bordeValido, areaHectareas, centro, formatoHa } from '@/utils/geo'
import { areaParcela, areaAproximada, iconoPin, escapar, capaPerdidaBosque } from '@/utils/capasMapa'

const props = defineProps({
  ubicacion: { type: String, default: '' },
  etiqueta: { type: String, default: '' },
  height: { type: Number, default: 240 },
  fill: { type: Boolean, default: false }, // ocupar todo el ancho de su columna, en vez de un recuadro centrado chico
  poligono: { type: Array, default: null }, // borde dibujado de la parcela: [[lat, lng], ...]
  hectareas: { type: [Number, String], default: null }, // tamaño registrado, para el area aproximada si no hay borde
  idioma: { type: String, default: 'es' }, // la pagina publica del QR puede estar en ingles
  perdidaBosque: { type: Boolean, default: false } // capa de Global Forest Watch (revision de deforestacion)
})

let capaBosque = null
function ponerCapaBosque () {
  if (!map) return
  if (props.perdidaBosque && !capaBosque) capaBosque = capaPerdidaBosque().addTo(map)
  else if (!props.perdidaBosque && capaBosque) {
    capaBosque.remove()
    capaBosque = null
  }
}
watch(() => props.perdidaBosque, ponerCapaBosque)

const mapEl = ref(null)
let map = null
let resizeObserver = null

// Los controles del mapa (tipo de mapa, mi ubicación) necesitan algo de alto
const altura = computed(() => Math.max(props.height, 240))

const tieneBorde = computed(() => bordeValido(props.poligono))

const coords = computed(() => {
  if (props.ubicacion) {
    const partes = props.ubicacion.split(',').map(p => parseFloat(p.trim()))
    if (partes.length === 2 && !Number.isNaN(partes[0]) && !Number.isNaN(partes[1])) {
      return { lat: partes[0], lng: partes[1] }
    }
  }
  return tieneBorde.value ? centro(props.poligono) : null
})

const hectareasRegistradas = computed(() => {
  const ha = Number(props.hectareas)
  return Number.isFinite(ha) && ha > 0 ? ha : null
})

const leyenda = computed(() => {
  const en = props.idioma === 'en'
  if (tieneBorde.value) return en ? `Farm area outlined on the map (${formatoHa(areaHectareas(props.poligono))} ha)` : `Área de la parcela marcada en el mapa (${formatoHa(areaHectareas(props.poligono))} ha)`
  if (hectareasRegistradas.value) return en ? `Approximate area from the registered size (${formatoHa(hectareasRegistradas.value)} ha)` : `Área aproximada según el tamaño registrado (${formatoHa(hectareasRegistradas.value)} ha)`
  return ''
})

function alEstarListo (mapa) {
  map = mapa
  ponerCapaBosque()

  L.marker([coords.value.lat, coords.value.lng], { icon: iconoPin, title: props.etiqueta || 'Parcela' })
    .addTo(map)
    .bindPopup(`<b>${escapar(props.etiqueta || 'Parcela')}</b><br>${escapar(props.ubicacion || '')}`)

  // Area de la parcela: el borde dibujado por el productor (linea continua)
  // o, si no lo dibujo, un circulo aproximado con las hectareas registradas
  // (linea punteada), para que se entienda el tamaño real del terreno.
  let zona = null
  if (tieneBorde.value) {
    zona = areaParcela(props.poligono)
  } else if (hectareasRegistradas.value) {
    const radio = Math.sqrt(hectareasRegistradas.value * 10000 / Math.PI)
    zona = areaAproximada([coords.value.lat, coords.value.lng], radio)
  }
  if (zona) {
    zona.addTo(map).bindTooltip(leyenda.value, { sticky: true })
    limitesZona = zona.getBounds()
    encuadrar()
  }

  // El bug clasico de Leaflet dentro de un panel con transicion (q-expansion-item):
  // el mapa nace midiendo su contenedor ANTES de que termine de abrirse, y se
  // queda pegado en una esquina. Se observa el tamaño real del contenedor y se
  // corrige el encuadre cada vez que cambia.
  resizeObserver = new ResizeObserver(redibujar)
  resizeObserver.observe(mapEl.value)
  // Desde que la persona toca, arrastra o acerca el mapa, ya no se re-encuadra solo
  for (const ev of ['mousedown', 'touchstart', 'wheel']) mapEl.value.addEventListener(ev, marcarInteraccion, { passive: true })
  setTimeout(redibujar, 300)
  setTimeout(redibujar, 800)
}

// Encuadra el area de la parcela. Si el mapa se creo dentro de un panel que
// todavia se estaba abriendo (tamaño 0), el primer encuadre sale mal; por eso
// se repite cada vez que el contenedor cambia de tamaño, hasta que el usuario
// mueve o acerca el mapa por su cuenta.
let limitesZona = null
let usuarioMovio = false
function encuadrar () {
  if (map && limitesZona && !usuarioMovio && mapEl.value?.clientWidth > 0) {
    map.fitBounds(limitesZona, { padding: [24, 24], maxZoom: 18, animate: false })
  }
}
function redibujar () {
  if (!map) return
  map.invalidateSize()
  encuadrar()
}
function marcarInteraccion () { usuarioMovio = true }
// boton "Volver a la parcela": la vuelve a encuadrar aunque la persona haya movido el mapa
function volver () {
  if (!map) return
  if (limitesZona) map.fitBounds(limitesZona, { padding: [24, 24], maxZoom: 18 })
  else if (coords.value) map.setView([coords.value.lat, coords.value.lng], 17)
}

onBeforeUnmount(() => {
  if (resizeObserver) resizeObserver.disconnect()
  map = null
})
</script>

<style scoped>
.map-view-wrap {
  padding: 0 16px 16px;
  display: flex;
  justify-content: center;
}
.map-view-wrap--fill {
  padding: 0;
  justify-content: stretch;
}
.map-view-el {
  width: 100%;
  max-width: 420px;
}
.map-view-wrap--fill .map-view-el {
  max-width: none;
}
.map-view-col {
  width: 100%;
  display: flex;
  flex-direction: column;
  align-items: center;
}
.map-view-wrap--fill .map-view-col {
  align-items: stretch;
}
.map-view-leyenda {
  margin-top: 6px;
  font-size: 12px;
  color: #6d4c41;
  display: flex;
  align-items: center;
  gap: 6px;
}
html[data-tema='oscuro'] .map-view-leyenda {
  color: #cabfae;
}
.muestra {
  display: inline-block;
  width: 18px;
  height: 10px;
  /* igual que el borde del mapa: dorado con contorno oscuro */
  background: rgba(255, 213, 79, 0.35);
  border: 2px solid #ffd54f;
  box-shadow: 0 0 0 1px #3e2723;
  border-radius: 2px;
}
.muestra--aprox {
  border-style: dashed;
}
.muestra-bosque {
  display: inline-block;
  width: 12px;
  height: 12px;
  border-radius: 2px;
  background: rgb(255 152 0 / 0.6);
}
.muestra-bosque--reciente {
  background: rgb(229 23 64 / 0.92);
}
</style>
