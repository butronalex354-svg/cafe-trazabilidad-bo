import { defineStore } from 'pinia'
import { api } from '@/boot/axios'
import { enSilencio } from '@/utils/enVivo'
import { turno } from '@/utils/turno'

// Módulo 6 - Inventario (RF13): stock disponible por lote y su estado
// (en proceso -> terminado -> exportado).
export const useInventarioStore = defineStore('inventario', {
  state: () => ({
    inventario: [],
    cargando: false
  }),

  actions: {
    async cargarInventario ({ parcelaId = null, estado = null } = {}) {
      const vigente = turno('inventario.cargarInventario')
      if (!enSilencio()) this.cargando = true
      try {
        const params = {}
        if (parcelaId) params.parcela_id = parcelaId
        if (estado) params.estado = estado
        const { data } = await api.get('/inventario', { params })
        if (vigente()) this.inventario = data
      } finally {
        if (vigente()) this.cargando = false
      }
    },

    async cambiarEstado (id, estado) {
      const { data } = await api.put(`/inventario/${id}`, { estado })
      const indice = this.inventario.findIndex(i => i.id === id)
      if (indice !== -1) this.inventario[indice] = { ...this.inventario[indice], ...data }
      return data
    },

    async definirLimites (id, { stockMinimo, stockMaximo }) {
      const { data } = await api.put(`/inventario/${id}/limites`, { stock_minimo: stockMinimo, stock_maximo: stockMaximo })
      const indice = this.inventario.findIndex(i => i.id === id)
      if (indice !== -1) this.inventario[indice] = { ...this.inventario[indice], ...data }
      return data
    },

    async registrarSalida (id, cantidad) {
      const { data } = await api.post(`/inventario/${id}/salida`, { cantidad })
      const indice = this.inventario.findIndex(i => i.id === id)
      if (indice !== -1) this.inventario[indice] = { ...this.inventario[indice], ...data }
      return data
    }
  }
})
