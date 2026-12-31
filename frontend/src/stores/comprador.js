import { defineStore } from 'pinia'
import { api } from '@/boot/axios'
import { enSilencio } from '@/utils/enVivo'
import { descargarDesdeApi } from '@/utils/descargas'

const COMPRA_ABIERTA = ['pendiente', 'respondido', 'ofertado', 'aceptado']
const MUESTRA_ABIERTA = ['pendiente', 'enviada']

const esMuestra = p => p.tipo === 'muestra'
const abierto = p => (esMuestra(p) ? MUESTRA_ABIERTA : COMPRA_ABIERTA).includes(p.estado)

// Los corazones se mandan de a uno y en orden. Una lista de guardados pedida
// antes del último toque ya no sirve: se descarta y se pide otra vez.
let toques = 0
let enCola = Promise.resolve()
function enOrden (pedir) {
  toques++
  const turno = enCola.then(pedir)
  enCola = turno.catch(() => {})
  return turno
}

// Lo del comprador (cliente): sus pedidos y muestras, sus compras (los lotes
// que se le vendieron, con su envío y documentos), los cafés que guardó con el
// corazón, quién los cultiva y sus avisos de café nuevo.
export const useCompradorStore = defineStore('comprador', {
  state: () => ({
    pedidos: [],
    compras: [],
    avisos: [],
    guardados: [],
    productores: [],
    cargandoPedidos: false,
    cargandoCompras: false,
    cargandoAvisos: false,
    cargandoGuardados: false,
    cargandoProductores: false
  }),

  getters: {
    // Para marcar en el catálogo los lotes que ya pidió y siguen en curso
    codigosPedidos: (state) => new Set(
      state.pedidos.filter(p => !esMuestra(p) && abierto(p)).map(p => p.lote?.codigo)
    ),
    codigosMuestras: (state) => new Set(
      state.pedidos.filter(p => esMuestra(p) && abierto(p)).map(p => p.lote?.codigo)
    ),
    codigosGuardados: (state) => new Set(state.guardados.map(l => l.codigo)),
    pedidosAbiertos: (state) => state.pedidos.filter(abierto).length,
    // Ofertas esperando que diga sí o no
    ofertasPorResponder: (state) => state.pedidos.filter(p => p.estado === 'ofertado' && !p.oferta?.vencida).length
  },

  actions: {
    async cargarPedidos () {
      if (!enSilencio()) this.cargandoPedidos = true
      try {
        const { data } = await api.get('/comprador/pedidos')
        this.pedidos = data
      } finally {
        this.cargandoPedidos = false
      }
    },

    // tipo: 'compra' (Me interesa) o 'muestra'
    async pedir (codigo, { tipo = 'compra', cantidadQq = null, mensaje = '', direccion = '' } = {}) {
      const { data } = await api.post('/comprador/pedidos', {
        codigo,
        tipo,
        cantidad_qq: tipo === 'compra' ? (cantidadQq || null) : null,
        direccion_envio: tipo === 'muestra' ? (direccion || null) : null,
        mensaje: mensaje || null
      })
      this.pedidos.unshift(data.pedido)
      return data
    },

    reemplazarPedido (pedido) {
      const i = this.pedidos.findIndex(x => x.id === pedido.id)
      if (i >= 0) this.pedidos.splice(i, 1, pedido)
    },

    async aceptar (id) {
      const { data } = await api.put(`/comprador/pedidos/${id}/aceptar`)
      this.reemplazarPedido(data.pedido)
      return data
    },

    async cancelar (id, motivo = '') {
      const { data } = await api.put(`/comprador/pedidos/${id}/cancelar`, { motivo: motivo || null })
      const p = this.pedidos.find(x => x.id === id)
      if (p) {
        p.estado = 'cancelado'
        p.motivo_comprador = motivo || null
      }
      return data
    },

    async muestraRecibida (id, puntaje = null, notas = '') {
      const { data } = await api.put(`/comprador/pedidos/${id}/muestra-recibida`, {
        puntaje: puntaje === '' ? null : puntaje,
        notas: notas || null
      })
      this.reemplazarPedido(data.pedido)
      return data
    },

    async cargarCompras () {
      if (!enSilencio()) this.cargandoCompras = true
      try {
        const { data } = await api.get('/comprador/compras')
        this.compras = data
      } finally {
        this.cargandoCompras = false
      }
    },

    // "Ya me llegó": llegada = 'bien' | 'con_problemas'. El envío pasa solo a
    // Entregado; fecha es el día en que llegó (hoy si no se dice).
    // precinto_llegada = 'ok' | 'mal' | 'no_vi'
    async recibido (loteId, { llegada, fecha = null, puntaje = null, comentario = '', sacos_recibidos = null, precinto_llegada = null }) {
      const { data } = await api.put(`/comprador/compras/${loteId}/recibido`, {
        llegada,
        fecha: fecha || null,
        puntaje: puntaje === '' ? null : puntaje,
        comentario: comentario || null,
        sacos_recibidos,
        precinto_llegada
      })
      await this.cargarCompras()
      return data
    },

    // "Me equivoqué, todavía no llegó" (hasta 2 días después)
    async deshacerRecibido (loteId) {
      const { data } = await api.delete(`/comprador/compras/${loteId}/recibido`)
      await this.cargarCompras()
      return data
    },

    async reclamar (loteId, mensaje) {
      const { data } = await api.post(`/comprador/compras/${loteId}/reclamos`, { mensaje })
      await this.cargarCompras()
      return data
    },

    descargarDocumento (loteId, documento) {
      return descargarDesdeApi(`/comprador/compras/${loteId}/documentos/${documento.id}`, documento.nombre_archivo || 'documento')
    },

    // Ubicación de la parcela en GeoJSON (para la declaración EUDR)
    descargarParcela (lote) {
      return descargarDesdeApi(`/comprador/compras/${lote.id}/parcela`, `parcela-${lote.codigo_trazabilidad}.geojson`)
    },

    async cargarGuardados () {
      if (!enSilencio()) this.cargandoGuardados = true
      try {
        let alPedir, lista
        do {
          // Primero se anota y después se espera: así un toque en el medio también cuenta
          alPedir = toques
          await enCola
          lista = (await api.get('/comprador/guardados')).data
        } while (alPedir !== toques)
        this.guardados = lista
      } finally {
        this.cargandoGuardados = false
      }
    },

    // El corazón: se marca al instante y, si el servidor dice que no, vuelve como estaba
    async guardar (codigo, lote = null) {
      const poner = l => { this.guardados = [l, ...this.guardados.filter(x => x.codigo !== codigo)] }
      if (lote) poner(lote)
      try {
        const { data } = await enOrden(() => api.post('/comprador/guardados', { codigo }))
        if (!lote) poner(data.lote)
        return data
      } catch (err) {
        this.guardados = this.guardados.filter(l => l.codigo !== codigo)
        throw err
      }
    },

    async quitarGuardado (codigo) {
      const lugar = this.guardados.findIndex(l => l.codigo === codigo)
      const quitado = this.guardados[lugar]
      this.guardados = this.guardados.filter(l => l.codigo !== codigo)
      try {
        const { data } = await enOrden(() => api.delete(`/comprador/guardados/${encodeURIComponent(codigo)}`))
        return data
      } catch (err) {
        if (quitado) this.guardados = [...this.guardados.slice(0, lugar), quitado, ...this.guardados.slice(lugar)]
        throw err
      }
    },

    async cargarProductores () {
      if (!enSilencio()) this.cargandoProductores = true
      try {
        const { data } = await api.get('/comprador/productores')
        this.productores = data
      } finally {
        this.cargandoProductores = false
      }
    },

    async cargarAvisos () {
      if (!enSilencio()) this.cargandoAvisos = true
      try {
        const { data } = await api.get('/comprador/avisos')
        this.avisos = data
      } finally {
        this.cargandoAvisos = false
      }
    },

    async crearAviso (filtros) {
      const { data } = await api.post('/comprador/avisos', filtros)
      this.avisos.unshift(data.aviso)
      return data
    },

    async cambiarAviso (id, filtros) {
      const { data } = await api.put(`/comprador/avisos/${id}`, filtros)
      const i = this.avisos.findIndex(a => a.id === id)
      if (i >= 0) this.avisos.splice(i, 1, data.aviso)
      return data
    },

    async borrarAviso (id) {
      const { data } = await api.delete(`/comprador/avisos/${id}`)
      this.avisos = this.avisos.filter(a => a.id !== id)
      return data
    },

    // El idioma de sus correos y de su campana
    guardarIdioma (idioma) {
      return api.put('/comprador/idioma', { idioma }).catch(() => {})
    }
  }
})
