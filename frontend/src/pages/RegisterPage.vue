<template>
  <div class="login-wrapper window-width flex flex-center">
    <AnimatedCafeBackground />

    <div class="login-card">
      <q-icon name="coffee" class="bean-watermark" />
      <div class="text-center q-mb-md">
        <div class="logo-frame">
          <img :src="logoCafeAndino" alt="Café Andino" class="brand-logo" />
        </div>
      </div>

      <q-form @submit.prevent="onSubmit" class="q-gutter-md q-mt-lg">
        <div>
          <div class="field-label">NOMBRE COMPLETO</div>
          <q-input
            v-model="nombre"
            type="text"
            placeholder="Tu nombre completo"
            dense
            borderless
            dark
            class="gold-input"
            :rules="[val => !!val || 'El nombre es obligatorio']"
          />
        </div>

        <div>
          <div class="field-label">CORREO ELECTRÓNICO</div>
          <q-input
            v-model="email"
            type="email"
            autocomplete="off"
            placeholder="usuario@cafe.bo"
            dense
            borderless
            dark
            class="gold-input"
            :rules="[val => !!val || 'El correo es obligatorio']"
          />
        </div>

        <div>
          <div class="field-label">CONTRASEÑA</div>
          <q-input
            v-model="password"
            :type="showPassword ? 'text' : 'password'"
            autocomplete="new-password"
            placeholder="Crea una contraseña"
            dense
            borderless
            dark
            class="gold-input"
            :rules="[reglaPassword]"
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
          <div class="field-label">CONFIRMAR CONTRASEÑA</div>
          <q-input
            v-model="passwordConfirmation"
            :type="showPasswordConfirmation ? 'text' : 'password'"
            autocomplete="new-password"
            placeholder="Repite tu contraseña"
            dense
            borderless
            dark
            class="gold-input"
            :rules="[val => val === password || 'Las contraseñas no coinciden']"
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
              :rules="[val => !!val || 'El CI es obligatorio']"
            />
          </div>
          <div class="col-6">
            <div class="field-label">TELÉFONO</div>
            <q-input
              v-model="telefono"
              type="tel"
              placeholder="70000000"
              dense
              borderless
              dark
              class="gold-input"
              :rules="[val => !!val || 'El teléfono es obligatorio']"
            />
          </div>
        </div>

        <div>
          <div class="field-label">WHATSAPP <span class="text-grey-6">(si es distinto al teléfono)</span></div>
          <q-input
            v-model="whatsapp"
            type="tel"
            placeholder="70000000"
            dense
            borderless
            dark
            class="gold-input"
          />
        </div>

        <div>
          <div class="field-label">DIRECCIÓN</div>
          <q-input
            v-model="direccion"
            type="text"
            placeholder="Comunidad / municipio / provincia"
            dense
            borderless
            dark
            class="gold-input"
            :rules="[val => !!val || 'La dirección es obligatoria']"
          />
        </div>

        <div v-if="errorMsg" class="text-negative text-caption">{{ errorMsg }}</div>

        <q-btn
          type="submit"
          label="Crear cuenta"
          class="full-width text-weight-bold sign-in-btn"
          unelevated
          :loading="cargando"
        />
      </q-form>

      <div class="text-center q-mt-md">
        <span class="text-caption text-grey-5">¿Ya tienes cuenta? </span>
        <span class="text-caption create-account-link cursor-pointer" @click="router.push('/login')">Inicia sesión</span>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { useAuthStore } from '@/stores/auth'
import { reglaPassword, mensajeDeError } from '@/utils/validacionPassword'
import logoCafeAndino from '@/assets/logo-cafe-andino.png'
import AnimatedCafeBackground from '@/components/AnimatedCafeBackground.vue'

const router = useRouter()
const auth = useAuthStore()
const $q = useQuasar()

const nombre = ref('')
const email = ref('')
const password = ref('')
const passwordConfirmation = ref('')
const ci = ref('')
const telefono = ref('')
const whatsapp = ref('')
const direccion = ref('')
const showPassword = ref(false)
const showPasswordConfirmation = ref(false)
const errorMsg = ref('')
const cargando = ref(false)

async function onSubmit () {
  errorMsg.value = ''
  if (password.value !== passwordConfirmation.value) {
    errorMsg.value = 'Las contraseñas no coinciden.'
    return
  }
  cargando.value = true
  try {
    const mensaje = await auth.register(nombre.value, email.value, password.value, passwordConfirmation.value, {
      ci: ci.value,
      telefono: telefono.value,
      whatsapp: whatsapp.value,
      direccion: direccion.value
    })
    $q.notify({ message: mensaje || 'Cuenta creada. Espera la aprobación de un administrador.', color: 'positive', icon: 'check_circle', timeout: 6000 })
    router.push('/login')
  } catch (err) {
    errorMsg.value = mensajeDeError(err, 'No se pudo crear la cuenta.')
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
.create-account-link:hover {
  text-decoration: underline;
}
</style>
