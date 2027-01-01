<template>
  <div class="login-wrapper window-width flex flex-center">
    <AnimatedCafeBackground />
    <router-link to="/" class="volver-inicio" :aria-label="t.volverInicio">
      <q-icon name="arrow_back" size="18px" /> {{ t.inicio }}
    </router-link>
    <SelectorIdioma oscuro class="idioma-registro" />

    <div class="login-card" :class="{ 'login-card--ancha': modo === 'trabajo' && !trabajo && !enviada }">
      <q-icon name="coffee" class="bean-watermark" />

      <div class="text-center q-mb-md">
        <div class="logo-frame">
          <img :src="logoCafeAndino" alt="Café Andino" class="brand-logo" />
        </div>
      </div>

      <!-- La solicitud de trabajo ya llegó al Administrador -->
      <div v-if="enviada" class="text-center" role="status">
        <q-icon name="mark_email_read" size="52px" class="enviada__icono" />
        <div class="titulo-paso justify-center q-mt-sm">{{ t.listo }}</div>
        <div class="subtitulo-paso">{{ enviada }}</div>
        <q-btn unelevated no-caps class="full-width text-weight-bold sign-in-btn q-mt-sm" :label="t.volverAlInicio" to="/" />
      </div>

      <!-- Solicitud de trabajo: primero, ¿qué trabajo? -->
      <template v-else-if="modo === 'trabajo' && !trabajo">
        <div class="titulo-paso">{{ t.solicitudTitulo }}</div>
        <div class="subtitulo-paso">{{ t.solicitudAyuda }}</div>
        <div class="tipos">
          <button type="button" class="tipo" @click="elegirTrabajo('productor')">
            <q-icon name="agriculture" size="34px" class="tipo__icono" />
            <span class="tipo__nombre">{{ t.productor }}</span>
            <span class="tipo__texto">{{ t.productorTexto }}</span>
          </button>
          <button type="button" class="tipo" @click="elegirTrabajo('verificador')">
            <q-icon name="verified" size="34px" class="tipo__icono" />
            <span class="tipo__nombre">{{ t.verificador }}</span>
            <span class="tipo__texto">{{ t.verificadorTexto }}</span>
          </button>
        </div>
        <div class="text-center q-mt-md">
          <span class="text-caption text-grey-5">{{ t.soloComprar }}&nbsp;</span>
          <button type="button" class="enlace text-caption" @click="cambiarModo('comprador')">{{ t.crearCuentaNormal }}</button>
        </div>
      </template>

      <template v-else>
        <div class="row items-center justify-between no-wrap q-mb-xs">
          <div class="titulo-paso q-mb-none">
            <q-icon v-if="modo === 'trabajo'" :name="trabajo === 'verificador' ? 'verified' : 'agriculture'" size="22px" class="q-mr-xs" />
            {{ modo === 'trabajo' ? (trabajo === 'verificador' ? t.quieroVerificador : t.quieroProductor) : t.crearCuenta }}
          </div>
          <button v-if="modo === 'trabajo'" type="button" class="cambiar-tipo" @click="elegirTrabajo(null)">{{ t.cambiar }}</button>
        </div>
        <div class="subtitulo-paso">{{ modo === 'trabajo' ? t.solicitudAyuda : t.compradorAyuda }}</div>

        <q-form @submit.prevent="onSubmit" class="q-gutter-md q-mt-xs">
          <div>
            <div class="field-label">{{ modo === 'comprador' ? t.tuNombre : t.nombreCompleto }}</div>
            <q-input
              v-model="nombre"
              type="text"
              :placeholder="t.nombreEjemplo"
              dense
              borderless
              dark
              class="gold-input"
              :rules="[val => !!val || t.nombreFalta]"
            />
          </div>

          <!-- Comprador: solo el país (lo demás lo agrega después en Ajustes) -->
          <div v-if="modo === 'comprador'">
            <div class="field-label">{{ t.pais }}</div>
            <q-select
              v-model="pais"
              :options="paisesFiltrados"
              use-input
              hide-selected
              fill-input
              input-debounce="0"
              new-value-mode="add-unique"
              :placeholder="t.paisEjemplo"
              dense
              borderless
              dark
              class="gold-input"
              popup-content-class="menu-paises"
              :rules="[val => !!val || t.paisFalta]"
              @filter="filtrarPaises"
              @input-value="v => paisEscrito = v"
              @blur="fijarPaisEscrito"
            />
          </div>

          <!-- Productor: sus datos personales (RF01) -->
          <template v-if="trabajo === 'productor'">
            <div class="row q-col-gutter-sm">
              <div class="col-6">
                <div class="field-label">CI</div>
                <q-input
                  v-model="ci"
                  type="text"
                  placeholder="1234567 LP"
                  dense
                  borderless
                  dark
                  class="gold-input"
                  :rules="[val => !!val || t.ciFalta]"
                />
              </div>
              <div class="col-6">
                <div class="field-label">{{ t.telefono }}</div>
                <q-input
                  v-model="telefono"
                  type="tel"
                  placeholder="70000000"
                  dense
                  borderless
                  dark
                  class="gold-input"
                  :rules="[val => !!val || t.telefonoFalta]"
                />
              </div>
            </div>

            <div>
              <div class="field-label">WHATSAPP <span class="text-grey-6">{{ t.siDistinto }}</span></div>
              <q-input v-model="whatsapp" type="tel" placeholder="70000000" dense borderless dark class="gold-input" />
            </div>

            <div>
              <div class="field-label">{{ t.direccion }}</div>
              <q-input
                v-model="direccion"
                type="text"
                :placeholder="t.direccionEjemplo"
                dense
                borderless
                dark
                class="gold-input"
                :rules="[val => !!val || t.direccionFalta]"
              />
            </div>
          </template>

          <!-- Verificador: su experiencia, para que el Administrador decida -->
          <template v-if="trabajo === 'verificador'">
            <div>
              <div class="field-label">{{ t.celular }}</div>
              <q-input
                v-model="telefono"
                type="tel"
                placeholder="70000000"
                dense
                borderless
                dark
                class="gold-input"
                :rules="[val => !!val || t.telefonoFalta]"
              />
            </div>
            <div>
              <div class="field-label">{{ t.experiencia }}</div>
              <q-input
                v-model="acreditacion"
                type="text"
                maxlength="100"
                :placeholder="t.experienciaEjemplo"
                dense
                borderless
                dark
                class="gold-input"
                :rules="[val => !!val || t.experienciaFalta]"
              />
            </div>
            <div>
              <div class="field-label">{{ t.institucion }} <span class="text-grey-6">{{ t.opcional }}</span></div>
              <q-input v-model="entidad" type="text" maxlength="150" :placeholder="t.institucionEjemplo" dense borderless dark class="gold-input" />
            </div>
          </template>

          <div>
            <div class="field-label">{{ t.correo }}</div>
            <q-input
              v-model="email"
              type="email"
              autocomplete="off"
              placeholder="usuario@cafe.bo"
              dense
              borderless
              dark
              class="gold-input"
              :rules="[val => !!val || t.correoFalta]"
            />
          </div>

          <div>
            <div class="field-label">{{ t.contrasena }}</div>
            <q-input
              v-model="password"
              :type="showPassword ? 'text' : 'password'"
              autocomplete="new-password"
              :placeholder="t.contrasenaEjemplo"
              dense
              borderless
              dark
              class="gold-input"
              :rules="[reglaPasswordIdioma(idioma)]"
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

          <div>
            <div class="field-label">{{ t.confirmar }}</div>
            <q-input
              v-model="passwordConfirmation"
              :type="showPasswordConfirmation ? 'text' : 'password'"
              autocomplete="new-password"
              :placeholder="t.confirmarEjemplo"
              dense
              borderless
              dark
              class="gold-input"
              :rules="[val => val === password || t.noCoinciden]"
            >
              <template v-slot:append>
                <q-icon
                  :name="showPasswordConfirmation ? 'visibility' : 'visibility_off'"
                  color="amber-4"
                  class="cursor-pointer"
                  @click="showPasswordConfirmation = !showPasswordConfirmation"
                />
              </template>
            </q-input>
          </div>

          <div v-if="errorMsg" class="text-negative text-caption" role="alert">{{ errorMsg }}</div>

          <q-btn
            type="submit"
            :label="modo === 'comprador' ? t.crearYEntrar : t.enviar"
            class="full-width text-weight-bold sign-in-btn"
            unelevated
            :loading="cargando"
          />

          <div v-if="modo === 'comprador'" class="text-center">
            <button type="button" class="boton-google" @click="conGoogle">
              <img src="https://www.gstatic.com/firebasejs/ui/2.0.0/images/auth/google.svg" width="18" alt="" />
              {{ t.conGoogle }}
            </button>
          </div>
        </q-form>

        <!-- Productor o verificador: no se crea aquí, se pide al Administrador -->
        <div v-if="modo === 'comprador'" class="text-center q-mt-md">
          <span class="text-caption text-grey-5">{{ t.trabajar }}&nbsp;</span>
          <button type="button" class="enlace text-caption" @click="cambiarModo('trabajo')">{{ t.enviarSolicitud }}</button>
        </div>
      </template>

      <div v-if="!enviada" class="text-center q-mt-sm">
        <span class="text-caption text-grey-5">{{ t.yaTienes }}&nbsp;</span>
        <span class="text-caption create-account-link cursor-pointer" @click="router.push({ path: '/login', query: route.query.redirect ? { redirect: route.query.redirect } : {} })">{{ t.iniciaSesion }}</span>
      </div>
    </div>
  </div>
