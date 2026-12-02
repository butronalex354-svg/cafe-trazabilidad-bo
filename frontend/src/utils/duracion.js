// RF11: duración de una etapa del beneficio, guardada en horas.
// Se muestra en horas si es corta y en días si es larga (el secado dura días):
//   24    -> "24 h"
//   240   -> "10 días (240 h)"
//   36.5  -> "36,5 h"
export function textoDuracion (horas, idioma = 'es') {
  const h = Number(horas)
  if (!horas || !Number.isFinite(h) || h <= 0) return ''
  const enHoras = `${h.toLocaleString(idioma === 'en' ? 'en-US' : 'es-BO', { maximumFractionDigits: 1 })} h`
  if (h < 48) return enHoras
  const dias = Math.round((h / 24) * 10) / 10
  const textoDias = dias.toLocaleString(idioma === 'en' ? 'en-US' : 'es-BO', { maximumFractionDigits: 1 })
  return `${textoDias} ${idioma === 'en' ? 'days' : 'días'} (${enHoras})`
}
