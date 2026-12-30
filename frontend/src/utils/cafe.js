// Medidas y nombres propios del cafe boliviano.

// En Bolivia el cafe se vende por quintal (46 kg) y se exporta en sacos de 69 kg
export const KG_QUINTAL = 46
export const KG_SACO_EXPORTACION = 69

export function aQuintales (kg) {
  return (Number(kg) || 0) / KG_QUINTAL
}
export function aSacos (kg) {
  return (Number(kg) || 0) / KG_SACO_EXPORTACION
}
export function formatoNumero (n, decimales = 1, locale = 'es-BO') {
  return Number(n || 0).toLocaleString(locale, { minimumFractionDigits: 0, maximumFractionDigits: decimales })
}

// Como se beneficio el grano
export const PROCESOS = {
  lavado: { es: 'Lavado', en: 'Washed', ayuda: 'Se despulpa, fermenta y lava antes de secar. El más común en los Yungas.' },
  natural: { es: 'Natural', en: 'Natural', ayuda: 'Se seca la cereza entera, con la pulpa.' },
  honey: { es: 'Honey (enmielado)', en: 'Honey', ayuda: 'Se despulpa y se seca con parte del mucílago.' }
}
export function nombreProceso (tipo, idioma = 'es') {
  return PROCESOS[tipo]?.[idioma] || tipo || ''
}

// Puntaje de taza (catacion SCA, de 0 a 100). Desde 80 es cafe de especialidad.
// Rangos y nombres de la escala de la Specialty Coffee Association.
export function nivelSca (puntaje, idioma = 'es') {
  const p = Number(puntaje)
  if (!Number.isFinite(p)) return null
  const niveles = [
    { desde: 90, es: 'Excepcional', en: 'Outstanding', color: 'deep-purple-7' },
    { desde: 85, es: 'Excelente', en: 'Excellent', color: 'green-8' },
    { desde: 80, es: 'Muy bueno', en: 'Very good', color: 'teal-7' },
    { desde: 0, es: 'Por debajo de especialidad', en: 'Below specialty grade', color: 'grey-7' }
  ]
  const n = niveles.find(x => p >= x.desde)
  return { nombre: n[idioma] || n.es, color: n.color, especialidad: p >= 80 }
}

// Etapas del beneficio y la preparacion, en los dos idiomas de la pagina del QR
export const ETAPAS = {
  despulpado: { es: 'Despulpado', en: 'Pulping' },
  fermentacion: { es: 'Fermentación', en: 'Fermentation' },
  lavado: { es: 'Lavado', en: 'Washing' },
  secado: { es: 'Secado', en: 'Drying' },
  trillado: { es: 'Trillado', en: 'Hulling' },
  tostado: { es: 'Tostado', en: 'Roasting' },
  envasado: { es: 'Envasado', en: 'Packing' },
  embalaje: { es: 'Embalaje', en: 'Bagging' }
}
export function nombreEtapa (etapa, idioma = 'es') {
  return ETAPAS[etapa]?.[idioma] || etapa
}

// Certificaciones del productor
export const CERTIFICACIONES = {
  organico: { es: 'Orgánico', en: 'Organic' },
  comercio_justo: { es: 'Comercio justo', en: 'Fair trade' },
  rainforest: { es: 'Rainforest Alliance', en: 'Rainforest Alliance' },
  otra: { es: 'Otra', en: 'Other' }
}
export function nombreCertificacion (c, idioma = 'es') {
  // En inglés, las conocidas van traducidas (el nombre guardado está en español)
  if (idioma === 'en' && c.tipo !== 'otra' && CERTIFICACIONES[c.tipo]) return CERTIFICACIONES[c.tipo].en
  return c.nombre || CERTIFICACIONES[c.tipo]?.[idioma] || c.tipo
}

// Lugar de la parcela en una linea: "Chuchumpaya, Chulumani, Sud Yungas, La Paz"
export function lugarParcela (p) {
  if (!p) return ''
  const partes = [p.comunidad, p.municipio, p.provincia, p.departamento]
  return partes.filter(Boolean).filter((x, i, a) => a.indexOf(x) === i).join(', ')
}

// ---- Ofertas al comprador ----

export const KG_LIBRA = 0.45359237

