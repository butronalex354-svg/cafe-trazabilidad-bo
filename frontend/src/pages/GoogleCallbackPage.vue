<template>
  <div class="callback-wrapper window-height window-width flex flex-center">
    <q-spinner-dots color="amber" size="3em" />
  </div>
</template>

<script setup>
import { onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { useAuthStore } from '@/stores/auth'
import { usarInicioGoogle } from '@/utils/inicioGoogle'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const $q = useQuasar()

onMounted(async () => {
  const token = route.query.token
  const empezoAqui = usarInicioGoogle()

  if (!token || !empezoAqui) {
    router.replace(token ? '/login?google_error=fallo' : '/login')
    return
  }

  try {
    const user = await auth.loginConToken(token)
    router.replace(`/${user.rol}`)
    if (route.query.clave === 'vieja') {
      $q.notify({ type: 'info', timeout: 12000, message: 'Ahora entras con Google. Por seguridad, la contraseña que tenía esta cuenta ya no sirve: si quieres otra, créala en Ajustes.', actions: [{ label: 'Entendido', color: 'white' }] })
    }
  } catch {
    router.replace('/login')
  }
})
</script>

<style scoped>
.callback-wrapper {
  background: radial-gradient(ellipse at 50% 0%, #241812 0%, #140d09 45%, #050302 100%);
}
</style>
