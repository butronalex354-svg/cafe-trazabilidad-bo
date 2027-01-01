<template>
  <div class="login-wrapper window-width revelado">
    <AnimatedCafeBackground />

    <!-- El inicio publico (el cafe verificado) ahora es la portada del sistema -->
    <router-link to="/" class="volver-inicio" :aria-label="t.volverInicio">
      <q-icon name="arrow_back" size="18px" /> {{ t.inicio }}
    </router-link>
    <SelectorIdioma oscuro class="idioma-login" />

    <div class="hero-panel">
      <div class="hero-logo-wrap">
        <img :src="logoCafeAndino" alt="Café Andino" class="hero-logo" />
      </div>

      <h1 class="hero-title">{{ t.heroTitulo1 }}<br>{{ t.heroTitulo2 }}</h1>
      <p class="hero-subtitle">{{ t.heroTexto }}</p>

      <div class="hero-features">
        <div class="feature-row">
          <div class="feature-icon"><q-icon name="qr_code_2" size="20px" /></div>
          <span>{{ t.f1 }}</span>
        </div>
        <div class="feature-row">
          <div class="feature-icon"><q-icon name="eco" size="20px" /></div>
          <span>{{ t.f2 }}</span>
        </div>
        <div class="feature-row">
          <div class="feature-icon"><q-icon name="verified" size="20px" /></div>
          <span>{{ t.f3 }}</span>
        </div>
      </div>

    </div>

    <Transition name="panel-reveal" appear>
    <div class="form-panel flex flex-center">
    <div class="login-card">
      <div class="text-center q-mb-md logo-aparece">
        <div class="logo-frame">
          <span class="steam s1"></span>
          <span class="steam s2"></span>
          <span class="steam s3"></span>
          <img :src="logoCafeAndino" alt="Café Andino" class="brand-logo" />
        </div>
      </div>

      <q-form @submit.prevent="onSubmit" class="q-gutter-md q-mt-lg">
        <div class="aparece" style="--i: 1">
          <div class="field-label">{{ t.correo }}</div>
          <q-input
            v-model="email"
            type="email"
            placeholder="usuario@cafe.bo"
            dense
            borderless
            dark
            class="gold-input"
            :rules="[val => !!val || t.correoFalta]"
          />
        </div>

        <div class="aparece" style="--i: 2">
          <div class="field-label">{{ t.contrasena }}</div>
          <q-input
            v-model="password"
            :type="showPassword ? 'text' : 'password'"
            :placeholder="t.contrasenaEjemplo"
            dense
            borderless
            dark
            class="gold-input"
            :rules="[val => !!val || t.contrasenaFalta]"
          >
            <template v-slot:append>
              <q-icon
                :name="showPassword ? 'visibility' : 'visibility_off'"
                color="amber-4"
                class="cursor-pointer"
                @click="showPassword = !showPassword"
              />
            </template>
          </q-input>
        </div>

        <div class="row items-center justify-between q-mt-sm aparece" style="--i: 3">
          <q-checkbox v-model="recordar" :label="t.recordarme" dark color="amber" dense class="text-caption text-grey-4" />
          <button type="button" class="text-caption forgot-link cursor-pointer" @click="abrirOlvide">{{ t.olvidaste }}</button>
        </div>

        <div v-if="errorMsg" class="text-negative text-caption">{{ errorMsg }}</div>

        <q-btn
          type="submit"
          :label="t.ingresar"
          class="full-width text-weight-bold sign-in-btn aparece"
          style="--i: 4"
          unelevated
          :loading="cargando"
        />

        <div class="flex flex-center q-mt-sm aparece" style="--i: 5">
          <q-btn round flat type="button" class="google-icon-btn" @click="onGoogleClick">
            <img src="https://www.gstatic.com/firebasejs/ui/2.0.0/images/auth/google.svg" width="20" />
          </q-btn>
        </div>
      </q-form>

      <div class="text-center q-mt-md aparece" style="--i: 6">
        <span class="text-caption text-grey-5">{{ t.nuevo }}&nbsp;</span>
        <span class="text-caption create-account-link cursor-pointer" @click="router.push({ path: '/registro', query: route.query.redirect ? { tipo: 'comprador', redirect: route.query.redirect } : {} })">{{ t.crearCuenta }}</span>
      </div>
      <!-- Productor o verificador: la solicitud le llega al Administrador -->
      <div class="text-center q-mt-xs aparece" style="--i: 7">
        <span class="text-caption text-grey-6">{{ t.trabajar }}&nbsp;</span>
        <router-link :to="{ path: '/registro', query: { tipo: 'trabajo' } }" class="text-caption create-account-link">{{ t.enviarSolicitud }}</router-link>
      </div>
    </div>
    </div>
    </Transition>

    <!-- ¿Olvidaste tu contraseña?: le avisa al Administrador, que te da una temporal -->
    <q-dialog v-model="dlgOlvide">
      <q-card class="olvide-card">
        <q-card-section>
          <div class="text-h6 olvide-titulo">{{ t.olvidaste }}</div>
          <div class="text-caption text-grey-4 q-mt-xs">{{ t.olvideTexto }}</div>
        </q-card-section>
        <q-card-section v-if="!respuestaOlvide">
          <q-input
            v-model="emailOlvide"
            type="email"
            placeholder="usuario@cafe.bo"
            dense borderless dark
            class="gold-input"
            autofocus
            @keyup.enter="enviarOlvide"
          />
          <div v-if="errorOlvide" class="text-negative text-caption q-mt-sm">{{ errorOlvide }}</div>
        </q-card-section>
        <q-card-section v-else class="row no-wrap items-start q-gutter-sm">
          <q-icon name="mark_email_read" color="amber-4" size="28px" />
          <div class="text-body2 text-grey-3">{{ respuestaOlvide }}</div>
        </q-card-section>
        <q-card-actions align="right">
          <q-btn flat no-caps color="grey-4" :label="respuestaOlvide ? t.cerrar : t.cancelar" v-close-popup />
          <q-btn v-if="!respuestaOlvide" unelevated no-caps class="sign-in-btn" :label="t.avisarAdmin" :loading="enviandoOlvide" @click="enviarOlvide" />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </div>
