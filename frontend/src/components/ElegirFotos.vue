<template>
  <div>
    <div v-if="vistas.length" class="elegidas">
      <div v-for="(v, i) in vistas" :key="v.url" class="elegida">
        <img :src="v.url" :alt="t.foto(i + 1)" />
        <button type="button" class="elegida__quitar" :aria-label="t.quitar(i + 1)" :disabled="ocupado" @click="quitar(i)">
          <q-icon name="close" size="18px" />
        </button>
      </div>
    </div>
    <div v-if="quedan > 0" class="botones">
      <q-btn
        v-if="esCelular" outline no-caps color="brown-8" icon="photo_camera" :label="t.tomar"
        :loading="preparando" :disable="ocupado" @click="camara.click()"
      />
      <q-btn
        outline no-caps color="brown-8" icon="add_photo_alternate" :label="esCelular ? t.galeria : t.elegir"
        :loading="preparando" :disable="ocupado" @click="galeria.click()"
      />
    </div>
    <div class="text-caption text-grey-7 q-mt-xs">{{ quedan > 0 ? t.hasta(quedan) : t.lleno }}</div>
    <div v-if="error" class="text-negative text-caption" role="alert">{{ error }}</div>
    <!-- La cámara va aparte: en varios Android la galería ya no la ofrece -->
    <input ref="camara" type="file" accept="image/*" capture="environment" class="hidden" @change="alElegir" />
    <input ref="galeria" type="file" accept="image/*" multiple class="hidden" @change="alElegir" />
  </div>
</template>

<script setup>
// Elegir fotos de la entrega: del celular (cámara o galería) o de la
// computadora, con su vista previa. Quedan ya achicadas en v-model; las sube
// quien usa este componente (utils/fotos.js, subirFotos).
import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import { useQuasar } from 'quasar'
import { MAX_FOTOS, achicarFoto } from '@/utils/fotos'

const props = defineProps({
  modelValue: { type: Array, default: () => [] },
  ya: { type: Number, default: 0 }, // cuántas subió antes esta persona
  ocupado: { type: Boolean, default: false },
  idioma: { type: String, default: 'es' }
})
const emit = defineEmits(['update:modelValue'])

const TEXTOS = {
  es: {
    tomar: 'Tomar foto',
    galeria: 'De la galería',
    elegir: 'Elegir fotos',
    hasta: n => n === 1 ? 'Puedes agregar 1 foto más.' : `Puedes agregar hasta ${n} fotos.`,
    lleno: `Ya están las ${MAX_FOTOS} fotos: es el máximo.`,
    foto: n => `Foto ${n}`,
    quitar: n => `Quitar la foto ${n}`,
    noSirve: 'Ese archivo no es una foto que se pueda abrir. Prueba con otra (JPG o PNG).',
    sobran: n => `Solo entraban ${n}: las demás no se agregaron.`
  },
  en: {
    tomar: 'Take a photo',
    galeria: 'From the gallery',
    elegir: 'Choose photos',
    hasta: n => n === 1 ? 'You can add 1 more photo.' : `You can add up to ${n} photos.`,
    lleno: `The ${MAX_FOTOS} photos are in: that is the maximum.`,
    foto: n => `Photo ${n}`,
    quitar: n => `Remove photo ${n}`,
    noSirve: 'That file is not a photo we can open. Try another one (JPG or PNG).',
    sobran: n => `Only ${n} fitted: the rest were not added.`
  }
}
const t = computed(() => TEXTOS[props.idioma] || TEXTOS.es)

const $q = useQuasar()
const esCelular = $q.platform.is.mobile
const camara = ref(null)
const galeria = ref(null)
const preparando = ref(false)
const error = ref('')
const quedan = computed(() => Math.max(0, MAX_FOTOS - props.ya - props.modelValue.length))

// Una dirección por foto para la vista previa; se suelta la de las que ya no están
const vistas = shallowRef([])
watch(() => props.modelValue, fotos => {
  const antes = vistas.value
  vistas.value = fotos.map(foto => antes.find(v => v.foto === foto) || { foto, url: URL.createObjectURL(foto) })
  antes.filter(v => !fotos.includes(v.foto)).forEach(v => URL.revokeObjectURL(v.url))
}, { immediate: true })
onBeforeUnmount(() => vistas.value.forEach(v => URL.revokeObjectURL(v.url)))

async function alElegir (e) {
  const archivos = [...e.target.files]
  e.target.value = '' // para poder elegir otra vez la misma
  if (!archivos.length) return
  error.value = ''
  preparando.value = true
  const entran = quedan.value
  const listas = []
  for (const archivo of archivos.slice(0, entran)) {
    const foto = await achicarFoto(archivo)
    if (foto) listas.push(foto)
    else error.value = t.value.noSirve
  }
  if (!error.value && archivos.length > entran) error.value = t.value.sobran(entran)
  preparando.value = false
  if (listas.length) emit('update:modelValue', [...props.modelValue, ...listas])
}
function quitar (i) {
  error.value = ''
  emit('update:modelValue', props.modelValue.filter((_, n) => n !== i))
}
</script>

<style scoped>
.elegidas {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  margin-bottom: 10px;
}
.elegida {
  position: relative;
  width: 84px;
  height: 84px;
}
.elegida img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  border-radius: 12px;
  border: 1px solid rgba(184, 132, 42, 0.5);
}
.elegida__quitar {
  position: absolute;
  top: -8px;
  right: -8px;
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  padding: 0;
  border: 2px solid #fff;
  border-radius: 50%;
  background: #4e342e;
  color: #fff;
  cursor: pointer;
}
.elegida__quitar:focus-visible {
  outline: 2px solid #b8842a;
  outline-offset: 2px;
}
.botones {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
