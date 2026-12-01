// Buscador de lugares de OpenStreetMap (Nominatim), igual que en AutoMaster.
// Reglas de uso de Nominatim: como mucho 1 pedido por segundo, nada de
// autocompletar mientras se escribe, y con atribucion (ya esta en el mapa).
// Por eso se busca solo al apretar "Buscar" o al guardar.
const NOMINATIM = 'https://nominatim.openstreetmap.org'

async function pedir (ruta, parametros) {
  const control = new AbortController()
  const corte = setTimeout(() => control.abort(), 8000)
  try {
    const url = `${NOMINATIM}/${ruta}?${new URLSearchParams({ format: 'jsonv2', 'accept-language': 'es', ...parametros })}`
    const respuesta = await fetch(url, { signal: control.signal })
    if (!respuesta.ok) throw new Error(`HTTP ${respuesta.status}`)
    return await respuesta.json()
  } finally {
    clearTimeout(corte)
  }
}

// "Av. Busch 1234, Miraflores" o "Caranavi, La Paz" a partir de las partes de la direccion
export function textoLugar (lugar) {
  const a = lugar.address ?? {}
  const calle = [a.road ?? a.pedestrian ?? a.footway, a.house_number].filter(Boolean).join(' ')
  const zona = a.village ?? a.town ?? a.city ?? a.municipality ?? a.county
  const region = a.state
  const texto = [calle, zona, calle ? null : region].filter(Boolean).join(', ')
  return texto || (lugar.display_name ?? '').split(',').slice(0, 2).join(',').trim()
}

// Lugares que coinciden con el texto. soloBolivia: para las parcelas.
export async function buscarLugares (texto, { soloBolivia = false, limite = 6 } = {}) {
  const lugares = await pedir('search', {
    q: texto,
    addressdetails: '1',
    limit: String(limite),
    ...(soloBolivia ? { countrycodes: 'bo' } : {})
  })
  return lugares.map(l => {
    const a = l.address ?? {}
    const ciudad = a.city ?? a.town ?? a.village ?? a.municipality ?? a.county ?? a.state
    // "Puerto de Arica, Arica, Chile": nombre del lugar + ciudad + pais, sin repetir
    const partes = [l.name, ciudad, a.country].filter(Boolean).filter((p, i, arr) => arr.indexOf(p) === i)
    return {
      id: l.place_id,
      lat: Number(l.lat),
      lng: Number(l.lon),
      titulo: l.name || textoLugar(l),
      detalle: l.display_name.split(',').slice(1, 4).join(',').trim(),
      lugar: partes.join(', ') || textoLugar(l),
      pais: a.country ?? ''
    }
  })
}

// Nombre del lugar de un punto (para llenar "Lugar" al marcar en el mapa o con el GPS)
export async function nombreDelPunto (lat, lng) {
  try {
    const lugar = await pedir('reverse', { lat: String(lat), lon: String(lng), zoom: '12', addressdetails: '1' })
    if (!lugar || lugar.error) return ''
    const a = lugar.address ?? {}
    const zona = a.city ?? a.town ?? a.village ?? a.municipality ?? a.county ?? a.state
    return [zona, a.country].filter(Boolean).join(', ') || textoLugar(lugar)
  } catch {
    return '' // sin nombre automatico: la persona lo escribe
  }
}
