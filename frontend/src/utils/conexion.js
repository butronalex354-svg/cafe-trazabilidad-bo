// Cuando falla el internet (o el servidor), la pantalla no puede decir
// "Todavía no tienes parcelas": es mentira y asusta. Aquí se anota qué pedidos
// de la pantalla abierta fallaron; MainLayout lo muestra con "Reintentar" y,
// cuando vuelve la conexión, la pantalla se carga de nuevo sola.
import { computed, reactive } from 'vue'

// Lo que se pregunta cada rato por detrás: si falla, a la pantalla no le falta nada
const DE_FONDO = /\/(cambios|notificaciones|configuracion|me\/resumen)$/

const fallidos = reactive(new Set())
const estado = reactive({ llegoAlgo: false })

const esDePantalla = (config) => (config?.method || 'get') === 'get' && !DE_FONDO.test(config?.url || '')

export const sinConexion = computed(() => fallidos.size > 0)
// No llegó nada: se tapa la pantalla. Si llegó una parte, alcanza con un aviso
export const sinNada = computed(() => fallidos.size > 0 && !estado.llegoAlgo)

export function anotarRespuesta (config) {
  if (!esDePantalla(config)) return
  estado.llegoAlgo = true
  fallidos.delete(config.url)
}

export function anotarFalla (error) {
  const codigo = error.response?.status
  // (un 403, 404 o 422 es una respuesta: de eso avisa cada pantalla)
  if (error.code === 'ERR_CANCELED' || (codigo && codigo < 500) || !esDePantalla(error.config)) return
  fallidos.add(error.config?.url)
}

// Al cambiar de pantalla o al volver a cargarla
export function empezarPantalla () {
  fallidos.clear()
  estado.llegoAlgo = false
}
