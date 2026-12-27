import { ref, computed } from 'vue'

// Idioma de las pantallas que ve el comprador (inicio, catálogo, página del
// QR y su panel): español o inglés. Uno solo para todas, guardado en el
// navegador. El resto del sistema (productor, verificador, administrador)
// sigue en español.
const CLAVE = 'idioma_qr'

function inicial () {
  try {
    const guardado = localStorage.getItem(CLAVE)
    if (guardado === 'es' || guardado === 'en') return guardado
  } catch { /* sin almacenamiento */ }
  return (typeof navigator !== 'undefined' && (navigator.language || 'es').toLowerCase().startsWith('es')) ? 'es' : 'en'
}

export const idioma = ref(inicial())

// ¿La persona ya eligió un idioma en este navegador? (si no, se usa el de su cuenta)
export function idiomaElegido () {
  try {
    const guardado = localStorage.getItem(CLAVE)
    return guardado === 'es' || guardado === 'en'
  } catch {
    return false
  }
}

// Formato de números y fechas según el idioma
export const localeIdioma = computed(() => (idioma.value === 'en' ? 'en-US' : 'es-BO'))

const alCambiar = new Set()

export function cambiarIdioma (nuevo) {
  if (nuevo !== 'es' && nuevo !== 'en') return
  idioma.value = nuevo
  try { localStorage.setItem(CLAVE, nuevo) } catch { /* sin almacenamiento */ }
  for (const f of alCambiar) {
    try { f(nuevo) } catch { /* que un aviso no frene a los demás */ }
  }
}

// Para hacer algo cuando cambia el idioma (por ejemplo, guardarlo en la cuenta)
export function alCambiarIdioma (f) {
  alCambiar.add(f)
  return () => alCambiar.delete(f)
}

// const t = useTextos({ es: {...}, en: {...} })  →  t.value.titulo
export function useTextos (textos) {
  return computed(() => textos[idioma.value] || textos.es)
}

// Fecha en el idioma elegido. Las fechas sin hora ('2026-12-13', o con
// T00:00:00Z) se muestran tal cual: pasarlas a hora de Bolivia las corría
// al día anterior. Las que tienen hora real se muestran en hora de Bolivia.
const SOLO_FECHA = /^(\d{4})-(\d{2})-(\d{2})(T00:00:00(\.0+)?Z)?$/

export function fechaIdioma (valor, conHora = false) {
  if (!valor) return ''
  const m = typeof valor === 'string' ? valor.match(SOLO_FECHA) : null
  if (m) {
    return new Date(Date.UTC(Number(m[1]), Number(m[2]) - 1, Number(m[3]), 12))
      .toLocaleDateString(localeIdioma.value, { timeZone: 'UTC', day: '2-digit', month: 'short', year: 'numeric' })
  }
  return new Date(valor).toLocaleString(localeIdioma.value, {
    timeZone: 'America/La_Paz',
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    ...(conHora ? { hour: '2-digit', minute: '2-digit' } : {})
  })
}
