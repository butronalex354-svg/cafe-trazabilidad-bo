<template>
  <!-- Una dirección que no existe (mal escrita o de un enlace viejo) -->
  <div class="no-existe">
    <div>
      <q-icon name="local_cafe" size="44px" class="no-existe__icono" />
      <div class="no-existe__numero">404</div>
      <h1 class="no-existe__titulo">{{ t.titulo }}</h1>
      <p class="no-existe__texto">{{ t.texto }}</p>
      <q-btn unelevated no-caps icon="home" :label="t.volver" to="/" class="no-existe__boton" />
    </div>
  </div>
</template>

<script setup>
import { useTextos } from '@/utils/idioma'

const t = useTextos({
  es: {
    titulo: 'Esta página no existe',
    texto: 'Puede que el enlace esté mal escrito o que ya no se use.',
    volver: 'Ir al inicio'
  },
  en: {
    titulo: 'This page does not exist',
    texto: 'The link may be misspelled or no longer in use.',
    volver: 'Go to home'
  }
})
</script>

<style scoped>
.no-existe {
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 24px 16px;
  text-align: center;
  background: radial-gradient(ellipse at 50% 0%, #241812 0%, #140d09 45%, #050302 100%);
  font-family: 'Poppins', sans-serif;
}

.no-existe__icono {
  color: #d4a62f;
}

.no-existe__numero {
  font-size: clamp(84px, 26vw, 180px);
  line-height: 1.1;
  font-weight: 700;
  color: #f3dfa0;
}

.no-existe__titulo {
  margin: 0;
  font-size: 1.4rem;
  line-height: 1.3;
  font-weight: 600;
  color: #fff6e8;
}

.no-existe__texto {
  margin: 8px 0 24px;
  color: #c9b79a;
}

.no-existe__boton {
  background: linear-gradient(135deg, #d4a62f, #6a5318);
  color: #1a1108;
  font-weight: 700;
  border-radius: 10px;
}
</style>
