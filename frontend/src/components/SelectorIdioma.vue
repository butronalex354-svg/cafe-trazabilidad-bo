<template>
  <!-- ES / EN: cambia el idioma de las pantallas del comprador -->
  <div class="selector-idioma" :class="{ 'selector-idioma--oscuro': oscuro }" role="group" aria-label="Idioma / Language">
    <button
      v-for="i in ['es', 'en']"
      :key="i"
      type="button"
      class="selector-idioma__boton"
      :class="{ 'selector-idioma__boton--activo': idioma === i }"
      :aria-pressed="idioma === i"
      :title="i === 'es' ? 'Español' : 'English'"
      @click="cambiarIdioma(i)"
    >
      {{ i.toUpperCase() }}
    </button>
  </div>
</template>

<script setup>
import { idioma, cambiarIdioma } from '@/utils/idioma'

defineProps({
  // Sobre fondo oscuro (el inicio público); si no, sobre la barra del panel
  oscuro: { type: Boolean, default: false }
})
</script>

<style scoped>
.selector-idioma {
  display: inline-flex;
  border-radius: 999px;
  padding: 2px;
  background: rgba(0, 0, 0, 0.12);
  flex-shrink: 0;
}
.selector-idioma--oscuro {
  background: rgba(212, 166, 47, 0.12);
  border: 1px solid rgba(212, 166, 47, 0.3);
}
.selector-idioma__boton {
  border: 0;
  background: transparent;
  color: inherit;
  font: inherit;
  font-size: .78rem;
  font-weight: 700;
  letter-spacing: .4px;
  padding: 4px 9px;
  border-radius: 999px;
  cursor: pointer;
  opacity: .75;
  transition: background .18s ease, opacity .18s ease;
}
.selector-idioma__boton:hover {
  opacity: 1;
}
.selector-idioma__boton:focus-visible {
  outline: 2px solid currentColor;
  outline-offset: 1px;
}
.selector-idioma__boton--activo {
  background: rgba(255, 255, 255, 0.92);
  color: #3e2a1a;
  opacity: 1;
}
.selector-idioma--oscuro .selector-idioma__boton {
  color: #f3dfa0;
}
.selector-idioma--oscuro .selector-idioma__boton--activo {
  background: linear-gradient(135deg, #d4a62f, #6a5318);
  color: #1a1108;
}
</style>
