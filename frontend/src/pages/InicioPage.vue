<template>
  <!-- Inicio público (como en AutoMaster): solo la bienvenida. Para ver el
       café hay que crear la cuenta (gratis) o ingresar; lo demás ya no se
       muestra aquí para no confundir. El QR del saco sigue abriendo su
       propia página (/trazabilidad/:codigo). -->
  <div class="inicio">
    <AnimatedCafeBackground />

    <header class="barra">
      <router-link to="/" class="barra__marca" aria-label="CaféTrace Bolivia, inicio">
        <img :src="logoBadge" alt="" class="barra__logo" />
        <span>CaféTrace <span class="gt-xs">Bolivia</span></span>
      </router-link>
      <q-space />
      <SelectorIdioma oscuro />
    </header>

    <main class="bienvenida">
      <img :src="logoCafeAndino" alt="Café Andino" class="bienvenida__logo" />
      <h1 class="bienvenida__titulo">{{ t.titulo1 }}<br>{{ t.titulo2 }}</h1>
      <p class="bienvenida__bajada">{{ t.bajada }}</p>

      <div class="bienvenida__botones">
        <template v-if="auth.isAuthenticated && auth.rol">
          <q-btn unelevated no-caps class="boton-oro boton-grande" icon-right="arrow_forward" :label="t.entrarCuenta" :to="`/${auth.rol}`" />
        </template>
        <template v-else>
          <q-btn unelevated no-caps class="boton-oro boton-grande" icon="person_add" :label="t.crearCuenta" to="/registro" />
          <q-btn outline no-caps class="boton-borde boton-grande" icon="login" :label="t.ingresar" to="/login" />
        </template>
      </div>

      <ul class="bienvenida__sellos" :aria-label="t.queVeras">
        <li><q-icon name="verified" size="20px" /> {{ t.sello1 }}</li>
        <li><q-icon name="place" size="20px" /> {{ t.sello2 }}</li>
        <li><q-icon name="star" size="20px" /> {{ t.sello3 }}</li>
      </ul>

      <div class="bienvenida__enlaces">
        <button type="button" class="enlace" :aria-expanded="verCodigo" @click="abrirCodigo">
          <q-icon name="qr_code_2" size="16px" /> {{ t.tienesCodigo }}
        </button>
        <span class="separador" aria-hidden="true">·</span>
        <router-link :to="{ path: '/registro', query: { tipo: 'trabajo' } }" class="enlace">
          <q-icon name="work_outline" size="16px" /> {{ t.trabajar }}
        </router-link>
      </div>

      <!-- Consultar un lote por su código (el del saco) -->
      <q-slide-transition>
        <q-form v-show="verCodigo" class="codigo" @submit.prevent="consultar">
          <q-input
            ref="campoCodigo"
            v-model="codigo"
            dense
            outlined
            dark
            color="amber-4"
            placeholder="Ej. LOTE-20260914-ABCD"
            class="codigo__input"
            :aria-label="t.codigoAria"
            :error="!!errorCodigo"
            :error-message="errorCodigo"
            @update:model-value="errorCodigo = ''"
          />
          <q-btn type="submit" unelevated no-caps class="boton-oro" icon="search" :label="t.verLote" />
        </q-form>
      </q-slide-transition>
    </main>

    <footer class="pie">{{ t.pie }}</footer>
  </div>
</template>

<script setup>
import { ref, nextTick } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import AnimatedCafeBackground from '@/components/AnimatedCafeBackground.vue'
import SelectorIdioma from '@/components/SelectorIdioma.vue'
import { useTextos } from '@/utils/idioma'
import logoCafeAndino from '@/assets/logo-cafe-andino.png'
import logoBadge from '@/assets/logo-cafe-andino-badge.png'

const router = useRouter()
const auth = useAuthStore()

const codigo = ref('')
const errorCodigo = ref('')
const verCodigo = ref(false)
const campoCodigo = ref(null)

const t = useTextos({
  es: {
    titulo1: 'Café boliviano verificado,',
    titulo2: 'de la parcela a tu taza',
    bajada: 'Mira la calidad de cada lote y la parcela de donde viene. Crea tu cuenta gratis y entra a ver todo el café disponible.',
    crearCuenta: 'Crear cuenta gratis',
    ingresar: 'Ingresar',
    entrarCuenta: 'Entrar a mi cuenta',
    queVeras: 'Lo que vas a ver',
    sello1: 'Lotes verificados',
    sello2: 'La parcela en el mapa',
    sello3: 'Puntaje de calidad',
    tienesCodigo: '¿Tienes el código de un saco?',
    trabajar: '¿Quieres trabajar con nosotros?',
    codigoAria: 'Código del lote',
    verLote: 'Ver lote',
    escribeCodigo: 'Escribe el código del lote.',
    pie: 'CaféTrace Bolivia · Trazabilidad del café boliviano'
  },
  en: {
    titulo1: 'Verified Bolivian coffee,',
    titulo2: 'from the farm to your cup',
    bajada: 'See the quality of each lot and the farm it comes from. Create your free account and see all the available coffee.',
    crearCuenta: 'Create free account',
    ingresar: 'Sign in',
    entrarCuenta: 'Go to my account',
    queVeras: 'What you will see',
    sello1: 'Verified lots',
    sello2: 'The farm on the map',
    sello3: 'Quality score',
    tienesCodigo: 'Do you have a bag code?',
    trabajar: 'Want to work with us?',
    codigoAria: 'Lot code',
    verLote: 'See lot',
    escribeCodigo: 'Type the lot code.',
    pie: 'CaféTrace Bolivia · Bolivian coffee traceability'
  }
})

