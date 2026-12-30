// Capas del mapa que se pueden acercar más allá de sus fotos (como Google Maps).
//
// Cada servicio tiene fotos hasta cierto nivel. Esri tiene fotos satelitales
// hasta el nivel 17 en toda Bolivia y en algunas zonas (las ciudades, por
// ejemplo) hasta el 19. OpenStreetMap llega al 19 y OpenTopoMap al 17.
// Más cerca de eso, el mapa agranda la mejor foto que haya de ese lugar:
// se ve más suave, pero se puede seguir acercando.
//
// Donde Esri no tiene una foto, en vez de dar error manda un cuadro gris de
// "sin datos". Por eso, antes de pedir una foto más cercana se le pregunta
// si la tiene (servicio "tilemap", que contesta de a bloques de 16 × 16).
//
// Cada pedazo agrandado se arma con su foto recortada en píxeles enteros,
// así no aparecen líneas finas entre pedazo y pedazo.
import L from 'leaflet'

const SERVICIO = 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer'
const NIVEL_SEGURO = 17
const NIVEL_MAXIMO_ESRI = 19
const BLOQUE = 16
export const ACERCAMIENTO_MAXIMO = 20

const bloques = new Map()

function pedirBloque (z, bx, by) {
  const clave = `${z}/${bx}/${by}`
  if (!bloques.has(clave)) {
    const pedido = fetch(`${SERVICIO}/tilemap/${z}/${by * BLOQUE}/${bx * BLOQUE}/${BLOQUE}/${BLOQUE}`)
      .then(r => (r.ok ? r.json() : null))
      .then(d => (d?.valid && Array.isArray(d.data) && d.location ? { ...d.location, datos: d.data } : null))
      .catch(() => null)
    bloques.set(clave, pedido)
  }
  return bloques.get(clave)
}

// ¿Esri tiene foto real de esta celda (x, y) en el nivel z?
async function hayFoto (z, x, y) {
  if (z <= NIVEL_SEGURO) return true
  const b = await pedirBloque(z, Math.floor(x / BLOQUE), Math.floor(y / BLOQUE))
  if (!b) return false // sin respuesta: se usa la foto segura
  const col = x - b.left
  const fila = y - b.top
  if (col < 0 || fila < 0 || col >= b.width || fila >= b.height) return false
  return b.datos[fila * b.width + col] === 1
}

// La foto real más cercana que tiene Esri para esta celda
async function mejorNivelEsri (z, x, y) {
  for (let nivel = Math.min(z, NIVEL_MAXIMO_ESRI); nivel > NIVEL_SEGURO; nivel--) {
    const k = 2 ** (z - nivel)
    if (await hayFoto(nivel, Math.floor(x / k), Math.floor(y / k))) return nivel
  }
  return Math.min(z, NIVEL_SEGURO)
}

const CapaAgrandada = L.TileLayer.extend({
  // nivelReal(z, x, y) -> Promise<nivel>: el nivel de la foto real que se usa
  initialize (url, nivelReal, opciones) {
    this._nivelReal = nivelReal
    L.TileLayer.prototype.initialize.call(this, url, opciones)
  },

  createTile (coords, done) {
    // Hasta donde hay foto segura, la de siempre
    if (coords.z <= this.options.nivelDirecto) return L.TileLayer.prototype.createTile.call(this, coords, done)
    const caja = document.createElement('div')
    caja.style.overflow = 'hidden'
    Promise.resolve(this._nivelReal(coords.z, coords.x, coords.y)).then((nivel) => {
      const lado = this.getTileSize()
      const k = 2 ** (coords.z - nivel)
      const x = Math.floor(coords.x / k)
      const y = Math.floor(coords.y / k)
      const img = document.createElement('img')
      img.alt = ''
      img.setAttribute('role', 'presentation')
      img.decoding = 'async'
      Object.assign(img.style, {
        position: 'absolute',
        width: `${lado.x * k}px`,
        height: `${lado.y * k}px`,
        left: `${-(coords.x - x * k) * lado.x}px`,
        top: `${-(coords.y - y * k) * lado.y}px`
      })
      img.onload = () => done(null, caja)
      img.onerror = (e) => done(e, caja)
      img.src = L.Util.template(this._url, { x, y, z: nivel, s: this._getSubdomain({ x, y }) })
      caja.appendChild(img)
    })
    return caja
  }
})

// Foto satelital de Esri: la foto real más cercana de cada zona, y agrandada más allá
export function crearCapaSatelite (opciones = {}) {
  return new CapaAgrandada(`${SERVICIO}/tile/{z}/{y}/{x}`, mejorNivelEsri, { ...opciones, maxZoom: ACERCAMIENTO_MAXIMO, nivelDirecto: NIVEL_SEGURO })
}

// Cualquier otra capa con fotos hasta "maximoReal": más cerca, se agranda la de ese nivel
export function crearCapaAgrandada (url, maximoReal, opciones = {}) {
  return new CapaAgrandada(url, (z) => Math.min(z, maximoReal), { ...opciones, maxZoom: ACERCAMIENTO_MAXIMO, nivelDirecto: maximoReal })
}
