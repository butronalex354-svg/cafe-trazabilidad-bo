// Lo que se dibuja encima de los mapas (el fondo, el buscador y el GPS los
// pone el componente MapaCafe). Los estilos de los pines estan en css/app.scss
// porque Leaflet los crea fuera de los componentes.
import L from 'leaflet'

// Borde de la parcela: dorado claro con un contorno oscuro debajo, para que
// se vea bien tanto sobre la foto (verde oscura) como sobre el mapa (claro).
export const COLOR_BORDE = '#ffd54f'
const HALO = { color: '#3e2723', weight: 6, opacity: 0.55, fill: false, interactive: false }

// Pin con forma de gota, como el de "mi negocio" en AutoMaster, en dorado
export const iconoPin = L.divIcon({
  html: '<span class="pin-cafe" aria-hidden="true"></span>',
  className: 'pin-cafe__contenedor',
  iconSize: [30, 30],
  iconAnchor: [15, 30],
  popupAnchor: [0, -28]
})

// Area de la parcela (poligono) con su contorno oscuro.
// Devuelve un grupo: sirve para getBounds() y bindTooltip() como un poligono.
export function areaParcela (latlngs, { punteada = false } = {}) {
  const linea = { color: COLOR_BORDE, weight: 3, fillColor: COLOR_BORDE, fillOpacity: 0.18, ...(punteada ? { dashArray: '6 6' } : {}) }
  return L.featureGroup([L.polygon(latlngs, HALO), L.polygon(latlngs, linea)])
}

// Lo mismo para el area aproximada (circulo con las hectareas registradas).
export function areaAproximada (centro, radio) {
  return L.featureGroup([
    L.circle(centro, { ...HALO, radius: radio }),
    L.circle(centro, { radius: radio, color: COLOR_BORDE, weight: 2, dashArray: '6 6', fillColor: COLOR_BORDE, fillOpacity: 0.12 })
  ])
}

// Linea (mientras se dibuja el borde con 1 o 2 puntos)
export function lineaBorde (latlngs) {
  return L.featureGroup([L.polyline(latlngs, HALO), L.polyline(latlngs, { color: COLOR_BORDE, weight: 3, dashArray: '4 4' })])
}

// ---------- Ruta del envio ----------
const COLOR_ESTADO = { listo_transporte: '#8d6e63', en_transito: '#1e88e5', en_aduana: '#fb8c00', entregado: '#43a047' }

// Punto numerado de una etapa del envio (1, 2, 3...), del color del estado
export function iconoEtapa (numero, estado) {
  return L.divIcon({
    html: `<span class="etapa-envio" style="--color-etapa:${COLOR_ESTADO[estado] || '#8d6e63'}">${numero}</span>`,
    className: 'etapa-envio__contenedor',
    iconSize: [28, 28],
    iconAnchor: [14, 14],
    popupAnchor: [0, -14]
  })
}

// Bandera del destino final
export const iconoDestino = L.divIcon({
  html: '<span class="destino-envio" aria-hidden="true">⚑</span>',
  className: 'destino-envio__contenedor',
  iconSize: [32, 32],
  iconAnchor: [16, 30],
  popupAnchor: [0, -28]
})

// Puerto de embarque: donde el lote pasa del camion al barco
export const iconoPuerto = L.divIcon({
  html: '<span class="puerto-envio"><i class="material-icons" aria-hidden="true">anchor</i></span>',
  className: 'destino-envio__contenedor',
  iconSize: [26, 26],
  iconAnchor: [13, 13],
  popupAnchor: [0, -12]
})

// Linea de la ruta: continua por donde ya paso, punteada hasta el destino
export function lineaRuta (latlngs, { pendiente = false } = {}) {
  return L.featureGroup([
    L.polyline(latlngs, { ...HALO, weight: 7, opacity: 0.45 }),
    L.polyline(latlngs, { color: COLOR_BORDE, weight: 3.5, opacity: 0.95, ...(pendiente ? { dashArray: '8 8' } : {}) })
  ])
}

// Camino real de un tramo (el que calculo el servidor por carretera o por mar):
// el camion en dorado, el barco en azul con rayas cortas. Lo que falta
// recorrer va punteado, como la ruta sugerida de Google Maps, con un borde
// oscuro y el azul mas claro para que se note tambien sobre el mar del satelite.
export const COLOR_MEDIO = { camion: '#ffb300', barco: '#1e88e5' }
const COLOR_PENDIENTE = { camion: '#ffc233', barco: '#4fc3f7' }
// Lo que ya recorrió va entero y en verde: es lo que está comprobado.
const COLOR_COMPROBADO = '#2e9e3a'
export function lineaTramo (latlngs, medio = 'camion', { pendiente = false, comprobado = false } = {}) {
  if (comprobado) {
    return L.featureGroup([
      L.polyline(latlngs, { color: '#fff', weight: 8, opacity: 0.75, lineCap: 'round', lineJoin: 'round', interactive: false }),
      L.polyline(latlngs, { color: COLOR_COMPROBADO, weight: 4.5, opacity: 1, lineCap: 'round', lineJoin: 'round' })
    ])
  }
  if (pendiente) {
    return L.featureGroup([
      L.polyline(latlngs, { color: '#10263a', weight: 7, opacity: 0.5, lineCap: 'round', lineJoin: 'round' }),
      L.polyline(latlngs, { color: COLOR_PENDIENTE[medio] || COLOR_BORDE, weight: 4, opacity: 1, lineCap: 'round', lineJoin: 'round', dashArray: '3 8' })
    ])
  }
  const color = COLOR_MEDIO[medio] || COLOR_BORDE
  const raya = medio === 'barco' ? '10 8' : null
  return L.featureGroup([
    L.polyline(latlngs, { ...HALO, weight: 8, opacity: 0.5 }),
    L.polyline(latlngs, {
      color,
      weight: 4.5,
      opacity: 1,
      lineCap: 'round',
      lineJoin: 'round',
      ...(raya ? { dashArray: raya } : {})
    })
  ])
}