</template>

<script setup>
import { marcarInicioGoogle } from '@/utils/inicioGoogle'
import { ref, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { useAuthStore } from '@/stores/auth'
import { BACKEND_URL } from '@/utils/backend'
import { api } from '@/boot/axios'
import logoCafeAndino from '@/assets/logo-cafe-andino.png'
import AnimatedCafeBackground from '@/components/AnimatedCafeBackground.vue'
import SelectorIdioma from '@/components/SelectorIdioma.vue'
import { useTextos } from '@/utils/idioma'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const $q = useQuasar()

const t = useTextos({
  es: {
    volverInicio: 'Volver al inicio',
    inicio: 'Inicio',
    heroTitulo1: 'Trazabilidad Inteligente',
    heroTitulo2: 'del Café Boliviano',
    heroTexto: 'Desde la parcela hasta la exportación: cada lote queda registrado, verificado y disponible para consultar con un simple escaneo QR.',
    f1: 'Trazabilidad completa por lote, desde la cosecha hasta la exportación',
    f2: 'Diagnóstico de plagas y enfermedades con IA',
    f3: 'Verificación técnica y control de calidad en cada etapa',
    correo: 'CORREO ELECTRÓNICO',
    correoFalta: 'El correo es obligatorio',
    contrasena: 'CONTRASEÑA',
    contrasenaEjemplo: 'Ingresa tu contraseña',
    contrasenaFalta: 'La contraseña es obligatoria',
    recordarme: 'Recordarme',
    olvidaste: '¿Olvidaste tu contraseña?',
    ingresar: 'Ingresar al sistema',
    nuevo: '¿Nuevo aquí?',
    trabajar: '¿Quieres trabajar con nosotros?',
    enviarSolicitud: 'Envía tu solicitud',
    crearCuenta: 'Crear una cuenta',
    olvideTexto: 'Escribe el correo de tu cuenta. El administrador recibe el aviso y te da una contraseña temporal (por WhatsApp o en persona); al entrar con ella, el sistema te pide crear una nueva.',
    cerrar: 'Cerrar',
    cancelar: 'Cancelar',
    avisarAdmin: 'Avisar al administrador',
    correoMal: 'Escribe un correo válido.',
    yaPediste: 'Ya lo pediste hace un momento. Espera un minuto.',
    errorRed: 'No se pudo enviar. Revisa tu conexión.',
    noSeInicio: 'No se pudo iniciar sesión.',
    sesionCerrada: 'Tu sesión se cerró (venció o tu cuenta fue desactivada). Vuelve a ingresar.'
  },
  en: {
    volverInicio: 'Back to home',
    inicio: 'Home',
    heroTitulo1: 'Smart Traceability',
    heroTitulo2: 'for Bolivian Coffee',
    heroTexto: 'From the plot to export: every lot is recorded, verified and available to check with a simple QR scan.',
    f1: 'Full traceability for each lot, from harvest to export',
    f2: 'AI diagnosis of pests and diseases',
    f3: 'Technical verification and quality control at every step',
    correo: 'EMAIL',
    correoFalta: 'Email is required',
    contrasena: 'PASSWORD',
    contrasenaEjemplo: 'Enter your password',
    contrasenaFalta: 'Password is required',
    recordarme: 'Remember me',
    olvidaste: 'Forgot your password?',
    ingresar: 'Sign in',
    nuevo: 'New here?',
    trabajar: 'Want to work with us?',
    enviarSolicitud: 'Send your request',
    crearCuenta: 'Create an account',
    olvideTexto: 'Type your account email. The administrator gets the notice and gives you a temporary password; when you sign in with it, the system asks you to create a new one.',
    cerrar: 'Close',
    cancelar: 'Cancel',
    avisarAdmin: 'Notify the administrator',
    correoMal: 'Type a valid email.',
    yaPediste: 'You just asked. Please wait a minute.',
    errorRed: 'It could not be sent. Check your connection.',
    noSeInicio: 'Could not sign in.',
    sesionCerrada: 'Your session ended (it expired or your account was deactivated). Please sign in again.'
  }
})

function onGoogleClick () {
  // Navegacion de pagina completa (no axios): el backend redirige a Google
  // y, al volver, redirige a /auth/google/callback con el token.
  marcarInicioGoogle()
  window.location.href = `${BACKEND_URL}/api/auth/google/redirect`
}

const MENSAJES_ERROR_GOOGLE = {
  pendiente: 'Tu solicitud todavía está en revisión. Cuando el administrador la acepte te llegará un correo.',
  rechazado: 'Tu cuenta fue rechazada. Contacta al administrador.',
  desactivado: 'Tu cuenta fue desactivada por un administrador.',
  fallo: 'No se pudo iniciar sesión con Google. Intenta de nuevo.',
  sin_correo: 'Google no nos confirmó tu correo. Entra con otra cuenta de Google o con tu correo y contraseña.'
}

onMounted(() => {
  const error = route.query.google_error
  if (error) {
    errorMsg.value = MENSAJES_ERROR_GOOGLE[error] || 'No se pudo iniciar sesión con Google.'
  }
  // Viene del interceptor de axios (boot/axios.js) cuando la sesion se corto.
  if (route.query.sesion === 'cerrada') {
    errorMsg.value = t.value.sesionCerrada
  }
})

// La presentacion (antes con el boton "Ingresar al sistema") ahora es el
// inicio publico (InicioPage): aqui el formulario se muestra directo.
// En pantalla ancha la presentacion queda a la izquierda; en celular, solo
// el formulario.

// ---------- ¿Olvidaste tu contraseña? ----------
const dlgOlvide = ref(false)
const emailOlvide = ref('')
const errorOlvide = ref('')
const respuestaOlvide = ref('')
const enviandoOlvide = ref(false)

function abrirOlvide () {
  emailOlvide.value = email.value
  errorOlvide.value = ''
  respuestaOlvide.value = ''
  dlgOlvide.value = true
}

async function enviarOlvide () {
  const correo = emailOlvide.value.trim()
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(correo)) {
    errorOlvide.value = t.value.correoMal
    return
  }
  enviandoOlvide.value = true
  errorOlvide.value = ''
  try {
    const { data } = await api.post('/password/olvide', { email: correo })
    respuestaOlvide.value = data.message
  } catch (err) {
    errorOlvide.value = err.response?.status === 429
      ? t.value.yaPediste
      : err.response?.data?.message || t.value.errorRed
  } finally {
    enviandoOlvide.value = false
  }
}

