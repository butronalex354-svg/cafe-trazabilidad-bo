import { defineStore } from 'pinia'
import { api } from '@/boot/axios'
import { enSilencio } from '@/utils/enVivo'
import { descargarDesdeApi } from '@/utils/descargas'

const COMPRA_ABIERTA = ['pendiente', 'respondido', 'ofertado', 'aceptado']
const MUESTRA_ABIERTA = ['pendiente', 'enviada']

const esMuestra = p => p.tipo === 'muestra'
const abierto = p => (esMuestra(p) ? MUESTRA_ABIERTA : COMPRA_ABIERTA).includes(p.estado)

// Lo del comprador (cliente): sus pedidos y muestras, sus compras (los lotes
// que se le vendieron, con su envío y documentos) y sus avisos de café nuevo.
export const useCompradorStore = defineStore('comprador', {
  state: () => ({
    pedidos: [],
    compras: [],
    avisos: [],
    cargandoPedidos: false,
    cargandoCompras: false
  }),

  getters: {
    // Para marcar en el catálogo los lotes que ya pidió y siguen en curso
    codigosPedidos: (state) => new Set(
      state.pedidos.filter(p => !esMuestra(p) && abierto(p)).map(p => p.lote?.codigo)
    ),
    codigosMuestras: (state) => new Set(
      state.pedidos.filter(p => esMuestra(p) && abierto(p)).map(p => p.lote?.codigo)
    ),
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

    // "Lo recibí": llegada = 'bien' | 'con_problemas'
    async recibido (loteId, { llegada, puntaje = null, comentario = '' }) {
      const { data } = await api.put(`/comprador/compras/${loteId}/recibido`, {
        llegada,
        puntaje: puntaje === '' ? null : puntaje,
        comentario: comentario || null
      })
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

    async cargarAvisos () {
      const { data } = await api.get('/comprador/avisos')
      this.avisos = data
      return data
    },

    async crearAviso (filtros) {
      const { data } = await api.post('/comprador/avisos', filtros)
      this.avisos.unshift(data.aviso)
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
