import { defineRouter } from '#q-app'
import {
  createMemoryHistory,
  createRouter,
  createWebHashHistory,
  createWebHistory,
} from 'vue-router'

import routes from './routes.js'
import { clearAuth, getToken, getUser } from '@/utils/authStorage'

/*
 * If not building with SSR mode, you can
 * directly export the Router instantiation;
 *
 * The function below can be async too; either use
 * async/await or return a Promise which resolves
 * with the Router instance.
 */

export default defineRouter((/* { store, ssrContext } */) => {
  const createHistory = import.meta.env.QUASAR_SERVER
    ? createMemoryHistory
    : (import.meta.env.QUASAR_VUE_ROUTER_MODE === 'history' ? createWebHistory : createWebHashHistory)

  const Router = createRouter({
    scrollBehavior: () => ({ left: 0, top: 0 }),
    routes,

    // Leave this as is and make changes in quasar.conf.js instead!
    // quasar.conf.js -> build -> vueRouterMode
    // quasar.conf.js -> build -> publicPath
    history: createHistory(import.meta.env.QUASAR_VUE_ROUTER_BASE)
  })

  Router.beforeEach((to) => {
    let token = getToken()
    const user = getUser()

    // Lo guardado en el navegador se daño (hay sesion pero no se sabe de
    // quien): se empieza de nuevo, en vez de quedar atrapado en "no existe"
    if (token && !user?.rol) {
      clearAuth()
      token = null
    }

    // El inicio publico: con sesion se va directo a su panel (como en AutoMaster)
    if (to.meta.inicio && token && user?.rol) {
      return `/${user.rol}`
    }

    // Sin sesion: al login, y despues de entrar vuelve a donde queria ir
    if (to.meta.requiresAuth && !token) {
      return { path: '/login', query: { redirect: to.fullPath } }
    }

    // Contraseña temporal: no se puede ir a ninguna otra parte hasta crear
    // la propia (el servidor tambien lo bloquea). Y sin temporal, esa
    // pantalla no tiene sentido.
    if (token && user?.debe_cambiar_password && to.path !== '/cambiar-contrasena') {
      return '/cambiar-contrasena'
    }
    if (to.path === '/cambiar-contrasena' && token && !user?.debe_cambiar_password) {
      return `/${user?.rol}`
    }

    if (to.meta.requiresAuth && to.meta.rol && user?.rol !== to.meta.rol) {
      return '/login'
    }

    if ((to.path === '/login' || to.path === '/registro') && token) {
      return `/${user?.rol}`
    }

    return true
  })

  return Router
})
