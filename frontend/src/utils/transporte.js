// A que paises se puede llegar solo en camion desde Bolivia. A los demas hay
// mar de por medio: camion hasta el puerto y de ahi en barco. Es la misma
// lista del backend (config/rutas.php, paises_por_tierra), que es el que manda.
const PAISES_POR_TIERRA = ['bolivia', 'peru', 'chile', 'argentina', 'brasil', 'paraguay', 'uruguay', 'ecuador', 'colombia', 'venezuela']
// Los vecinos: ahi lo normal es ir en camion
const VECINOS = ['peru', 'chile', 'argentina', 'brasil', 'paraguay']

function normalizar (pais) {
  return String(pais || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim().toLowerCase()
}
export function llegaPorTierra (pais) {
  return PAISES_POR_TIERRA.includes(normalizar(pais))
}
export function esVecino (pais) {
  return VECINOS.includes(normalizar(pais))
}

// Por dónde fue una etapa del envío: casi siempre un solo tramo, pero si se
// pasó del camión al barco sin una etapa en el medio, son dos.
export function tramosDe (envio) {
  if (envio?.tramos?.length) return envio.tramos
  return envio?.distancia_km ? [{ medio: envio.medio, km: envio.distancia_km, fuente: envio.ruta_fuente }] : []
}
