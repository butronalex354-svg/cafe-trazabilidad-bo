import { boot } from 'quasar/wrappers'
import axios from 'axios'
import { getToken, getUser, clearAuth, updateStoredUser } from '@/utils/authStorage'
import { BACKEND_URL } from '@/utils/backend'
import { idioma } from '@/utils/idioma'
import { anotarFalla, anotarRespuesta } from '@/utils/conexion'

const api = axios.create({ baseURL: `${BACKEND_URL}/api` })

api.interceptors.request.use((config) => {
  const token = getToken()
  if (token && !config.headers.Authorization) {
    config.headers.Authorization = `Bearer ${token}`
    config.conSesion = token
  }
  // El servidor contesta al comprador en el idioma de su pantalla
  config.headers['X-Idioma'] = idioma.value
  return config
})

// Si el backend responde 401 a una peticion que SI llevaba token, la sesion ya
// no sirve (token vencido, o el Administrador desactivo la cuenta): se limpia y
// se vuelve al login con un aviso. El 401 de /login con contraseña incorrecta no
// entra aca porque esa peticion no lleva token.
let cerrandoSesion = false

// La respuesta llego cuando esa persona ya habia salido (o entro otra): no se
// usa. Ni se muestran datos de la cuenta anterior, ni se cierra la nueva.
const deOtraSesion = (config) => !!config?.conSesion && config.conSesion !== getToken()

api.interceptors.response.use(
  (response) => {
    if (deOtraSesion(response.config)) return Promise.reject(new axios.CanceledError('La sesion cambio'))
    anotarRespuesta(response.config)
    return response
  },
  (error) => {
    if (deOtraSesion(error.config)) return Promise.reject(error)
    anotarFalla(error)
    const llevabaToken = !!error.config?.headers?.Authorization
    if (error.response?.status === 401 && llevabaToken && !cerrandoSesion) {
      cerrandoSesion = true
      clearAuth()
      window.location.hash = '#/login?sesion=cerrada'
      window.location.reload()
    }
    // El servidor pide crear la contraseña propia (tenia una temporal)
    if (error.response?.status === 403 && error.response?.data?.debe_cambiar_password && llevabaToken) {
      const usuario = getUser()
      if (usuario && !usuario.debe_cambiar_password) updateStoredUser({ ...usuario, debe_cambiar_password: true })
      if (!window.location.hash.startsWith('#/cambiar-contrasena')) window.location.hash = '#/cambiar-contrasena'
    }
    return Promise.reject(error)
  }
)

export default boot(({ app }) => {
  app.config.globalProperties.$axios = axios
  app.config.globalProperties.$api = api
})

export { api }