</template>

<script setup>
import { marcarInicioGoogle } from '@/utils/inicioGoogle'
import { ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { useAuthStore } from '@/stores/auth'
import { reglaPasswordIdioma, mensajeDeError } from '@/utils/validacionPassword'
import { BACKEND_URL } from '@/utils/backend'
import logoCafeAndino from '@/assets/logo-cafe-andino.png'
import AnimatedCafeBackground from '@/components/AnimatedCafeBackground.vue'
import SelectorIdioma from '@/components/SelectorIdioma.vue'
import { idioma, useTextos } from '@/utils/idioma'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const $q = useQuasar()

const t = useTextos({
  es: {
    volverInicio: 'Volver al inicio',
    inicio: 'Inicio',
    crearCuenta: 'Crea tu cuenta',
    compradorAyuda: 'Gratis y al momento. Con tu cuenta ves todo el café, su calidad y la parcela de donde viene.',
    tuNombre: 'TU NOMBRE',
    nombreCompleto: 'NOMBRE COMPLETO',
    nombreEjemplo: 'Tu nombre completo',
    nombreFalta: 'El nombre es obligatorio',
    pais: 'PAÍS',
    paisEjemplo: 'Elige o escribe',
    paisFalta: 'Elige tu país',
    correo: 'CORREO ELECTRÓNICO',
    correoFalta: 'El correo es obligatorio',
    contrasena: 'CONTRASEÑA',
    contrasenaEjemplo: 'Crea una contraseña',
    confirmar: 'CONFIRMAR CONTRASEÑA',
    confirmarEjemplo: 'Repite tu contraseña',
    noCoinciden: 'Las contraseñas no coinciden',
    crearYEntrar: 'Crear cuenta y entrar',
    conGoogle: 'Crear con Google',
    trabajar: '¿Quieres trabajar con nosotros?',
    enviarSolicitud: 'Envía tu solicitud',
    solicitudTitulo: 'Solicitud de trabajo',
    solicitudAyuda: 'Tu solicitud le llega al administrador. Cuando te acepte te avisamos por correo y ya puedes entrar.',
    productor: 'Productor',
    productorTexto: 'Tengo una parcela de café y quiero registrar mis cosechas para venderlas por la cooperativa.',
    verificador: 'Verificador de calidad',
    verificadorTexto: 'Soy catador, agrónomo o técnico y quiero revisar y aprobar los lotes de café.',
    soloComprar: '¿Solo quieres ver y comprar café?',
    crearCuentaNormal: 'Crea tu cuenta aquí',
    quieroProductor: 'Quiero ser productor',
    quieroVerificador: 'Quiero ser verificador',
    cambiar: 'Cambiar',
    ciFalta: 'El CI es obligatorio',
    telefono: 'TELÉFONO',
    celular: 'CELULAR',
    telefonoFalta: 'El celular es obligatorio',
    siDistinto: '(si es distinto al teléfono)',
    direccion: 'DIRECCIÓN',
    direccionEjemplo: 'Comunidad / municipio / provincia',
    direccionFalta: 'La dirección es obligatoria',
    experiencia: 'TU EXPERIENCIA O TÍTULO',
    experienciaEjemplo: 'Ej. Catador Q Grader, ingeniero agrónomo',
    experienciaFalta: 'Cuéntanos tu experiencia',
    institucion: 'INSTITUCIÓN',
    opcional: '(opcional)',
    institucionEjemplo: 'Ej. cooperativa, laboratorio o universidad',
    enviar: 'Enviar mi solicitud',
    listo: '¡Listo, solicitud enviada!',
    enviadaTexto: 'Tu solicitud llegó al administrador. Cuando la acepte te avisaremos por correo y ya podrás entrar.',
    volverAlInicio: 'Volver al inicio',
    yaTienes: '¿Ya tienes cuenta?',
    iniciaSesion: 'Inicia sesión',
    noSeCreo: 'No se pudo crear la cuenta.',
    noSeEnvio: 'No se pudo enviar la solicitud.'
  },
  en: {
    volverInicio: 'Back to home',
    inicio: 'Home',
    crearCuenta: 'Create your account',
    compradorAyuda: 'Free and instant. With your account you see all the coffee, its quality and the farm it comes from.',
    tuNombre: 'YOUR NAME',
    nombreCompleto: 'FULL NAME',
    nombreEjemplo: 'Your full name',
    nombreFalta: 'Name is required',
    pais: 'COUNTRY',
    paisEjemplo: 'Choose or type',
    paisFalta: 'Choose your country',
    correo: 'EMAIL',
    correoFalta: 'Email is required',
    contrasena: 'PASSWORD',
    contrasenaEjemplo: 'Create a password',
    confirmar: 'CONFIRM PASSWORD',
    confirmarEjemplo: 'Type your password again',
    noCoinciden: 'Passwords do not match',
    crearYEntrar: 'Create account and sign in',
    conGoogle: 'Sign up with Google',
    trabajar: 'Want to work with us?',
    enviarSolicitud: 'Send your request',
    solicitudTitulo: 'Job request',
    solicitudAyuda: 'Your request goes to the administrator. Once accepted, we will email you and you can sign in.',
    productor: 'Producer',
    productorTexto: 'I have a coffee farm and want to record my harvests to sell them through the cooperative.',
    verificador: 'Quality verifier',
    verificadorTexto: 'I am a cupper, agronomist or technician and want to review and approve coffee lots.',
    soloComprar: 'Just want to see and buy coffee?',
    crearCuentaNormal: 'Create your account here',
    quieroProductor: 'I want to be a producer',
    quieroVerificador: 'I want to be a verifier',
    cambiar: 'Change',
    ciFalta: 'ID number is required',
    telefono: 'PHONE',
    celular: 'MOBILE PHONE',
    telefonoFalta: 'Phone is required',
    siDistinto: '(if different from the phone)',
    direccion: 'ADDRESS',
    direccionEjemplo: 'Community / municipality / province',
    direccionFalta: 'Address is required',
    experiencia: 'YOUR EXPERIENCE OR DEGREE',
    experienciaEjemplo: 'e.g. Q Grader cupper, agronomist',
    experienciaFalta: 'Tell us about your experience',
    institucion: 'INSTITUTION',
    opcional: '(optional)',
    institucionEjemplo: 'e.g. cooperative, laboratory or university',
    enviar: 'Send my request',
    listo: 'Done, request sent!',
    enviadaTexto: 'Your request reached the administrator. Once accepted, we will email you and you can sign in.',
    volverAlInicio: 'Back to home',
    yaTienes: 'Already have an account?',
    iniciaSesion: 'Sign in',
    noSeCreo: 'The account could not be created.',
    noSeEnvio: 'The request could not be sent.'
  }
})

// comprador: la cuenta de cualquier persona, entra al momento.
// trabajo: productor o verificador, la solicitud le llega al Administrador.
const modo = ref(['trabajo', 'productor'].includes(route.query.tipo) ? 'trabajo' : 'comprador')
const trabajo = ref(route.query.tipo === 'productor' ? 'productor' : null)

function cambiarModo (valor) {
  modo.value = valor
  trabajo.value = null
  errorMsg.value = ''
  router.replace({ query: { ...route.query, tipo: valor === 'trabajo' ? 'trabajo' : undefined } })
}

function elegirTrabajo (valor) {
  trabajo.value = valor
  errorMsg.value = ''
}

// Si ya estaba en esta pantalla y llega por otro enlace (o con "atrás"),
// se cambia entre la cuenta normal y la solicitud de trabajo
watch(() => route.query.tipo, tipo => {
  const nuevo = ['trabajo', 'productor'].includes(tipo) ? 'trabajo' : 'comprador'
  if (nuevo !== modo.value) {
    modo.value = nuevo
    trabajo.value = tipo === 'productor' ? 'productor' : null
    errorMsg.value = ''
  }
})

const nombre = ref('')
const email = ref('')
const password = ref('')
const passwordConfirmation = ref('')
const ci = ref('')
const telefono = ref('')
const whatsapp = ref('')
const direccion = ref('')
const acreditacion = ref('')
const entidad = ref('')
const pais = ref(null)
const showPassword = ref(false)
const showPasswordConfirmation = ref(false)
const errorMsg = ref('')
const cargando = ref(false)
const enviada = ref('')

// Países que más compran café de Bolivia y vecinos; se puede escribir otro.
// En inglés se muestran con su nombre en inglés, pero se guardan en español
// (así el administrador y el productor los ven igual que siempre).
const PAISES = [
  'Alemania', 'Argentina', 'Bélgica', 'Bolivia', 'Brasil', 'Canadá', 'Chile', 'China', 'Colombia', 'Corea del Sur',
  'Dinamarca', 'Ecuador', 'España', 'Estados Unidos', 'Finlandia', 'Francia', 'Italia', 'Japón', 'México',
  'Noruega', 'Países Bajos', 'Paraguay', 'Perú', 'Reino Unido', 'Rusia', 'Suecia', 'Suiza', 'Taiwán', 'Uruguay'
]
const PAISES_EN = [
  'Germany', 'Argentina', 'Belgium', 'Bolivia', 'Brazil', 'Canada', 'Chile', 'China', 'Colombia', 'South Korea',
  'Denmark', 'Ecuador', 'Spain', 'United States', 'Finland', 'France', 'Italy', 'Japan', 'Mexico',
  'Norway', 'Netherlands', 'Paraguay', 'Peru', 'United Kingdom', 'Russia', 'Sweden', 'Switzerland', 'Taiwan', 'Uruguay'
]
const listaPaises = () => (idioma.value === 'en' ? PAISES_EN : PAISES)
const paisesFiltrados = ref(listaPaises())
const paisEscrito = ref('')
const sinTildes = s => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()

function filtrarPaises (texto, actualizar) {
  actualizar(() => {
    const buscado = sinTildes(texto || '')
    const lista = listaPaises()
    paisesFiltrados.value = buscado ? lista.filter(p => sinTildes(p).includes(buscado)) : lista
  })
}

// Si escribió un país que no está en la lista y salió del campo, se toma igual
function fijarPaisEscrito () {
  const escrito = paisEscrito.value.trim()
  if (escrito && escrito !== pais.value) {
    pais.value = listaPaises().find(p => sinTildes(p) === sinTildes(escrito)) || escrito
  }
}

// El país se guarda con su nombre en español si está en la lista
function paisParaGuardar (valor) {
  if (!valor) return valor
  const i = PAISES_EN.findIndex(p => sinTildes(p) === sinTildes(valor))
  return i >= 0 ? PAISES[i] : valor
}

function conGoogle () {
  marcarInicioGoogle()
  window.location.href = `${BACKEND_URL}/api/auth/google/redirect?tipo=comprador`
}

// A dónde ir después de crear la cuenta de comprador (por ejemplo, a pedir el lote que eligió)
function destinoComprador () {
  const r = route.query.redirect
  return typeof r === 'string' && r.startsWith('/comprador') ? r : '/comprador'
}

async function onSubmit () {
  errorMsg.value = ''
  if (password.value !== passwordConfirmation.value) {
    errorMsg.value = t.value.noCoinciden + '.'
    return
  }
  cargando.value = true
  try {
    if (modo.value === 'comprador') {
      fijarPaisEscrito()
      const data = await auth.registrarComprador({
        nombre: nombre.value,
        email: email.value,
        password: password.value,
        password_confirmation: passwordConfirmation.value,
        pais: paisParaGuardar(pais.value)
      })
      $q.notify({ message: data.message, color: 'positive', icon: 'check_circle' })
      router.push(destinoComprador())
      return
    }
    const esVerificador = trabajo.value === 'verificador'
    await auth.solicitarTrabajo({
      trabajo: trabajo.value,
      nombre: nombre.value,
      email: email.value,
      password: password.value,
      password_confirmation: passwordConfirmation.value,
      telefono: telefono.value,
      ...(esVerificador
        ? { acreditacion: acreditacion.value, entidad_verificadora: entidad.value || null }
        : { ci: ci.value, whatsapp: whatsapp.value, direccion: direccion.value })
    })
    // El texto se muestra en el idioma de la pantalla (el del servidor está en español)
    enviada.value = t.value.enviadaTexto
  } catch (err) {
    const porDefecto = modo.value === 'comprador' ? t.value.noSeCreo : t.value.noSeEnvio
    errorMsg.value = err.response?.data?.errors?.pais ? err.response.data.message : mensajeDeError(err, porDefecto, idioma.value)
  } finally {
    cargando.value = false
  }
}
</script>

<style scoped>
.login-wrapper {
  position: relative;
  overflow: hidden;
  /* Alto minimo de la pantalla, pero crece si el formulario es mas largo
     (antes tenia alto fijo y lo de abajo quedaba cortado sin poder bajar) */
  min-height: 100vh;
  padding: 40px 0;
  background: radial-gradient(ellipse at 50% 0%, #241812 0%, #140d09 45%, #050302 100%);
  font-family: 'Poppins', sans-serif;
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
  animation: cardEnter .7s cubic-bezier(.2, .8, .2, 1) both;
}
@keyframes cardEnter {
  from { opacity: 0; transform: translateY(22px) scale(.98); }
  to { opacity: 1; transform: translateY(0) scale(1); }
}

.bean-watermark {
  position: absolute;
  top: -18px;
  right: -18px;
  font-size: 130px;
  color: rgba(212, 166, 47, 0.06);
  transform: rotate(18deg);
  pointer-events: none;
  z-index: 0;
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
.brand-logo {
  width: 190px;
  max-width: 68%;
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

.create-account-link {
  color: #f3dfa0;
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
}
.volver-inicio:hover {
  background: rgba(212, 166, 47, 0.18);
}
.idioma-registro {
  position: absolute;
  top: 14px;
  right: 18px;
  z-index: 2;
}

.login-card--ancha {
  width: 520px;
}
.titulo-paso {
  display: flex;
  align-items: center;
  color: #f3dfa0;
  font-size: 1.15rem;
  font-weight: 600;
  margin-bottom: 4px;
}
.subtitulo-paso {
  color: #c9b79a;
  font-size: .9rem;
  margin-bottom: 16px;
}
.tipos {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}
@media (max-width: 520px) {
  .tipos { grid-template-columns: 1fr; }
}
.tipo {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 6px;
  padding: 18px 16px;
  border-radius: 14px;
  border: 1px solid rgba(212, 166, 47, 0.3);
  background: rgba(212, 166, 47, 0.06);
  color: #e8d9bf;
  font-family: inherit;
  text-align: left;
  cursor: pointer;
  transition: transform .18s ease, border-color .18s ease, background .18s ease;
}
.tipo:hover,
.tipo:focus-visible {
  transform: translateY(-2px);
  border-color: rgba(212, 166, 47, 0.85);
  background: rgba(212, 166, 47, 0.12);
  outline: none;
}
.tipo__icono {
  color: #d4a62f;
}
.tipo__nombre {
  font-weight: 600;
  font-size: 1.02rem;
  color: #f3dfa0;
}
.tipo__texto {
  font-size: .82rem;
  line-height: 1.45;
  color: #c9b79a;
}
.cambiar-tipo {
  padding: 0;
  border: 0;
  background: none;
  color: #c9962f;
  font-family: inherit;
  font-size: .8rem;
  cursor: pointer;
}
.cambiar-tipo:hover {
  text-decoration: underline;
}
.boton-google {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 8px 16px;
  border-radius: 10px;
  border: 1px solid rgba(255, 255, 255, 0.15);
  background: rgba(255, 255, 255, 0.06);
  color: #e8d9bf;
  font-family: inherit;
  font-size: .88rem;
  cursor: pointer;
  transition: background .18s ease, border-color .18s ease;
}
.boton-google:hover {
  background: rgba(255, 255, 255, 0.12);
  border-color: rgba(212, 166, 47, 0.4);
}
.gold-input :deep(.q-field__native),
.gold-input :deep(.q-field__input) {
  color: #fff6e8 !important;
}

@media (prefers-reduced-motion: reduce) {
  .tipo { transition: none; }
  .tipo:hover { transform: none; }
}
.create-account-link:hover {
  text-decoration: underline;
}
/* Enlace con forma de texto (cambia entre cuenta normal y solicitud de trabajo) */
.enlace {
  padding: 0;
  border: 0;
  background: none;
  color: #f3dfa0;
  font-family: inherit;
  cursor: pointer;
}
.enlace:hover,
.enlace:focus-visible {
  text-decoration: underline;
  outline: none;
}
.enviada__icono {
  color: #d4a62f;
  filter: drop-shadow(0 0 12px rgba(212, 166, 47, 0.4));
}
</style>
