<template>
  <div ref="raiz" class="fotos">
    <button
      v-for="(f, i) in fotos" :key="f.id" type="button" class="foto"
      :aria-label="fallo[f.id] ? t.reintentar : `${t.ver(i + 1)}: ${quien(f)}, ${cuando(f)}`"
      @click="fallo[f.id] ? pedir(f) : abrir(i)"
    >
      <img v-if="urls[f.id]" :src="urls[f.id]" alt="" />
      <q-icon v-else-if="fallo[f.id]" name="refresh" size="26px" />
      <q-spinner v-else size="22px" />
      <span class="foto__quien">{{ quien(f) }}</span>
    </button>

    <q-dialog v-model="viendo" maximized transition-show="fade" transition-hide="fade">
      <div v-if="actual" class="visor" tabindex="-1" @keydown.left="mover(-1)" @keydown.right="mover(1)">
        <div class="visor__barra">
          <div class="col">
            <div class="text-subtitle2">{{ quien(actual) }}</div>
            <div class="text-caption visor__cuando">{{ cuando(actual) }}</div>
          </div>
          <q-btn v-if="borrables.includes(actual.subida_por)" flat round icon="delete" color="white" :aria-label="t.borrar" :loading="borrando" @click="borrar" />
          <q-btn v-close-popup flat round icon="close" color="white" :aria-label="t.cerrar" />
        </div>
        <div class="visor__foto">
          <img v-if="urls[actual.id]" :src="urls[actual.id]" :alt="`${quien(actual)}, ${cuando(actual)}`" />
          <q-spinner v-else size="40px" color="white" />
        </div>
        <div v-if="fotos.length > 1" class="visor__barra visor__barra--abajo">
          <q-btn flat round icon="chevron_left" color="white" :aria-label="t.anterior" @click="mover(-1)" />
          <span class="text-caption">{{ indice + 1 }} / {{ fotos.length }}</span>
          <q-btn flat round icon="chevron_right" color="white" :aria-label="t.siguiente" @click="mover(1)" />
        </div>
      </div>
    </q-dialog>
  </div>
</template>

<script setup>
// Las fotos de la entrega de un lote: en chico y, al tocarlas, en grande con
// quién la subió y cuándo. Son privadas: se piden con la sesión de la persona
// (no tienen un enlace que se pueda compartir) y recién cuando se ven en
// pantalla, para no gastar datos con las de los lotes cerrados.
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { api } from '@/boot/axios'
import { mensajeDeError } from '@/utils/descargas'

const props = defineProps({
  fotos: { type: Array, required: true }, // [{ id, subida_por, created_at }]
  ruta: { type: String, required: true }, // de dónde se piden: `${ruta}/${id}`
  yo: { type: String, default: '' }, // 'comprador' | 'cooperativa': las suyas dicen "Tú"
  borrables: { type: Array, default: () => [] }, // de quiénes puede borrar
  idioma: { type: String, default: 'es' }
})
const emit = defineEmits(['borrada'])

const TEXTOS = {
  es: {
    yo: 'Tú',
    quienes: { comprador: 'El comprador', cooperativa: 'La cooperativa', chofer: 'El chofer' },
    ver: n => `Ver la foto ${n}`,
    reintentar: 'No se pudo cargar la foto. Toca para intentar otra vez',
    cerrar: 'Cerrar',
    anterior: 'Foto anterior',
    siguiente: 'Foto siguiente',
    borrar: 'Eliminar la foto',
    borrarTexto: '¿Eliminar esta foto? No se puede recuperar.',
    cancelar: 'Cancelar',
    eliminar: 'Eliminar',
    error: 'No se pudo eliminar la foto.',
    locale: 'es-BO'
  },
  en: {
    yo: 'You',
    quienes: { comprador: 'The buyer', cooperativa: 'The cooperative', chofer: 'The driver' },
    ver: n => `See photo ${n}`,
    reintentar: 'The photo could not be loaded. Tap to try again',
    cerrar: 'Close',
    anterior: 'Previous photo',
    siguiente: 'Next photo',
    borrar: 'Delete the photo',
    borrarTexto: 'Delete this photo? It cannot be recovered.',
    cancelar: 'Cancel',
    eliminar: 'Delete',
    error: 'The photo could not be deleted.',
    locale: 'en-US'
  }
}
const t = computed(() => TEXTOS[props.idioma] || TEXTOS.es)
const quien = f => f.subida_por === props.yo ? t.value.yo : (t.value.quienes[f.subida_por] || '')
// En hora de Bolivia, como el resto del sistema
const cuando = f => new Date(f.created_at).toLocaleString(t.value.locale, {
  timeZone: 'America/La_Paz', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit'
})

