import { boot } from 'quasar/wrappers'
import { iniciarEnVivo } from '@/utils/enVivo'
import { useAuthStore } from '@/stores/auth'

// El sistema se pone al día solo: datos nuevos y versión nueva (ver utils/enVivo.js)
export default boot(({ router }) => {
  iniciarEnVivo(router)
  // (key es null cuando se borra todo lo guardado)
  window.addEventListener('storage', (e) => {
    if (e.key === 'token' || e.key === null) useAuthStore().seguirOtraPestana()
  })
})