const email = ref('')
const password = ref('')
const showPassword = ref(false)
const recordar = ref(false)
const errorMsg = ref('')
const cargando = ref(false)

async function onSubmit () {
  errorMsg.value = ''
  cargando.value = true
  try {
    const user = await auth.login(email.value, password.value, recordar.value)
    // Venia de algo que pide sesion (ej. "Me interesa" en el catalogo): vuelve ahi
    const destino = route.query.redirect
    const valido = typeof destino === 'string' && destino.startsWith('/') && !destino.startsWith('//') && destino.startsWith(`/${user.rol}`)
    router.push(valido ? destino : `/${user.rol}`)
  } catch (err) {
    errorMsg.value = err.response?.data?.message || t.value.noSeInicio
  } finally {
    cargando.value = false
  }
}
</script>

<style scoped>
.login-wrapper {
  position: relative;
  /* "clip" recorta los brillos del fondo que se salen del borde sin volver
     a esta caja una zona con scroll propio. Con "hidden"/"auto" la caja se
     podia desplazar ~100px por dentro (al bajar hasta el boton) y despues
     el formulario aparecia con la parte de arriba cortada. "hidden" queda
     solo para navegadores viejos que no conocen "clip". */
  overflow: hidden;
  overflow: clip;
  /* Alto minimo de la pantalla, pero crece si el contenido no entra
     (con alto fijo, en pantallas bajas el formulario quedaba cortado) */
  min-height: 100vh;
  display: flex;
  flex-direction: row;
  background: radial-gradient(ellipse at 50% 0%, #241812 0%, #140d09 45%, #050302 100%);
  font-family: 'Poppins', sans-serif;
}

.form-panel {
  position: relative;
  z-index: 1;
  flex: 1 1 50%;
}

.hero-panel {
  position: relative;
  z-index: 1;
  flex: 1 1 50%;
  display: flex;
  flex-direction: column;
  justify-content: center;
  padding: 0 9%;
  animation: heroEnter .8s cubic-bezier(.2, .8, .2, 1) both;
  transition: flex-basis .45s ease, padding .45s ease;
}
@keyframes heroEnter {
  from { opacity: 0; transform: translateX(-16px); }
  to { opacity: 1; transform: translateX(0); }
}

.volver-inicio {
  position: absolute;
  top: 16px;
  left: 18px;
  z-index: 2;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 6px 12px;
  border-radius: 999px;
  color: #f3dfa0;
  font-size: .85rem;
  text-decoration: none;
  background: rgba(212, 166, 47, 0.08);
  border: 1px solid rgba(212, 166, 47, 0.3);
  transition: background .18s ease;
}
.volver-inicio:hover {
  background: rgba(212, 166, 47, 0.18);
}
.idioma-login {
  position: absolute;
  top: 16px;
  right: 18px;
  z-index: 2;
}

/* Las partes del formulario entran una tras otra (logo, correo,
   contraseña, recordarme, boton, Google, crear cuenta): cada una sube un
   poco y se aclara. --i es el orden de cada parte en el template.
   "backwards" (no "both") para que al terminar no pise el efecto hover. */
.login-card .aparece {
  animation: parteAparece .55s cubic-bezier(.2, .8, .2, 1) backwards;
  animation-delay: calc(.2s + var(--i, 0) * .08s);
}
@keyframes parteAparece {
  from { opacity: 0; transform: translateY(18px); filter: blur(4px); }
}
/* El logo entra primero, creciendo y girando apenas */
.login-card .logo-aparece {
  animation: logoAparece .8s cubic-bezier(.2, .8, .2, 1) .1s backwards;
}
@keyframes logoAparece {
  from { opacity: 0; transform: scale(.7) rotate(-8deg); filter: blur(6px); }
  60% { opacity: 1; filter: blur(0); }
}

/* Animacion de entrada de la tarjeta al revelarla (ademas de la propia
   animacion de .login-card, cardEnter, que ya se dispara sola al montarse). */
.panel-reveal-enter-active {
  transition: opacity .4s ease, transform .4s cubic-bezier(.2, .8, .2, 1);
}
.panel-reveal-enter-from {
  opacity: 0;
  transform: translateX(24px);
}

.hero-logo-wrap {
  position: relative;
  display: flex;
  justify-content: center;
  margin-bottom: 32px;
}
.hero-logo-wrap::before {
  content: '';
  position: absolute;
  inset: -20%;
  background: radial-gradient(circle, rgba(255, 214, 140, 0.3) 0%, rgba(212, 166, 47, 0.12) 50%, transparent 75%);
  filter: blur(18px);
  z-index: -1;
}

.hero-logo {
  width: 220px;
  max-width: 60%;
  filter: brightness(1.1) contrast(1.1) saturate(1.15) drop-shadow(0 0 18px rgba(255, 200, 120, 0.35));
}

.hero-title {
  font-family: 'Poppins', sans-serif;
  font-size: 2.4rem;
  line-height: 1.2;
  font-weight: 700;
  margin: 0 0 18px;
  max-width: 480px;
  background: linear-gradient(135deg, #fff6e8 20%, #d4a62f 85%);
  -webkit-background-clip: text;
  background-clip: text;
  -webkit-text-fill-color: transparent;
}

.hero-subtitle {
  color: #c9b79a;
  font-size: 1rem;
  line-height: 1.6;
  max-width: 420px;
  margin: 0 0 36px;
}

.hero-features {
  display: flex;
  flex-direction: column;
  gap: 18px;
  max-width: 420px;
}
.feature-row {
  display: flex;
  align-items: center;
  gap: 14px;
  color: #e8d9bf;
  font-size: .92rem;
  line-height: 1.4;
}
.feature-icon {
  flex: none;
  width: 38px;
  height: 38px;
  border-radius: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #f3dfa0;
  background: rgba(212, 166, 47, 0.1);
  border: 1px solid rgba(212, 166, 47, 0.25);
}

/* En celular ya no hay lugar para 2 columnas lado a lado: el panel pasa
   a mostrarse arriba, apilado, y la pantalla deja de ser de altura fija
   para poder hacer scroll si no entra todo (el scroll lo hace la pagina,
   no esta caja). */
@media (max-width: 1023px) {
  .login-wrapper {
    flex-direction: column;
    /* Quasar le pone "height: 100vh !important" via la clase window-height
       del template -- hay que ganarle con !important tambien, si no el
       contenido apilado (panel + tarjeta) queda cortado sin poder hacer scroll. */
    height: auto !important;
    min-height: 100vh;
  }
  .hero-panel {
    flex: 0 0 auto;
    align-items: center;
    text-align: center;
    padding: 48px 7% 24px;
  }
  .hero-subtitle {
    max-width: 480px;
    margin-left: auto;
    margin-right: auto;
  }
  .hero-features {
    max-width: 420px;
    margin: 0 auto;
    text-align: left;
  }
  .hero-logo {
    width: 150px;
  }
  .hero-title {
    font-size: 1.7rem;
  }
  .form-panel {
    flex: 0 0 auto;
    padding: 24px 0 48px;
  }
  /* Al apretar "Ingresar al sistema" en celular: solo el formulario, sin
     volver a mostrar el texto de presentacion encima (el logo ya va en la
     tarjeta). El formulario ocupa la pantalla y queda centrado. */
  .login-wrapper.revelado .hero-panel {
    display: none;
  }
  /* En celular la tarjeta sube (cardEnter); sin el deslizamiento de costado
     que tiene en pantalla ancha */
  .panel-reveal-enter-from {
    transform: none;
  }
  .login-wrapper.revelado .form-panel {
    flex: 1 1 auto;
    min-height: 100vh;
    padding: 32px 0;
  }
}

.login-card {
  position: relative;
  z-index: 1;
  width: 380px;
  max-width: 90vw;
  padding: 36px 32px;
  border-radius: 18px;
  background: rgba(20, 14, 10, 0.45);
  border: 1px solid rgba(212, 166, 47, 0.3);
  backdrop-filter: blur(10px);
  -webkit-backdrop-filter: blur(10px);
  box-shadow: 0 0 40px rgba(212, 166, 47, 0.12), 0 20px 60px rgba(0, 0, 0, 0.6);
  overflow: hidden;
  font-family: 'Poppins', sans-serif;
  /* Entra subiendo, y el borde dorado brilla una vez al llegar */
  animation:
    cardEnter .7s cubic-bezier(.2, .8, .2, 1) both,
    cardBrillo 1.6s ease .35s backwards;
}
@keyframes cardEnter {
  from { opacity: 0; transform: translateY(40px) scale(.94); }
  to { opacity: 1; transform: translateY(0) scale(1); }
}
@keyframes cardBrillo {
  0% { border-color: rgba(212, 166, 47, 0.3); box-shadow: 0 0 40px rgba(212, 166, 47, 0.12), 0 20px 60px rgba(0, 0, 0, 0.6); }
  35% { border-color: rgba(243, 223, 160, 0.95); box-shadow: 0 0 70px rgba(212, 166, 47, 0.55), 0 20px 60px rgba(0, 0, 0, 0.6); }
  100% { border-color: rgba(212, 166, 47, 0.3); box-shadow: 0 0 40px rgba(212, 166, 47, 0.12), 0 20px 60px rgba(0, 0, 0, 0.6); }
}

.logo-frame {
  position: relative;
  display: inline-block;
  padding: 8px;
}
.logo-frame::before {
  content: '';
  position: absolute;
  inset: 14%;
  background: radial-gradient(circle, rgba(255, 214, 140, 0.28) 0%, rgba(212, 166, 47, 0.1) 50%, transparent 75%);
  filter: blur(8px);
  z-index: -1;
  border-radius: 50%;
}

.steam {
  position: absolute;
  top: 6%;
  width: 10px;
  height: 40px;
  border-radius: 50%;
  background: linear-gradient(to top, rgba(255, 240, 220, 0) 0%, rgba(255, 240, 220, 0.35) 40%, rgba(255, 240, 220, 0) 100%);
  filter: blur(3px);
  pointer-events: none;
  animation: steamRise 4.5s ease-in infinite;
  opacity: 0;
}
.steam.s1 { left: 40%; animation-delay: 0s; }
.steam.s2 { left: 50%; animation-delay: 1.4s; height: 46px; }
.steam.s3 { left: 60%; animation-delay: 2.6s; }
@keyframes steamRise {
  0% { opacity: 0; transform: translateY(0) translateX(0) scaleX(1); }
  15% { opacity: .55; }
  50% { transform: translateY(-38px) translateX(-6px) scaleX(1.3); }
  85% { opacity: .12; }
  100% { opacity: 0; transform: translateY(-78px) translateX(6px) scaleX(1.6); }
}
.brand-logo {
  width: 230px;
  max-width: 76%;
  filter: brightness(1.1) contrast(1.1) saturate(1.15) drop-shadow(0 0 10px rgba(255, 200, 120, 0.28));
}

.field-label {
  font-size: 11px;
  letter-spacing: 1px;
  color: #c9a877;
  margin-bottom: 4px;
  font-weight: 600;
}

.gold-input :deep(.q-field__control) {
  background: rgba(212, 166, 47, 0.06) !important;
  border: 1px solid rgba(212, 166, 47, 0.3);
  border-radius: 8px;
  padding: 0 12px;
  height: 42px;
  overflow: hidden;
  transition: box-shadow .2s, border-color .2s;
}
.gold-input.q-field--focused :deep(.q-field__control) {
  border-color: rgba(212, 166, 47, 0.9);
  box-shadow: 0 0 12px rgba(212, 166, 47, 0.35);
}
.gold-input :deep(input) {
  color: #fff6e8 !important;
  caret-color: #f3dfa0;
}
.gold-input :deep(input::placeholder) {
  color: #8a7458;
}
.gold-input :deep(input:-webkit-autofill),
.gold-input :deep(input:-webkit-autofill:hover),
.gold-input :deep(input:-webkit-autofill:focus),
.gold-input :deep(input:-webkit-autofill:active) {
  -webkit-text-fill-color: #fff6e8 !important;
  box-shadow: 0 0 0 1000px #241a10 inset !important;
  -webkit-box-shadow: 0 0 0 1000px #241a10 inset !important;
  background-clip: padding-box !important;
  transition: background-color 999999s ease-in-out 0s;
}

.forgot-link {
  padding: 0;
  border: 0;
  background: none;
  color: #c9962f;
  font-family: inherit;
}
.olvide-card {
  width: 100%;
  max-width: 440px;
  border: 1px solid rgba(212, 166, 47, 0.35);
  border-radius: 16px;
  background: #1f1712;
  color: #f3e6cf;
}
.olvide-titulo {
  color: #e0b04a;
}
.olvide-card .sign-in-btn {
  height: 40px;
  padding: 0 16px;
}
.forgot-link:hover {
  text-decoration: underline;
}

.sign-in-btn {
  background: linear-gradient(135deg, #d4a62f, #6a5318);
  color: #1a1108;
  height: 46px;
  border-radius: 10px;
  box-shadow: 0 0 20px rgba(212, 166, 47, 0.35);
  transition: transform .18s ease, box-shadow .18s ease;
}
.sign-in-btn:hover {
  transform: translateY(-2px) scale(1.015);
  box-shadow: 0 4px 26px rgba(212, 166, 47, 0.5);
}
.sign-in-btn:active {
  transform: translateY(0) scale(.98);
}

.google-icon-btn {
  background: rgba(255, 255, 255, 0.06);
  border: 1px solid rgba(255, 255, 255, 0.15);
  width: 42px;
  height: 42px;
  transition: transform .18s ease, background .18s ease, border-color .18s ease;
}
.google-icon-btn:hover {
  transform: scale(1.08);
  background: rgba(255, 255, 255, 0.12);
  border-color: rgba(212, 166, 47, 0.4);
}

.create-account-link {
  color: #f3dfa0;
  text-decoration: none;
}
.create-account-link:hover {
  text-decoration: underline;
}
</style>
