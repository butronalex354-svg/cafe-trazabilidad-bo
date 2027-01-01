import { defineStore, getActivePinia } from 'pinia'
import { api } from '@/boot/axios'
import { getToken, getUser, setAuth, clearAuth, updateStoredUser } from '@/utils/authStorage'

// Lo que se cargo para una cuenta (parcelas, pedidos, clientes...) se borra de
// la memoria al salir o al entrar: en un celular prestado, la persona
// siguiente no puede ver nada de la anterior.
function olvidarLoCargado () {
  getActivePinia()?._s.forEach((store) => { if (store.$id !== 'auth') store.$reset() })
}

export const useAuthStore = defineStore('auth', {
  state: () => ({
    token: getToken(),
    user: getUser(),
    // Panel de Ajustes: datos de la cuenta, "tu trabajo" y lo que falta anotar
    resumenCuenta: null
  }),

  getters: {
    isAuthenticated: (state) => !!state.token,
    rol: (state) => state.user?.rol || null,
    // Lo que la persona todavia no anoto (celular; el verificador ademas su
    // entidad y acreditacion). Mientras falte algo, el sistema le avisa.
    datosFaltantes: (state) => state.resumenCuenta?.faltantes || []
  },

  actions: {
    entrar (token, user, remember) {
      olvidarLoCargado()
      this.token = token
      this.user = user
      this.resumenCuenta = null
      setAuth(token, user, remember)
    },

    // Otra pestaña de este navegador entro o salio: esta hace lo mismo
    seguirOtraPestana () {
      if (getToken() === this.token) return
      if (this.token) return window.location.reload()
      this.token = getToken()
      this.user = getUser()
    },

    async login (email, password, remember = true) {
      const { data } = await api.post('/login', { email, password })
      this.entrar(data.token, data.user, remember)
      return data.user
    },

    // Login con Google: el backend ya genero el token (via redirect de
    // pagina completa) y lo entrega por la URL -- aca solo falta guardarlo
    // y pedir los datos del usuario, ya que /auth/google/callback no
    // devuelve JSON (es un redirect, no una llamada axios).
    async loginConToken (token, remember = true) {
      const { data: user } = await api.get('/me', {
        headers: { Authorization: `Bearer ${token}` }
      })
      this.entrar(token, user, remember)
      return user
    },

    async register (nombre, email, password, passwordConfirmation, datosProductor = {}) {
      // La cuenta queda "pendiente" hasta que el Administrador la aprueba,
      // asi que el registro ya NO entrega token ni inicia sesion sola.
      const { data } = await api.post('/register', {
        nombre,
        email,
        password,
        password_confirmation: passwordConfirmation,
        ci: datosProductor.ci,
        telefono: datosProductor.telefono,
        whatsapp: datosProductor.whatsapp,
        direccion: datosProductor.direccion
      })
      return data.message
    },

    // Solicitud de trabajo (productor o verificador): queda pendiente hasta
    // que el Administrador la acepta, asi que no entrega token.
    async solicitarTrabajo (datos) {
      const { data } = await api.post('/register', datos)
      return data.message
    },

    // El comprador entra al momento: el registro ya devuelve su token
    async registrarComprador (datos) {
      const { data } = await api.post('/register', { ...datos, tipo: 'comprador' })
      this.entrar(data.token, data.user, true)
      return data
    },

    async cargarResumen () {
      const { data } = await api.get('/me/resumen')
      this.resumenCuenta = data
      // el comprador trae también el idioma de su cuenta
      this.guardarUsuario(data.user && data.trabajo?.idioma ? { ...data.user, idioma: data.trabajo.idioma } : data.user)
      return data
    },

    // Datos frescos de la cuenta (por ejemplo desde el panel de Ajustes)
    guardarUsuario (user) {
      if (!user) return
      // si los datos nuevos no traen el idioma, se conserva el que había
      if (user.idioma === undefined && this.user?.id === user.id && this.user?.idioma) user = { ...user, idioma: this.user.idioma }
      this.user = user
      updateStoredUser(user)
    },

    // El correo no se manda: es con el que entra y no se cambia
    async actualizarCuenta (nombre, datosExtra = {}) {
      const { data } = await api.put('/me', { nombre, ...datosExtra })
      this.user = data.user
      updateStoredUser(data.user)
      return data.user
    },

    async actualizarPreferencias (notificarPlagas, notificarStock) {
      const { data } = await api.put('/me/preferencias', {
        notificar_plagas: notificarPlagas,
        notificar_stock: notificarStock
      })
      this.user = data.user
      updateStoredUser(data.user)
      return data.user
    },

    async cambiarPassword (passwordActual, passwordNueva, passwordNuevaConfirmation) {
      const { data } = await api.put('/me/password', {
        password_actual: passwordActual,
        password_nueva: passwordNueva,
        password_nueva_confirmation: passwordNuevaConfirmation
      })
      // Si tenia contraseña temporal, ya no: puede usar todo el sistema
      if (this.user?.debe_cambiar_password) {
        this.user = { ...this.user, debe_cambiar_password: false }
        updateStoredUser(this.user)
      }
      return data.message
    },

    async logout () {
      try {
        await api.post('/logout')
      } catch {
        // si el token ya no es valido, igual limpiamos localmente
      }
      this.token = null
      this.user = null
      this.resumenCuenta = null
      clearAuth()
      olvidarLoCargado()
    }
  }
})