const $q = useQuasar()
const raiz = ref(null)
const urls = reactive({})
const fallo = reactive({})
const pidiendo = new Set()
let seVe = false
let cerrado = false
let vigia = null

async function pedir (f) {
  if (urls[f.id] || pidiendo.has(f.id)) return
  pidiendo.add(f.id)
  delete fallo[f.id]
  try {
    const { data } = await api.get(`${props.ruta}/${f.id}`, { responseType: 'blob' })
    if (!cerrado) urls[f.id] = URL.createObjectURL(data)
  } catch {
    fallo[f.id] = true
  } finally {
    pidiendo.delete(f.id)
  }
}
function cargar () {
  for (const id of Object.keys(urls)) {
    if (props.fotos.some(f => String(f.id) === id)) continue
    URL.revokeObjectURL(urls[id])
    delete urls[id]
  }
  if (seVe) props.fotos.forEach(pedir)
}
watch(() => props.fotos.map(f => f.id).join(), cargar)
onMounted(() => {
  vigia = new IntersectionObserver(vistos => {
    if (!vistos.some(v => v.isIntersecting)) return
    seVe = true
    vigia.disconnect()
    cargar()
  }, { rootMargin: '200px' })
  vigia.observe(raiz.value)
})
onBeforeUnmount(() => {
  cerrado = true
  vigia?.disconnect()
  Object.values(urls).forEach(u => URL.revokeObjectURL(u))
})

// ---------- En grande ----------
const viendo = ref(false)
const idActual = ref(null)
const indice = computed(() => props.fotos.findIndex(f => f.id === idActual.value))
const actual = computed(() => props.fotos[indice.value] || null)
function abrir (i) {
  idActual.value = props.fotos[i].id
  viendo.value = true
}
function mover (paso) {
  const n = props.fotos.length
  if (n > 1) idActual.value = props.fotos[(indice.value + paso + n) % n].id
}
// Si la borran desde otro lado mientras se está viendo
watch(actual, f => { if (!f) viendo.value = false })

const borrando = ref(false)
function borrar () {
  const { id } = actual.value
  $q.dialog({
    message: t.value.borrarTexto,
    cancel: { label: t.value.cancelar, flat: true, noCaps: true, color: 'grey-8' },
    ok: { label: t.value.eliminar, unelevated: true, noCaps: true, color: 'negative' }
  }).onOk(async () => {
    borrando.value = true
    try {
      const { data } = await api.delete(`${props.ruta}/${id}`)
      viendo.value = false
      $q.notify({ type: 'positive', message: data.message })
      emit('borrada', id)
    } catch (err) {
      $q.notify({ type: 'negative', message: await mensajeDeError(err, t.value.error) })
    } finally {
      borrando.value = false
    }
  })
}
</script>

<style scoped>
.fotos {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.foto {
  position: relative;
  display: grid;
  place-items: center;
  width: 104px;
  height: 104px;
  padding: 0;
  overflow: hidden;
  border: 1px solid rgba(184, 132, 42, 0.5);
  border-radius: 12px;
  background: rgba(138, 90, 30, 0.12);
  color: #6d4c41;
  font: inherit;
  cursor: zoom-in;
}
.foto img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  transition: transform .2s ease;
}
.foto:hover img {
  transform: scale(1.05);
}
.foto:focus-visible {
  outline: 3px solid #b8842a;
  outline-offset: 2px;
}
.foto__quien {
  position: absolute;
  inset: auto 0 0 0;
  padding: 3px 6px;
  background: rgba(33, 21, 12, 0.72);
  color: #fff;
  font-size: 11px;
  line-height: 1.3;
}
html[data-tema="oscuro"] .foto {
  color: #f0dfc0;
}
.visor {
  display: flex;
  flex-direction: column;
  height: 100%;
  background: #120c08;
  color: #fff;
  outline: none;
}
.visor__barra {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 10px 12px 10px 18px;
}
.visor__barra--abajo {
  justify-content: center;
  gap: 16px;
}
.visor__cuando {
  color: rgba(255, 255, 255, 0.75);
}
.visor__foto {
  flex: 1;
  min-height: 0;
  display: grid;
  place-items: center;
  padding: 0 8px;
}
.visor__foto img {
  max-width: 100%;
  max-height: 100%;
  object-fit: contain;
}
@media (prefers-reduced-motion: reduce) {
  .foto img {
    transition: none;
  }
}
</style>