// Rastro que dejo el GPS del celular del chofer: comprobado, igual que lo recorrido
export function lineaGps (latlngs) {
  return lineaTramo(latlngs, 'camion', { comprobado: true })
}

// Nombre escrito al lado de un marcador, siempre a la vista (la parcela, el
// puerto, el destino)
export function nombreEnMapa (marcador, nombre, direccion = 'right', corrimiento = [12, 0]) {
  if (!nombre) return marcador
  return marcador.bindTooltip(escapar(nombre), { permanent: true, direction: direccion, offset: corrimiento, className: 'nombre-mapa', opacity: 1 })
}

// Donde esta el lote ahora: un camion o un barco con un pulso, como el punto
// azul de "estas aqui" en Google Maps
export function iconoVehiculo (medio = 'camion', { enVivo = false } = {}) {
  const icono = medio === 'barco' ? 'directions_boat' : 'local_shipping'
  return L.divIcon({
    html: `<span class="vehiculo-envio${enVivo ? ' vehiculo-envio--vivo' : ''}" style="--color-vehiculo:${COLOR_MEDIO[medio] || '#ffb300'}"><i class="material-icons" aria-hidden="true">${icono}</i></span>`,
    className: 'vehiculo-envio__contenedor',
    iconSize: [38, 38],
    iconAnchor: [19, 19],
    popupAnchor: [0, -18]
  })
}

// El servidor manda la ruta por mar "seguida" (sin saltar de +180 a -180 al
// cruzar el Pacifico): un punto suelto (el destino) se corre una vuelta entera
// para quedar del mismo lado que la linea que llega a el.
export function mismaVuelta (lat, lng, referenciaLng) {
  if (!Number.isFinite(referenciaLng)) return [lat, lng]
  let x = lng
  while (x - referenciaLng > 180) x -= 360
  while (referenciaLng - x > 180) x += 360
  return [lat, x]
}

// ---------- Perdida de bosque (para revisar deforestacion) ----------
// Datos de Hansen/UMD/Google/USGS/NASA (licencia CC BY 4.0) que publica
// Global Forest Watch. Cada pixel trae en el canal azul el año en que se
// perdio el bosque (1 = 2001, 2 = 2002...). Se pinta en rojo lo perdido desde
// 2021, despues de la fecha de corte del reglamento europeo (31/12/2020), y en
// naranja lo de 2001 a 2020.
export const ANIO_CORTE_DEFORESTACION = 2021
const URL_PERDIDA_BOSQUE = 'https://tiles.globalforestwatch.org/umd_tree_cover_loss/latest/dynamic/{z}/{x}/{y}.png'

export function capaPerdidaBosque () {
  const Capa = L.GridLayer.extend({
    createTile (coords, listo) {
      const lienzo = document.createElement('canvas')
      const tam = this.getTileSize()
      lienzo.width = tam.x
      lienzo.height = tam.y
      const img = new Image()
      img.crossOrigin = 'anonymous'
      img.onload = () => {
        const ctx = lienzo.getContext('2d', { willReadFrequently: true })
        ctx.drawImage(img, 0, 0, tam.x, tam.y)
        try {
          const datos = ctx.getImageData(0, 0, tam.x, tam.y)
          const d = datos.data
          for (let i = 0; i < d.length; i += 4) {
            const anio = d[i + 2] ? 2000 + d[i + 2] : 0
            if (!d[i + 3] || !anio) {
              d[i + 3] = 0
              continue
            }
            const reciente = anio >= ANIO_CORTE_DEFORESTACION
            d[i] = reciente ? 229 : 255
            d[i + 1] = reciente ? 23 : 152
            d[i + 2] = reciente ? 64 : 0
            d[i + 3] = reciente ? 235 : 150
          }
          ctx.putImageData(datos, 0, 0)
        } catch { /* el navegador no deja leer la imagen: se ve tal cual llega */ }
        listo(null, lienzo)
      }
      img.onerror = () => listo(null, lienzo) // sin datos en esa zona
      img.src = L.Util.template(URL_PERDIDA_BOSQUE, coords)
      return lienzo
    }
  })
  return new Capa({
    maxNativeZoom: 12,
    opacity: 0.9,
    zIndex: 5,
    attribution: 'Pérdida de bosque: Hansen/UMD/Google/USGS/NASA, vía <a href="https://www.globalforestwatch.org" target="_blank" rel="noopener">Global Forest Watch</a>'
  })
}

// Texto seguro para meter en un popup (los datos vienen de lo que escribe la gente)
export function escapar (texto) {
  return String(texto ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]))
}
