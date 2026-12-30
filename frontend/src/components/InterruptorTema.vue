<template>
  <!-- Modo claro u oscuro, siempre a mano en la barra de arriba (como en
       AutoMaster): el sol y la luna, con la perilla sobre el que está puesto. -->
  <button
    type="button"
    class="tema"
    :class="{ 'tema--oscuro': oscuro }"
    role="switch"
    :aria-checked="oscuro ? 'true' : 'false'"
    :aria-label="ingles ? 'Dark mode' : 'Modo oscuro'"
    @click="emit('update:modelValue', oscuro ? 'claro' : 'oscuro')"
  >
    <span class="tema__perilla" aria-hidden="true" />
    <q-icon name="o_light_mode" size="17px" class="tema__icono" :class="{ 'tema__icono--puesto': !oscuro }" />
    <q-icon name="o_dark_mode" size="17px" class="tema__icono" :class="{ 'tema__icono--puesto': oscuro }" />
    <q-tooltip>{{ texto }}</q-tooltip>
  </button>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
  // 'claro' u 'oscuro'
  modelValue: { type: String, default: 'claro' },
  // El comprador puede tener el panel en inglés
  ingles: { type: Boolean, default: false }
})
const emit = defineEmits(['update:modelValue'])

const oscuro = computed(() => props.modelValue === 'oscuro')
const texto = computed(() => {
  if (props.ingles) return oscuro.value ? 'Switch to light mode' : 'Switch to dark mode'
  return oscuro.value ? 'Pasar a modo claro' : 'Pasar a modo oscuro'
})
</script>

<style scoped>
.tema {
  position: relative;
  flex: none;
  display: grid;
  grid-template-columns: 1fr 1fr;
  align-items: center;
  width: 68px;
  height: 36px;
  padding: 3px;
  border: 1px solid rgb(255 246 232 / 0.28);
  border-radius: 999px;
  background: rgb(255 246 232 / 0.08);
  cursor: pointer;
  transition: border-color .15s ease;
  -webkit-tap-highlight-color: transparent;
}
@media (hover: hover) and (pointer: fine) {
  .tema:hover { border-color: rgb(224 178 74 / 0.7); }
}
.tema:focus-visible {
  outline: 2px solid #f0c65a;
  outline-offset: 2px;
}
.tema__perilla {
  position: absolute;
  top: 3px;
  left: 3px;
  width: 30px;
  height: 28px;
  border-radius: 999px;
  background: linear-gradient(135deg, #f0c65a, #d4a62f);
  box-shadow: 0 2px 8px rgb(0 0 0 / 0.35);
  transition: transform .26s cubic-bezier(.22, 1, .36, 1);
}
.tema--oscuro .tema__perilla {
  transform: translateX(32px);
}
.tema__icono {
  position: relative;
  justify-self: center;
  color: rgb(255 246 232 / 0.65);
  transition: color .2s ease;
}
.tema__icono--puesto {
  color: #2a1a0c;
}
@media (prefers-reduced-motion: reduce) {
  .tema__perilla { transition: none; }
}
</style>
