<template>
  <!-- El corazón: guarda el café en "Guardados" (o lo quita) -->
  <button
    type="button"
    class="corazon"
    :class="{ 'corazon--si': guardado }"
    :aria-pressed="guardado ? 'true' : 'false'"
    :aria-label="guardado ? t.quitar : t.guardar"
    :disabled="ocupado"
    @click.stop.prevent="alternar"
  >
    <q-icon :name="guardado ? 'favorite' : 'favorite_border'" size="20px" />
    <q-tooltip>{{ guardado ? t.quitar : t.guardar }}</q-tooltip>
  </button>
</template>

<script>
// Un solo aviso a la vez entre todos los corazones, y arriba: abajo taparía el
// menú del celular y la barra de "Comparar"
let cerrarAviso = null
</script>

<script setup>
import { ref, computed } from 'vue'
import { useQuasar } from 'quasar'
import { useRoute, useRouter } from 'vue-router'
import { useCompradorStore } from '@/stores/comprador'
import { useTextos } from '@/utils/idioma'

const props = defineProps({
  // La tarjeta de GET /catalogo (alcanza con { codigo })
  lote: { type: Object, required: true }
})

const $q = useQuasar()
const route = useRoute()
const router = useRouter()
const comprador = useCompradorStore()

const t = useTextos({
  es: {
    guardar: 'Guardar este café',
    quitar: 'Quitar de guardados',
    guardado: 'Guardado',
    quitado: 'Quitado de tus guardados',
    ver: 'Ver guardados',
    deshacer: 'Deshacer',
    error: 'No se pudo guardar. Revisa tu conexión.'
  },
  en: {
    guardar: 'Save this coffee',
    quitar: 'Remove from saved',
    guardado: 'Saved',
    quitado: 'Removed from your saved coffees',
    ver: 'See saved',
    deshacer: 'Undo',
    error: 'It could not be saved. Check your connection.'
  }
})

const guardado = computed(() => comprador.codigosGuardados.has(props.lote.codigo))
const ocupado = ref(false)

function avisar (opciones) {
  cerrarAviso?.()
  cerrarAviso = $q.notify({ color: 'brown-9', position: 'top', group: false, ...opciones })
}

const fallo = err => $q.notify({ type: 'warning', message: err.response?.data?.message || t.value.error })

async function alternar () {
  const lote = props.lote
  // Solo si vino la tarjeta entera se puede mostrar antes de que conteste el servidor
  const tarjeta = lote.origen ? lote : null
  ocupado.value = true
  try {
    if (guardado.value) {
      await comprador.quitarGuardado(lote.codigo)
      avisar({
        icon: 'heart_broken',
        message: t.value.quitado,
        timeout: 4000,
        actions: [{ label: t.value.deshacer, color: 'amber-4', noCaps: true, handler: () => comprador.guardar(lote.codigo, tarjeta).catch(fallo) }]
      })
    } else {
      await comprador.guardar(lote.codigo, tarjeta)
      avisar({
        icon: 'favorite',
        message: t.value.guardado,
        timeout: 2500,
        actions: route.path === '/comprador/guardados' ? [] : [{ label: t.value.ver, color: 'amber-4', noCaps: true, handler: () => router.push('/comprador/guardados') }]
      })
    }
  } catch (err) {
    fallo(err)
  } finally {
    ocupado.value = false
  }
}
</script>

<style scoped>
.corazon {
  flex: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 36px;
  height: 36px;
  padding: 0;
  border: 1px solid rgb(90 58 18 / 0.25);
  border-radius: 50%;
  background: #fff6e8;
  color: #5a3a12;
  cursor: pointer;
  transition: transform .15s ease, color .15s ease;
}
.corazon:hover {
  transform: scale(1.1);
}
.corazon:focus-visible {
  outline: 3px solid #d4a62f;
  outline-offset: 2px;
}
.corazon--si {
  color: #c62828;
}
@media (prefers-reduced-motion: reduce) {
  .corazon { transition: none; }
  .corazon:hover { transform: none; }
}
</style>
