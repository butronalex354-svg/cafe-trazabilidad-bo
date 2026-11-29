// Fondo de los mapas de parcelas.
// Por defecto la VISTA SATELITAL (fotos reales del terreno, de Esri, gratis
// con atribucion) con los nombres de los lugares encima; con un boton en la
// esquina se cambia al mapa de calles (OpenStreetMap). En el campo el mapa de
// calles casi no tiene detalle (se ve gris), la foto muestra el cafetal,
// los caminos y el monte.
import L from 'leaflet'

const ESRI = 'https://server.arcgisonline.com/ArcGIS/rest/services'
// En zonas rurales de los Yungas, Esri tiene fotos hasta el nivel 17; desde
// el 18 devuelve un cuadro gris "Map data not yet available". Con
// maxNativeZoom 17, al acercar mas se agranda la foto del 17 en vez del gris.
const ZOOM_FOTO = 17
const ZOOM_MAX = 19
const CLAVE = 'mapa_vista' // recuerda la ultima vista elegida en este navegador

// Borde de la parcela: dorado claro con un contorno oscuro debajo, para que
// se vea bien tanto sobre la foto (verde oscura) como sobre el mapa (claro).
export const COLOR_BORDE = '#ffd54f'
const HALO = { color: '#3e2723', weight: 6, opacity: 0.55, fill: false, interactive: false }

function leerVista () {
  try { return localStorage.getItem(CLAVE) === 'mapa' ? 'mapa' : 'satelite' } catch { return 'satelite' }
}
function guardarVista (v) {
  try { localStorage.setItem(CLAVE, v) } catch { /* sin almacenamiento: no pasa nada */ }
}

export function agregarFondo (map) {
  const satelite = L.layerGroup([
    L.tileLayer(`${ESRI}/World_Imagery/MapServer/tile/{z}/{y}/{x}`, {
      attribution: 'Imágenes &copy; Esri, Maxar, Earthstar Geographics',
      maxNativeZoom: ZOOM_FOTO,
      maxZoom: ZOOM_MAX
    }),
    // nombres de pueblos, rios y limites encima de la foto
    L.tileLayer(`${ESRI}/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}`, {
      maxNativeZoom: ZOOM_FOTO,
      maxZoom: ZOOM_MAX
    })
  ])
  const calles = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap contributors',
    maxZoom: ZOOM_MAX
  })

  let vista = leerVista()
  ;(vista === 'mapa' ? calles : satelite).addTo(map)

  const Boton = L.Control.extend({
    options: { position: 'topright' },
    onAdd () {
      const b = L.DomUtil.create('button', 'mapa-boton-vista')
      b.type = 'button'
      // que el clic no llegue al mapa (en el selector, un clic marca un punto)
      L.DomEvent.disableClickPropagation(b)
      L.DomEvent.disableScrollPropagation(b)
      const pintar = () => {
        b.textContent = vista === 'satelite' ? 'Ver mapa' : 'Ver satélite'
        b.title = vista === 'satelite' ? 'Cambiar al mapa de calles' : 'Cambiar a la foto satelital'
      }
      L.DomEvent.on(b, 'click', () => {
        if (vista === 'satelite') { map.removeLayer(satelite); calles.addTo(map); vista = 'mapa' } else { map.removeLayer(calles); satelite.addTo(map); vista = 'satelite' }
        guardarVista(vista)
        pintar()
      })
      pintar()
      return b
    }
  })
  new Boton().addTo(map)
}

// Dibuja el area de la parcela (poligono) con su contorno oscuro.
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
