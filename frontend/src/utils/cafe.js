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
  return c.nombre || CERTIFICACIONES[c.tipo]?.[idioma] || c.tipo
}

// Lugar de la parcela en una linea: "Chuchumpaya, Chulumani, Sud Yungas, La Paz"
export function lugarParcela (p) {
  if (!p) return ''
  const partes = [p.comunidad, p.municipio, p.provincia, p.departamento]
  return partes.filter(Boolean).filter((x, i, a) => a.indexOf(x) === i).join(', ')
}