function abrirCodigo () {
  verCodigo.value = !verCodigo.value
  if (verCodigo.value) nextTick(() => setTimeout(() => campoCodigo.value?.focus(), 250))
}

function consultar () {
  const c = codigo.value.trim().toUpperCase()
  if (!c) {
    errorCodigo.value = t.value.escribeCodigo
    return
  }
  router.push(`/trazabilidad/${encodeURIComponent(c)}`)
}
</script>

<style scoped>
.inicio {
  position: relative;
  overflow: hidden;
  min-height: 100vh;
  min-height: 100dvh;
  display: flex;
  flex-direction: column;
  font-family: 'Poppins', sans-serif;
  background: radial-gradient(ellipse at 50% 0%, #241812 0%, #140d09 45%, #050302 100%);
  color: #fff6e8;
}

/* ---------- Barra ---------- */
.barra {
  position: relative;
  z-index: 2;
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px clamp(14px, 4vw, 40px);
}
.barra__marca {
  display: flex;
  align-items: center;
  gap: 10px;
  color: #f3dfa0;
  font-weight: 700;
  font-size: 1.05rem;
  text-decoration: none;
}
.barra__logo {
  width: 34px;
  height: 34px;
  border-radius: 50%;
}

/* ---------- Bienvenida ---------- */
.bienvenida {
  position: relative;
  z-index: 1;
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  text-align: center;
  padding: 12px 20px 32px;
  max-width: 900px;
  margin: 0 auto;
  animation: entra .8s cubic-bezier(.2, .8, .2, 1) both;
}
@keyframes entra {
  from { opacity: 0; transform: translateY(18px); }
}
.bienvenida__logo {
  width: 180px;
  max-width: 48%;
  filter: brightness(1.1) contrast(1.1) saturate(1.15) drop-shadow(0 0 18px rgba(255, 200, 120, 0.35));
  margin-bottom: 14px;
}
.bienvenida__titulo {
  font-size: clamp(1.8rem, 4.6vw, 3rem);
  line-height: 1.15;
  font-weight: 700;
  margin: 0 0 14px;
  background: linear-gradient(135deg, #fff6e8 20%, #d4a62f 85%);
  -webkit-background-clip: text;
  background-clip: text;
  -webkit-text-fill-color: transparent;
}
.bienvenida__bajada {
  color: #c9b79a;
  font-size: clamp(.98rem, 1.6vw, 1.1rem);
  line-height: 1.6;
  max-width: 560px;
  margin: 0 0 26px;
}
.bienvenida__botones {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 12px;
}

.boton-oro {
  background: linear-gradient(135deg, #d4a62f, #6a5318);
  color: #1a1108;
  border-radius: 10px;
  font-weight: 600;
  box-shadow: 0 0 18px rgba(212, 166, 47, 0.3);
  transition: transform .18s ease, box-shadow .18s ease;
}
.boton-oro:hover {
  transform: translateY(-2px);
  box-shadow: 0 4px 24px rgba(212, 166, 47, 0.5);
}
.boton-borde {
  color: #f3dfa0;
  border-radius: 10px;
  transition: transform .18s ease, background .18s ease;
}
.boton-borde:hover {
  transform: translateY(-2px);
  background: rgba(212, 166, 47, 0.1);
}
.boton-grande {
  height: 50px;
  min-width: 200px;
  padding: 0 22px;
  font-size: 1rem;
}

.bienvenida__sellos {
  list-style: none;
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 10px;
  margin: 30px 0 0;
  padding: 0;
}
.bienvenida__sellos li {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 8px 14px;
  border-radius: 999px;
  background: rgba(212, 166, 47, 0.08);
  border: 1px solid rgba(212, 166, 47, 0.28);
  color: #e8d9bf;
  font-size: .88rem;
}
.bienvenida__sellos .q-icon {
  color: #d4a62f;
}

.bienvenida__enlaces {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  align-items: center;
  gap: 6px 10px;
  margin-top: 26px;
  font-size: .88rem;
}
.separador {
  color: #6f5d47;
}
.enlace {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 0;
  border: 0;
  background: none;
  color: #d9bf85;
  font-family: inherit;
  font-size: inherit;
  text-decoration: none;
  cursor: pointer;
}
.enlace:hover,
.enlace:focus-visible {
  color: #f3dfa0;
  text-decoration: underline;
  outline: none;
}

.codigo {
  display: flex;
  gap: 10px;
  align-items: flex-start;
  width: 100%;
  max-width: 460px;
  margin-top: 14px;
}
.codigo__input {
  flex: 1;
}
/* Que el ejemplo se vea apagado y no parezca un código ya escrito */
.codigo__input :deep(input::placeholder) {
  color: rgba(255, 255, 255, 0.38);
  opacity: 1;
}
.codigo .boton-oro {
  height: 40px;
}

/* ---------- Pie ---------- */
.pie {
  position: relative;
  z-index: 1;
  padding: 16px;
  color: #8a7458;
  font-size: .8rem;
  text-align: center;
}

@media (max-width: 599px) {
  .boton-grande {
    width: 100%;
  }
  .bienvenida__botones {
    width: 100%;
    max-width: 340px;
    flex-direction: column;
  }
  .codigo {
    flex-direction: column;
    align-items: stretch;
  }
}

@media (prefers-reduced-motion: reduce) {
  .bienvenida { animation: none; }
  .boton-oro:hover,
  .boton-borde:hover { transform: none; }
}
</style>
