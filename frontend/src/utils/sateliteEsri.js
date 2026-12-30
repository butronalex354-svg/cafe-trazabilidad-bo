// Foto satelital de Esri que se acerca hasta donde haya foto real.
//
// Esri tiene fotos hasta el nivel 17 en toda Bolivia, pero en algunas zonas
// (las ciudades, por ejemplo) llega hasta el 19, casi como Google Maps.
// Donde no tiene, en vez de dar error manda un cuadro gris de "sin datos",
// así que antes de pedir una foto más cercana se le pregunta si la tiene
// (servicio "tilemap", que contesta de a bloques de 16 × 16 fotos).
//  - nivelEn(lat, lng): hasta qué nivel hay foto real en ese punto.
//  - crearCapaSatelite(): la capa del mapa. Si en algún pedazo no hay foto
//    tan cercana, muestra ahí la mejor que haya, agrandada, en vez del gris.
import L from 'leaflet'

const SERVICIO = 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer'
export const NIVEL_SEGURO = 17
export const NIVEL_MAXIMO = 19
const BLOQUE = 16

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

// ¿Hay foto real de esta celda (x, y) en el nivel z?
async function hayFoto (z, x, y) {
  if (z <= NIVEL_SEGURO) return true
  const b = await pedirBloque(z, Math.floor(x / BLOQUE), Math.floor(y / BLOQUE))
  if (!b) return false // sin respuesta: se usa la foto segura
  const col = x - b.left
  const fila = y - b.top
  if (col < 0 || fila < 0 || col >= b.width || fila >= b.height) return false
  return b.datos[fila * b.width + col] === 1
}

// El nivel más cercano con foto real para esta celda (entre z y el seguro)
async function mejorNivel (z, x, y) {
  for (let nivel = Math.min(z, NIVEL_MAXIMO); nivel > NIVEL_SEGURO; nivel--) {
    const k = 2 ** (z - nivel)
    if (await hayFoto(nivel, Math.floor(x / k), Math.floor(y / k))) return nivel
  }
  return Math.min(z, NIVEL_SEGURO)
}

function celda (lat, lng, z) {
  const n = 2 ** z
  const rad = (lat * Math.PI) / 180
  return {
    x: Math.floor(((lng + 180) / 360) * n),
    y: Math.floor(((1 - Math.log(Math.tan(rad) + 1 / Math.cos(rad)) / Math.PI) / 2) * n)
  }
}

// Hasta qué nivel se puede acercar en este punto sin que se vea borroso
export async function nivelEn (lat, lng) {
  const { x, y } = celda(lat, lng, NIVEL_MAXIMO)
  return mejorNivel(NIVEL_MAXIMO, x, y)
}

const CapaSatelite = L.TileLayer.extend({
  createTile (coords, done) {
    if (coords.z <= NIVEL_SEGURO) return L.TileLayer.prototype.createTile.call(this, coords, done)

    const lado = this.getTileSize()
    const caja = document.createElement('div')
    caja.style.overflow = 'hidden'
    mejorNivel(coords.z, coords.x, coords.y).then((nivel) => {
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
      img.src = L.Util.template(this._url, { x, y, z: nivel })
      caja.appendChild(img)
    })
    return caja
  }
})

export function crearCapaSatelite (opciones = {}) {
  return new CapaSatelite(`${SERVICIO}/tile/{z}/{y}/{x}`, { ...opciones, maxZoom: NIVEL_MAXIMO })
}
