<template>
  <!-- Pantalla obligatoria cuando la cuenta tiene una contraseña TEMPORAL
       (la puso el Administrador al crearla o al restablecerla): hay que crear
       la propia antes de usar el sistema. Mismo estilo que el login. -->
  <div class="cambio-wrapper">
    <AnimatedCafeBackground />
    <div class="cambio-card">
      <div class="text-center">
        <img :src="logoCafeAndino" alt="Café Andino" class="cambio-logo" />
      </div>
      <h1 class="cambio-titulo">Crea tu propia contraseña</h1>
      <p class="cambio-texto">
        Hola{{ auth.user?.nombre ? ', ' + auth.user.nombre : '' }}. Entraste con una contraseña
        <b>temporal</b>. Para cuidar tu cuenta, crea una que solo tú conozcas.
      </p>

      <q-form class="q-gutter-md q-mt-md" @submit.prevent="guardar">
        <div>
          <div class="field-label">CONTRASEÑA NUEVA</div>
          <q-input
            v-model="nueva"
            :type="ver ? 'text' : 'password'"
            autocomplete="new-password"
            placeholder="Mínimo 8, con letras y números"
            dense
            borderless
            dark
            class="gold-input"
            :rules="[reglaPassword]"
            lazy-rules
          >
            <template v-slot:append>
              <q-icon :name="ver ? 'visibility' : 'visibility_off'" color="amber-4" class="cursor-pointer" @click="ver = !ver" />
            </template>
          </q-input>
        </div>
        <div>
          <div class="field-label">REPÍTELA</div>
          <q-input
            v-model="confirmacion"
            :type="verConfirmacion ? 'text' : 'password'"
            autocomplete="new-password"
            placeholder="La misma de arriba"
            dense
            borderless
            dark
            class="gold-input"
            :rules="[v => v === nueva || 'No coincide con la de arriba']"
            lazy-rules
          >
            <template v-slot:append>
              <q-icon :name="verConfirmacion ? 'visibility' : 'visibility_off'" color="amber-4" class="cursor-pointer" @click="verConfirmacion = !verConfirmacion" />
            </template>
          </q-input>
        </div>

        <div v-if="error" class="text-negative text-caption">{{ error }}</div>

        <q-btn type="submit" label="Guardar y entrar" class="full-width text-weight-bold boton-guardar" unelevated :loading="guardando" />
      </q-form>

      <div class="text-center q-mt-md">
        <span class="text-caption salir" @click="salir">Cerrar sesión</span>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { useAuthStore } from '@/stores/auth'
import { reglaPassword, passwordValida, MENSAJE_PASSWORD, mensajeDeError } from '@/utils/validacionPassword'
import logoCafeAndino from '@/assets/logo-cafe-andino.png'
import AnimatedCafeBackground from '@/components/AnimatedCafeBackground.vue'

const auth = useAuthStore()
const router = useRouter()
const $q = useQuasar()

const nueva = ref('')
const confirmacion = ref('')
const ver = ref(false)
const verConfirmacion = ref(false)
const guardando = ref(false)
const error = ref('')

async function guardar () {
  error.value = ''
  if (!passwordValida(nueva.value)) { error.value = MENSAJE_PASSWORD + '.'; return }
  if (nueva.value !== confirmacion.value) { error.value = 'Las dos contraseñas no coinciden.'; return }
  guardando.value = true
  try {
    // con contraseña temporal el servidor no pide la actual
    await auth.cambiarPassword('', nueva.value, confirmacion.value)
    $q.notify({ type: 'positive', message: 'Listo, tu contraseña quedó guardada. ¡Bienvenido!' })
    router.push(`/${auth.rol}`)
  } catch (err) {
    error.value = mensajeDeError(err, 'No se pudo guardar la contraseña.')
  } finally {
    guardando.value = false
  }
}

async function salir () {
  await auth.logout()
  router.push('/login')
}
</script>

<style scoped>
.cambio-wrapper {
  position: relative;
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 32px 16px;
  overflow: hidden;
  overflow: clip;
  background: radial-gradient(ellipse at 50% 0%, #241812 0%, #140d09 45%, #050302 100%);
  font-family: 'Poppins', sans-serif;
}
.cambio-card {
  position: relative;
  z-index: 1;
  width: 400px;
  max-width: 100%;
  padding: 32px 28px;
  border-radius: 18px;
  background: rgba(20, 14, 10, 0.55);
  border: 1px solid rgba(212, 166, 47, 0.3);
  backdrop-filter: blur(10px);
  -webkit-backdrop-filter: blur(10px);
  box-shadow: 0 0 40px rgba(212, 166, 47, 0.12), 0 20px 60px rgba(0, 0, 0, 0.6);
  animation: entrar .6s cubic-bezier(.2, .8, .2, 1) both;
}
@keyframes entrar {
  from { opacity: 0; transform: translateY(30px) scale(.96); }
}
.cambio-logo {
  width: 150px;
  max-width: 60%;
  filter: brightness(1.1) contrast(1.1) saturate(1.15) drop-shadow(0 0 10px rgba(255, 200, 120, 0.28));
}
.cambio-titulo {
  margin: 12px 0 8px;
  font-size: 1.4rem;
  line-height: 1.3;
  font-weight: 700;
  text-align: center;
  color: #f3dfa0;
}
.cambio-texto {
  margin: 0;
  color: #c9b79a;
  font-size: .9rem;
  line-height: 1.5;
  text-align: center;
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
.boton-guardar {
  background: linear-gradient(135deg, #d4a62f, #6a5318);
  color: #1a1108;
  height: 46px;
  border-radius: 10px;
  box-shadow: 0 0 20px rgba(212, 166, 47, 0.35);
}
.salir {
  color: #c9962f;
  cursor: pointer;
}
.salir:hover {
  text-decoration: underline;
}
</style>
