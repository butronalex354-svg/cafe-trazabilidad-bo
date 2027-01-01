import { defineStore } from 'pinia'
import { api } from '@/boot/axios'
import { enSilencio } from '@/utils/enVivo'
import { turno } from '@/utils/turno'

// Módulo 2 - Monitoreo (RF04-05): clima por parcela y observaciones del cultivo.
export const useMonitoreoStore = defineStore('monitoreo', {
  state: () => ({
    clima: null,
    cargandoClima: false,
    recomendaciones: [],
    cargandoRecomendaciones: false,
    observaciones: [],
    cargandoObservaciones: false
  }),

  actions: {
    async cargarClima (parcelaId) {
      const vigente = turno('monitoreo.cargarClima')
      if (!enSilencio()) this.cargandoClima = true
      this.clima = null
      try {
        const { data } = await api.get(`/parcelas/${parcelaId}/clima`)
        if (vigente()) this.clima = data
        return data
      } finally {
        if (vigente()) this.cargandoClima = false
      }
    },

    // Recomendaciones de manejo del cultivo: combina suelo, clima y el
    // ultimo diagnostico de IA de la parcela (ver RecomendacionController).
    async cargarRecomendaciones (parcelaId) {
      const vigente = turno('monitoreo.cargarRecomendaciones')
      if (!enSilencio()) this.cargandoRecomendaciones = true
      this.recomendaciones = []
      try {
        const { data } = await api.get(`/parcelas/${parcelaId}/recomendaciones`)
        if (vigente()) this.recomendaciones = data.recomendaciones
        return data
      } finally {
        if (vigente()) this.cargandoRecomendaciones = false
      }
    },

    async cargarObservaciones (parcelaId = null) {
      const vigente = turno('monitoreo.cargarObservaciones')
      if (!enSilencio()) this.cargandoObservaciones = true
      try {
        const { data } = await api.get('/observaciones', { params: parcelaId ? { parcela_id: parcelaId } : {} })
        if (vigente()) this.observaciones = data
      } finally {
        if (vigente()) this.cargandoObservaciones = false
      }
    },

    async crearObservacion ({ parcela_id, fecha, nota, foto }) {
      const formData = new FormData()
      formData.append('parcela_id', parcela_id)
      formData.append('fecha', fecha)
      formData.append('nota', nota)
      if (foto) formData.append('foto', foto)

      const { data } = await api.post('/observaciones', formData, {
        headers: { 'Content-Type': 'multipart/form-data' }
      })
      this.observaciones.unshift(data)
      return data
    },

    async actualizarObservacion (id, { fecha, nota, foto }) {
      const formData = new FormData()
      formData.append('_method', 'PUT') // PHP no lee archivos en peticiones PUT: se "disfraza" de POST
      formData.append('fecha', fecha)
      formData.append('nota', nota)
      if (foto) formData.append('foto', foto)

      const { data } = await api.post(`/observaciones/${id}`, formData, {
        headers: { 'Content-Type': 'multipart/form-data' }
      })
      const indice = this.observaciones.findIndex(o => o.id === id)
      if (indice !== -1) this.observaciones[indice] = { ...this.observaciones[indice], ...data }
      return data
    },

    async eliminarObservacion (id) {
      await api.delete(`/observaciones/${id}`)
      this.observaciones = this.observaciones.filter(o => o.id !== id)
    }
  }
})
