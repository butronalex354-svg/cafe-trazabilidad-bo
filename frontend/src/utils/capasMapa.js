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

// Linea de la ruta: continua por donde ya paso, punteada hasta el destino
export function lineaRuta (latlngs, { pendiente = false } = {}) {
  return L.featureGroup([
    L.polyline(latlngs, { ...HALO, weight: 7, opacity: 0.45 }),
    L.polyline(latlngs, { color: COLOR_BORDE, weight: 3.5, opacity: 0.95, ...(pendiente ? { dashArray: '8 8' } : {}) })
  ])
}

// Texto seguro para meter en un popup (los datos vienen de lo que escribe la gente)
export function escapar (texto) {
  return String(texto ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]))
}
