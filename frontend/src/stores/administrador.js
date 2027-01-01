import { defineStore } from 'pinia'
import { api } from '@/boot/axios'
import { enSilencio } from '@/utils/enVivo'
import { aFormData, descargarDesdeApi } from '@/utils/descargas'
import { turno } from '@/utils/turno'

// Panel del Administrador: aprobacion de cuentas (RF25) y reportes
// generales de supervision del sistema.
export const useAdministradorStore = defineStore('administrador', {
  state: () => ({
    usuarios: [],
    reportes: null,
    auditoria: [],
    auditoriaTotal: 0,
    auditoriaHayMas: false,
    auditoriaPagina: 1,
    cargandoAuditoria: false,
    lotesParaExportar: [],
    lotesExportados: [],
    reclamos: [],
    // Pedidos de los compradores ("Me interesa este café") y sus cuentas
    pedidos: [],
    pedidosPendientes: 0,
    compradores: [],
    resultadosBusqueda: [],
    cargando: false
  }),

  getters: {
    cuentasPendientes: (state) => state.usuarios.filter(u => u.estado === 'pendiente'),
    reclamosPendientes: (state) => state.reclamos.filter(r => r.estado === 'pendiente').length
  },

  actions: {
    async cargarUsuarios ({ rol = null, estado = null } = {}) {
      const vigente = turno('administrador.cargarUsuarios')
      if (!enSilencio()) this.cargando = true
      try {
        const params = {}
        if (rol) params.rol = rol
        if (estado) params.estado = estado
        const { data } = await api.get('/administrador/usuarios', { params })
        if (vigente()) this.usuarios = data
      } finally {
        if (vigente()) this.cargando = false
      }
    },

    async aprobarUsuario (id) {
      const { data } = await api.put(`/administrador/usuarios/${id}/aprobar`)
      const indice = this.usuarios.findIndex(u => u.id === id)
      if (indice !== -1) this.usuarios[indice] = { ...this.usuarios[indice], ...data.usuario }
    },

    async rechazarUsuario (id) {
      const { data } = await api.put(`/administrador/usuarios/${id}/rechazar`)
      const indice = this.usuarios.findIndex(u => u.id === id)
      if (indice !== -1) this.usuarios[indice] = { ...this.usuarios[indice], ...data.usuario }
    },

    async crearUsuario (datos) {
      const { data } = await api.post('/administrador/usuarios', datos)
      this.usuarios.unshift(data.usuario)
      return data.usuario
    },

    async desactivarUsuario (id) {
      const { data } = await api.put(`/administrador/usuarios/${id}/desactivar`)
      const indice = this.usuarios.findIndex(u => u.id === id)
      if (indice !== -1) this.usuarios[indice] = { ...this.usuarios[indice], ...data.usuario }
    },

    // password: la temporal para la persona; passwordAdmin: la del
    // administrador, para confirmar que es el quien lo hace
    async restablecerPassword (id, password, passwordAdmin) {
      await api.put(`/administrador/usuarios/${id}/password`, { password, password_admin: passwordAdmin })
    },

    async cambiarRolUsuario (id, rol) {
      const { data } = await api.put(`/administrador/usuarios/${id}/rol`, { rol })
      const indice = this.usuarios.findIndex(u => u.id === id)
      if (indice !== -1) this.usuarios[indice] = { ...this.usuarios[indice], ...data.usuario }
      return data.message
    },

    async eliminarUsuario (id) {
      await api.delete(`/administrador/usuarios/${id}`)
      this.usuarios = this.usuarios.filter(u => u.id !== id)
    },

    async reactivarUsuario (id) {
      const { data } = await api.put(`/administrador/usuarios/${id}/reactivar`)
      const indice = this.usuarios.findIndex(u => u.id === id)
      if (indice !== -1) this.usuarios[indice] = { ...this.usuarios[indice], ...data.usuario }
    },

    async cargarReportes () {
      const { data } = await api.get('/administrador/reportes')
      this.reportes = data
    },

    // Auditoría de a 20: con "agregar" trae la página siguiente ("Ver más")
    // y la suma a la lista; sin "agregar" empieza de nuevo con los filtros.
    async cargarAuditoria (filtros = {}, { agregar = false } = {}) {
      const vigente = turno('administrador.cargarAuditoria')
      if (!enSilencio()) this.cargandoAuditoria = true
      try {
        const pagina = agregar ? this.auditoriaPagina + 1 : 1
        const { data } = await api.get('/administrador/auditoria', { params: { ...filtros, pagina } })
        if (!vigente()) return
        this.auditoria = agregar ? [...this.auditoria, ...data.registros] : data.registros
        this.auditoriaTotal = data.total
        this.auditoriaHayMas = data.hay_mas
        this.auditoriaPagina = data.pagina
      } finally {
        if (vigente()) this.cargandoAuditoria = false
      }
    },

    async cargarLotesParaExportar () {
      if (!enSilencio()) this.cargando = true
      try {
        const { data } = await api.get('/administrador/lotes-para-exportar')
        this.lotesParaExportar = data
      } finally {
        this.cargando = false
      }
    },

    // destino: { pais_destino, ciudad_destino, comprador, medio_transporte,
    //   numero_guia?, enlace_seguimiento?, lat_destino?, lng_destino? }
    async autorizarExportacion (cosechaId, destino) {
      const { data } = await api.put(`/administrador/lotes/${cosechaId}/autorizar-exportacion`, destino)
      this.lotesParaExportar = this.lotesParaExportar.filter(c => c.id !== cosechaId)
      return data
    },

    async cargarLotesExportados () {
      if (!enSilencio()) this.cargando = true
      try {
        const { data } = await api.get('/administrador/lotes-exportados')
        this.lotesExportados = data
      } finally {
        this.cargando = false
      }
    },

    // payload: { estado, fecha, nota?, lugar?, lat?, lng?, medio? (camion|barco) }
    async agregarEstadoEnvio (cosechaId, payload) {
      const { data } = await api.post(`/administrador/lotes/${cosechaId}/envio`, payload)
      const lote = this.lotesExportados.find(c => c.id === cosechaId)
      if (lote) lote.envios.push(data.envio)
      return data
    },

    // ---------- Enlace para que el chofer comparta su GPS ----------
    async verEnlaceChofer (cosechaId) {
      const { data } = await api.get(`/administrador/lotes/${cosechaId}/enlace-chofer`)
      return data.token
    },

    async crearEnlaceChofer (cosechaId) {
      const { data } = await api.post(`/administrador/lotes/${cosechaId}/enlace-chofer`)
      const lote = this.lotesExportados.find(c => c.id === cosechaId)
      // Enlace nuevo: el chofer que lo abra tiene que aceptar otra vez
      if (lote?.exportacion) Object.assign(lote.exportacion, { enlace_chofer_activo: true, chofer_acepto_el: null })
      return data.token
    },

    async quitarEnlaceChofer (cosechaId) {
      await api.delete(`/administrador/lotes/${cosechaId}/enlace-chofer`)
      const lote = this.lotesExportados.find(c => c.id === cosechaId)
      if (lote?.exportacion) lote.exportacion.enlace_chofer_activo = false
    },

    // ---------- Documentos de exportacion (SENASAG, SENAVEX, Aduana) ----------
    // datos: { tipo, nombre?, entidad?, numero?, fecha_emision?, publico, archivo: File }
    async subirDocumento (cosechaId, datos) {
      const { data } = await api.post(`/administrador/lotes/${cosechaId}/documentos`, aFormData(datos))
      const lote = this.lotesExportados.find(c => c.id === cosechaId)
      if (lote) lote.documentos = [...(lote.documentos || []), data]
      return data
    },

    async eliminarDocumento (cosechaId, documentoId) {
      await api.delete(`/administrador/documentos/${documentoId}`)
      const lote = this.lotesExportados.find(c => c.id === cosechaId)
      if (lote) lote.documentos = (lote.documentos || []).filter(d => d.id !== documentoId)
    },

    async descargarDocumento (documento) {
      await descargarDesdeApi(`/administrador/documentos/${documento.id}/archivo`, documento.nombre_archivo || 'documento')
    },

    async cargarPedidos (estado = 'abiertos') {
      const vigente = turno('administrador.cargarPedidos')
      const { data } = await api.get('/administrador/pedidos', { params: { estado } })
      if (vigente()) this.pedidos = data
      if (estado === 'abiertos') this.pedidosPendientes = data.filter(p => ['pendiente', 'aceptado'].includes(p.estado)).length
      return data
    },

    // Solo el número, para el globito del menú
    async contarPedidosPendientes () {
      const { data } = await api.get('/administrador/pedidos', { params: { estado: 'abiertos' } })
      this.pedidosPendientes = data.filter(p => ['pendiente', 'aceptado'].includes(p.estado)).length
    },

    // Oferta con precio, mandar la muestra, responder o cerrar (accion: ofertar | enviar | responder | cerrar)
    async accionPedido (id, accion, datos = {}) {
      const { data } = await api.put(`/administrador/pedidos/${id}/responder`, { accion, ...datos })
      const i = this.pedidos.findIndex(x => x.id === id)
      if (i >= 0 && data.pedido) {
        if (['pendiente', 'aceptado'].includes(this.pedidos[i].estado) && !['pendiente', 'aceptado'].includes(data.pedido.estado)) this.pedidosPendientes = Math.max(0, this.pedidosPendientes - 1)
        this.pedidos.splice(i, 1, data.pedido)
      }
      return data
    },

    async cargarCompradores () {
      const { data } = await api.get('/administrador/compradores')
      this.compradores = data
      return data
    },

    // Kg, sacos, chofer, placa, precinto... de un lote ya autorizado
    async guardarCarga (cosechaId, datos) {
      const { data } = await api.put(`/administrador/lotes/${cosechaId}/carga`, datos)
      const lote = this.lotesExportados.find(c => c.id === cosechaId)
      if (lote) lote.exportacion = { ...lote.exportacion, ...data.exportacion }
      return data
    },

    async asignarComprador (cosechaId, compradorId) {
      const { data } = await api.put(`/administrador/lotes/${cosechaId}/comprador`, { comprador_id: compradorId })
      const lote = this.lotesExportados.find(c => c.id === cosechaId)
      if (lote && data.exportacion) {
        const comprador = this.compradores.find(c => c.id === compradorId)
        lote.exportacion = {
          ...lote.exportacion,
          ...data.exportacion,
          cuenta_comprador: comprador ? { id: comprador.id, empresa: comprador.empresa, usuario: { nombre: comprador.nombre, email: comprador.email } } : null
        }
      }
      return data
    },

    async cargarReclamos (estado = null) {
      const vigente = turno('administrador.cargarReclamos')
      if (!enSilencio()) this.cargando = true
      try {
        const { data } = await api.get('/administrador/reclamos', { params: estado ? { estado } : {} })
        if (vigente()) this.reclamos = data
      } finally {
        if (vigente()) this.cargando = false
      }
    },

    async atenderReclamo (id, respuesta = null) {
      const { data } = await api.put(`/administrador/reclamos/${id}/atender`, { respuesta })
      const indice = this.reclamos.findIndex(r => r.id === id)
      if (indice !== -1) this.reclamos[indice] = { ...this.reclamos[indice], ...data.reclamo }
      return data
    },

    async buscarLotes (filtros = {}) {
      const vigente = turno('administrador.buscarLotes')
      if (!enSilencio()) this.cargando = true
      try {
        const { data } = await api.get('/administrador/lotes/buscar', { params: filtros })
        if (vigente()) this.resultadosBusqueda = data
      } finally {
        if (vigente()) this.cargando = false
      }
    }
  }
})
