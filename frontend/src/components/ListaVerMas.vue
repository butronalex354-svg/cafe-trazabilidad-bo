<template>
  <!-- Muestra los primeros elementos de una lista larga y un boton "Ver más (N)"
       para abrir el resto, en vez de obligar a bajar y bajar. -->
  <div>
    <slot :items="visibles" />
    <q-btn
      v-if="items.length > limite"
      flat dense no-caps size="sm" color="brown-8"
      class="q-mt-xs"
      :icon="abierto ? 'expand_less' : 'expand_more'"
      :label="abierto ? textoMenos : `${textoMas} (${items.length - limite})`"
      @click="abierto = !abierto"
    />
  </div>
</template>

<script setup>
import { computed, ref } from 'vue'

const props = defineProps({
  items: { type: Array, default: () => [] },
  limite: { type: Number, default: 3 },
  textoMas: { type: String, default: 'Ver más' },
  textoMenos: { type: String, default: 'Ver menos' }
})

const abierto = ref(false)
const visibles = computed(() => (abierto.value ? props.items : props.items.slice(0, props.limite)))
</script>
