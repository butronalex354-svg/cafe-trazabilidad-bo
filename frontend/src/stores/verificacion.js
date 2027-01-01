import { defineStore } from 'pinia'
import { api } from '@/boot/axios'
import { enSilencio } from '@/utils/enVivo'
import { turno } from '@/utils/turno'

// Módulo 6 - Verificación (RF14-17): bandeja de solicitudes del Verificador,
// revisión de evidencia del lote y cambio de estado.
export const useVerificacionStore = defineStore('verificacion', {
  state: () => ({
    solicitudes: [],
    detalle: null,
    cargando: false,
    // Conteo de pendientes para el globito del menu: independiente de
    // "solicitudes", que cambia segun el filtro (Todas/Observados/etc) y por
    // eso no sirve para esto cuando no se esta viendo justo "Pendientes".
    pendientes: 0
  }),

  actions: {
    async cargarSolicitudes (estado = null) {
      const vigente = turno('verificacion.cargarSolicitudes')
      if (!enSilencio()) this.cargando = true
      try {
        const { data } = await api.get('/verificador/solicitudes', { params: estado ? { estado } : {} })
        if (vigente()) this.solicitudes = data
      } finally {
        if (vigente()) this.cargando = false
      }
    },

    async cargarContadorPendientes () {
      const { data } = await api.get('/verificador/solicitudes', { params: { estado: 'pendiente' } })
      this.pendientes = data.length
    },

    async cargarDetalle (id) {
      const vigente = turno('verificacion.cargarDetalle')
      const { data } = await api.get(`/verificador/solicitudes/${id}`)
      if (vigente()) this.detalle = data
      return data
    },

    // resultado: 'sin_deforestacion' | 'con_deforestacion'
    async revisarDeforestacion (parcelaId, resultado) {
      const { data } = await api.put(`/verificador/parcelas/${parcelaId}/deforestacion`, { resultado })
      const parcela = this.detalle?.verificacion?.cosecha?.parcela
      if (parcela && parcela.id === parcelaId) Object.assign(parcela, data.parcela)
      return data
    },

    async resolver (id, { estado, observaciones }) {
      // La huella dice que version del lote se estuvo mirando: si el productor
      // cambio algo mientras tanto, el sistema avisa en vez de aprobar a ciegas
      const huella = this.detalle?.verificacion?.id === id ? this.detalle.huella : undefined
      const { data } = await api.put(`/verificador/solicitudes/${id}`, { estado, observaciones, huella })
      const idx = this.solicitudes.findIndex(s => s.id === id)
      if (idx !== -1) this.solicitudes[idx] = { ...this.solicitudes[idx], ...data.verificacion }
      this.cargarContadorPendientes()
      return data
    }
  }
})