// Dónde se entrega el café (Incoterms)
export const ENTREGAS = {
  EXW: { es: 'En la cooperativa (EXW)', en: 'At the cooperative (EXW)' },
  FCA: { es: 'Entregado al transportista (FCA)', en: 'Handed to the carrier (FCA)' },
  FOB: { es: 'Puesto en el barco (FOB)', en: 'Free on board (FOB)' },
  CIF: { es: 'En el puerto de destino (CIF)', en: 'At the destination port (CIF)' },
  DAP: { es: 'En la puerta del comprador (DAP)', en: "At the buyer's door (DAP)" }
}

const SIMBOLOS = { USD: 'USD', EUR: 'EUR', BOB: 'Bs' }
const UNIDADES = {
  es: { qq: 'por quintal (46 kg)', kg: 'por kg', lb: 'por libra' },
  en: { qq: 'per quintal (46 kg)', kg: 'per kg', lb: 'per lb' }
}

// Precio por kg según la unidad en que se ofertó
export function precioPorKg (precio, unidad = 'qq') {
  const p = Number(precio) || 0
  if (unidad === 'kg') return p
  if (unidad === 'lb') return p / KG_LIBRA
  return p / KG_QUINTAL
}

// { principal: 'USD 230 por quintal (46 kg)', equivalencias: '≈ USD 5/kg · USD 2,27/lb' }
export function textoPrecio (oferta, idioma = 'es') {
  if (!oferta || oferta.precio === null || oferta.precio === undefined) return { principal: '', equivalencias: '' }
  const locale = idioma === 'en' ? 'en-US' : 'es-BO'
  const mon = SIMBOLOS[oferta.moneda] || oferta.moneda || 'USD'
  const unidad = oferta.unidad || 'qq'
  const num = n => Number(n).toLocaleString(locale, { minimumFractionDigits: 0, maximumFractionDigits: 2 })
  const kg = precioPorKg(oferta.precio, unidad)
  const otras = []
  if (unidad !== 'kg') otras.push(`${mon} ${num(kg)}/kg`)
  if (unidad !== 'lb') otras.push(`${mon} ${num(kg * KG_LIBRA)}/lb`)
  if (unidad !== 'qq') otras.push(`${mon} ${num(kg * KG_QUINTAL)}/qq`)
  return {
    principal: `${mon} ${num(oferta.precio)} ${(UNIDADES[idioma] || UNIDADES.es)[unidad] || ''}`.trim(),
    equivalencias: otras.length ? `≈ ${otras.join(' · ')}` : ''
  }
}

// ---- Lotes del catálogo (GET /catalogo) ----

// "Caranavi, Nor Yungas, La Paz"
export function lugarLote (l) {
  const o = l?.origen || {}
  return [o.municipio || o.comunidad, o.provincia, o.departamento].filter(Boolean).filter((x, i, a) => a.indexOf(x) === i).join(', ')
}

// "Chocolate, frutos rojos, panela" -> etiquetas. Si es una frase larga, lista vacía (se muestra entera).
export function notasCata (l) {
  const partes = String(l?.notas_cata || '').split(/[,;]/).map(s => s.trim()).filter(Boolean)
  return partes.length && partes.every(p => p.length <= 28) ? partes.slice(0, 5) : []
}

// Lotes de ejemplo (backend App\\Support\\CafeDeEjemplo): siempre van con la etiqueta "Ejemplo"
export const esEjemplo = codigo => String(codigo || '').startsWith('EJEMPLO-')

// Un aviso de "café así" en palabras: "La Paz · Lavado · 85 puntos o más"
export function describirAviso (filtros, idioma = 'es') {
  const f = filtros || {}
  const locale = idioma === 'en' ? 'en-US' : 'es-BO'
  const en = idioma === 'en'
  const partes = []
  if (f.buscar) partes.push(`"${f.buscar}"`)
  if (f.departamento) partes.push(f.departamento)
  if (f.proceso) partes.push(nombreProceso(f.proceso, idioma))
  if (f.variedad) partes.push(f.variedad)
  if (f.puntaje_min) partes.push(`${formatoNumero(f.puntaje_min, 2, locale)} ${en ? 'points or more' : 'puntos o más'}`)
  if (f.altitud_min) partes.push(en ? `from ${formatoNumero(f.altitud_min, 0, locale)} masl` : `desde ${formatoNumero(f.altitud_min, 0, locale)} msnm`)
  if (f.certificacion) partes.push(CERTIFICACIONES[f.certificacion]?.[idioma] || f.certificacion)
  return partes.join(' · ')
}
