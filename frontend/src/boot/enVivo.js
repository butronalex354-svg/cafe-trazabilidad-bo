import { boot } from 'quasar/wrappers'
import { iniciarEnVivo } from '@/utils/enVivo'

// El sistema se pone al día solo: datos nuevos y versión nueva (ver utils/enVivo.js)
export default boot(({ router }) => {
  iniciarEnVivo(router)
})
