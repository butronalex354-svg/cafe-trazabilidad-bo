<template>
  <q-page class="q-pa-md pagina-tema">
    <div class="text-h5 text-brown-9 text-weight-bold">{{ t.titulo }}</div>
    <div class="text-body2 text-grey-7 q-mb-md">{{ t.ayuda }}</div>

    <div v-if="comprador.cargandoGuardados && !comprador.guardados.length" class="row justify-center q-pa-xl">
      <q-spinner-dots size="40px" color="brown-7" />
    </div>

    <div v-else-if="error && !comprador.guardados.length" class="caja-tema rounded-borders q-pa-lg text-center">
      <q-icon name="cloud_off" size="36px" color="brown-6" />
      <div class="text-body2 text-grey-8 q-mt-sm">{{ t.errorRed }}</div>
      <q-btn flat no-caps color="brown-8" :label="t.reintentar" class="q-mt-sm" @click="cargar" />
    </div>

    <div v-else-if="!comprador.guardados.length" class="caja-tema rounded-borders q-pa-lg text-center">
      <q-icon name="favorite_border" size="40px" color="brown-6" />
      <div class="text-subtitle1 text-brown-9 q-mt-sm">{{ t.vacioTitulo }}</div>
      <div class="text-body2 text-grey-7">{{ t.vacioTexto }}</div>
      <q-btn unelevated no-caps color="brown-8" icon="local_cafe" :label="t.verCafe" class="q-mt-md" to="/comprador" />
    </div>

    <template v-else>
      <div class="guardados" :class="{ 'guardados--con-barra': elegidos.length }">
        <TarjetaCafe v-for="(l, i) in comprador.guardados" :key="l.codigo" :lote="l" :indice="i" @pedir="pedir">
          <q-checkbox
            v-if="comprador.guardados.length > 1"
            :model-value="elegidos.includes(l.codigo)"
            dense
            keep-color
            color="brown-8"
            :label="t.marcar"
            :disable="!elegidos.includes(l.codigo) && elegidos.length >= MAXIMO"
            class="q-mt-md text-brown-9"
            @update:model-value="v => elegir(l.codigo, v)"
          />
        </TarjetaCafe>
      </div>
    </template>

    <!-- Siempre a la vista mientras haya cafés marcados (arriba del menú del celular) -->
    <q-page-sticky v-if="elegidos.length" position="bottom" :offset="[0, 14]" class="sobre-todo">
      <div class="barra-comparar" role="status">
        <q-icon name="compare_arrows" size="22px" class="gt-xs" />
        <span class="barra-comparar__texto">{{ t.elegidos(elegidos.length) }}</span>
        <q-btn flat dense round icon="close" :aria-label="t.limpiar" @click="elegidos = []" />
        <q-btn unelevated no-caps color="amber-7" text-color="brown-10" :label="t.comparar" :disable="elegidos.length < 2" @click="dlgComparar = true" />
      </div>
    </q-page-sticky>

    <ComparadorCafe v-model="dlgComparar" :lotes="lotesElegidos" @pedir="pedir" />
    <DialogoPedido v-model="dlgPedido" :lote="loteElegido" />
  </q-page>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import TarjetaCafe from '@/components/TarjetaCafe.vue'
import ComparadorCafe from '@/components/ComparadorCafe.vue'
import DialogoPedido from '@/components/DialogoPedido.vue'
import { useCompradorStore } from '@/stores/comprador'
import { useTextos } from '@/utils/idioma'
import { alCambiarDatos } from '@/utils/enVivo'

// Más de tres no entran lado a lado en un celular
const MAXIMO = 3
const comprador = useCompradorStore()

const t = useTextos({
  es: {
    titulo: 'Guardados',
    ayuda: 'Los cafés que marcaste con el corazón. Elige dos o tres para compararlos lado a lado.',
    vacioTitulo: 'Todavía no guardaste ningún café',
    vacioTexto: 'Toca el corazón de un café que te guste y lo encuentras aquí.',
    verCafe: 'Ver café disponible',
    elegidos: n => n === 1 ? '1 café marcado: falta otro' : `${n} cafés marcados`,
    limpiar: 'Quitar marcas',
    comparar: 'Comparar',
    marcar: 'Comparar este café',
    errorRed: 'No se pudieron cargar tus guardados. Revisa tu conexión.',
    reintentar: 'Reintentar'
  },
  en: {
    titulo: 'Saved',
    ayuda: 'The coffees you marked with the heart. Pick two or three to compare them side by side.',
    vacioTitulo: "You haven't saved any coffee yet",
    vacioTexto: 'Tap the heart on a coffee you like and you will find it here.',
    verCafe: 'See available coffee',
    elegidos: n => n === 1 ? '1 coffee marked: one more to go' : `${n} coffees marked`,
    limpiar: 'Clear',
    comparar: 'Compare',
    marcar: 'Compare this coffee',
    errorRed: 'Your saved coffees could not be loaded. Check your connection.',
    reintentar: 'Try again'
  }
})

const elegidos = ref([])
const lotesElegidos = computed(() => elegidos.value.map(c => comprador.guardados.find(l => l.codigo === c)).filter(Boolean))
function elegir (codigo, si) {
  elegidos.value = si ? [...elegidos.value, codigo].slice(0, MAXIMO) : elegidos.value.filter(c => c !== codigo)
}
// Si quitó un café de guardados, tampoco se compara
watch(() => comprador.codigosGuardados, (codigos) => {
  if (elegidos.value.some(c => !codigos.has(c))) elegidos.value = elegidos.value.filter(c => codigos.has(c))
})

const dlgComparar = ref(false)
const dlgPedido = ref(false)
const loteElegido = ref(null)
function pedir (l) {
  loteElegido.value = l
  dlgPedido.value = true
}

const error = ref(false)
async function cargar () {
  error.value = false
  try {
    await comprador.cargarGuardados()
  } catch {
    error.value = true
  }
}
alCambiarDatos(() => comprador.cargarGuardados())
onMounted(cargar)
</script>

<style scoped>
.guardados {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(290px, 1fr));
  gap: 18px;
}
.guardados--con-barra {
  padding-bottom: 76px;
}
.sobre-todo {
  z-index: 5;
}
.barra-comparar {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 8px 10px 8px 16px;
  border: 1px solid rgb(212 166 47 / 0.6);
  border-radius: 999px;
  background: #2a1f18;
  color: #fff6e8;
  box-shadow: 0 10px 26px rgb(0 0 0 / 0.35);
}
.barra-comparar__texto {
  font-size: .92rem;
  line-height: 1.2;
}
</style>
