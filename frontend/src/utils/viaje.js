// Cómo se cuenta un viaje: qué está comprobado (y por quién) y qué es solo un
// cálculo. Los datos vienen del servidor (…/seguimiento, clave "viaje").
// Los textos están en español e inglés: los usan el administrador, el
// comprador y la página pública del QR.
const ZONA = 'America/La_Paz'

export const TEXTOS_VIAJE = {
  es: {
    locale: 'es-BO',
    comprobado: 'Comprobado',
    calculado: 'Calculado, sin confirmar',
    pruebas: { gps: 'GPS del chofer', cooperativa: 'La cooperativa', comprador: 'El comprador', foto: 'Foto' },
    yo: { comprador: 'Tú' },
    sinSalir: 'Todavía no salió de la parcela. El camino que ves es un cálculo.',
    vistoGps: (donde, hace) => `Visto${donde} ${hace}, por el GPS del chofer.`,
    vistoCoop: (donde, dia) => `Visto${donde} el ${dia}. Lo registró la cooperativa.`,
    en: lugar => ` en ${lugar}`,
    cerca: lugar => ` cerca de ${lugar}`,
    enCaminoPublico: (donde, dia) => `En camino${donde ? ',' + donde : ''} (${dia}).`,
    publicoAyuda: 'Por seguridad de la carga, en esta página no se muestra el lugar exacto.',
    enPuerto: (puerto, dia) => `En el ${puerto} desde el ${dia}, esperando el barco.`,
    puerto: 'puerto',
    enMar: (destino, lugar, dia) => `En el mar, rumbo a ${destino}. Último lugar registrado: ${lugar ? lugar + ', ' : ''}${dia}.`,
    marAyuda: 'Un barco no manda su ubicación aquí. Con el número de contenedor lo puedes buscar en la página de la naviera.',
    enDestino: (destino, dia) => `Ya llegó a ${destino} (${dia}). Falta la entrega.`,
    entregado: dia => `Entregado el ${dia}.`,
    entregadoPor: { comprador: 'Lo confirmó el comprador.', cooperativa: 'Lo registró la cooperativa; falta que el comprador lo confirme.' },
    loConfirmaste: 'Lo confirmaste tú.',
    faltaConfirmes: 'Lo registró la cooperativa; falta que tú lo confirmes.',
    atrasado: d => d === 1 ? 'Va 1 día atrasado' : `Va ${d} días atrasado`,
    aTiempo: 'Va a tiempo',
    sinNoticias: dia => `Sin noticias desde el ${dia}`,
    sinNoticiasMar: dia => `Sin noticias desde el ${dia} (normal en el mar)`,
    hace: m => m < 1 ? 'hace un momento' : m < 60 ? `hace ${m} min` : m < 1440 ? `hace ${Math.round(m / 60)} h` : `hace ${Math.round(m / 1440)} ${Math.round(m / 1440) === 1 ? 'día' : 'días'}`,
    pasosTitulo: 'Los pasos del viaje',
    pasosHoy: 'Todavía no salió: estas fechas son si saliera hoy.',
    pasos: {
      parcela: ['Sale de la parcela', 'Salió de la parcela'],
      frontera: ['Cruza la frontera', 'Cruzó la frontera'],
      puerto: ['Llega al', 'Llegó al'],
      barco: ['Sale el barco', 'Salió el barco'],
      destino: ['Llega a', 'Llegó a'],
      entregado: ['Entrega en', 'Entregado en']
    },
    puertoSolo: 'puerto de embarque',
    costa: pais => `la costa${pais ? ' de ' + pais : ''}`,
    debia: dia => `Debía ser el ${dia}`,
    calc: dia => `Calculado: ${dia}`,
    real: dia => dia,
    aMasTardar: dia => `A más tardar el ${dia}`,
    deducido: 'Se sabe porque ya se vio más adelante',
    sinFecha: 'Sin fecha calculada'
  },
  en: {
    locale: 'en-US',
    comprobado: 'Proven',
    calculado: 'Calculated, not confirmed',
    pruebas: { gps: "Driver's GPS", cooperativa: 'The cooperative', comprador: 'The buyer', foto: 'Photo' },
    yo: { comprador: 'You' },
    sinSalir: 'It has not left the farm yet. The route you see is a calculation.',
    vistoGps: (donde, hace) => `Seen${donde} ${hace}, by the driver's GPS.`,
    vistoCoop: (donde, dia) => `Seen${donde} on ${dia}. Recorded by the cooperative.`,
    en: lugar => ` in ${lugar}`,
    cerca: lugar => ` near ${lugar}`,
    enCaminoPublico: (donde, dia) => `On its way${donde ? ',' + donde : ''} (${dia}).`,
    publicoAyuda: 'For the safety of the cargo, this page does not show the exact place.',
    enPuerto: (puerto, dia) => `At ${puerto} since ${dia}, waiting for the ship.`,
    puerto: 'the port',
    enMar: (destino, lugar, dia) => `At sea, heading to ${destino}. Last recorded place: ${lugar ? lugar + ', ' : ''}${dia}.`,
    marAyuda: 'A ship does not send its location here. With the container number you can look it up on the shipping line’s page.',
    enDestino: (destino, dia) => `It has reached ${destino} (${dia}). Delivery is still pending.`,
    entregado: dia => `Delivered on ${dia}.`,
    entregadoPor: { comprador: 'Confirmed by the buyer.', cooperativa: 'Recorded by the cooperative; the buyer has not confirmed it yet.' },
    loConfirmaste: 'Confirmed by you.',
    faltaConfirmes: 'Recorded by the cooperative; you have not confirmed it yet.',
    atrasado: d => d === 1 ? '1 day late' : `${d} days late`,
    aTiempo: 'On time',
    sinNoticias: dia => `No news since ${dia}`,
    sinNoticiasMar: dia => `No news since ${dia} (normal at sea)`,
    hace: m => m < 1 ? 'just now' : m < 60 ? `${m} min ago` : m < 1440 ? `${Math.round(m / 60)} h ago` : `${Math.round(m / 1440)} ${Math.round(m / 1440) === 1 ? 'day' : 'days'} ago`,
    pasosTitulo: 'The steps of the journey',
    pasosHoy: 'It has not left yet: these dates are if it left today.',
    pasos: {
      parcela: ['Leaves the farm', 'Left the farm'],
      frontera: ['Crosses the border', 'Crossed the border'],
      puerto: ['Reaches', 'Reached'],
      barco: ['The ship departs', 'The ship departed'],
      destino: ['Reaches', 'Reached'],
      entregado: ['Delivery in', 'Delivered in']
    },
    puertoSolo: 'the port of departure',
    costa: pais => `the coast${pais ? ' of ' + pais : ''}`,
    debia: dia => `Was due on ${dia}`,
    calc: dia => `Calculated: ${dia}`,
    real: dia => dia,
    aMasTardar: dia => `By ${dia} at the latest`,
    deducido: 'Known because it was already seen further on',
    sinFecha: 'No calculated date'
  }
}

export const textosViaje = idioma => TEXTOS_VIAJE[idioma] || TEXTOS_VIAJE.es

// "5 de enero" / "January 5"; con el año solo si no es el actual
export function diaLargo (iso, idioma = 'es') {
  if (!iso) return ''
  const f = new Date(iso)
  const anio = d => d.toLocaleDateString('en-CA', { timeZone: ZONA }).slice(0, 4)
  return f.toLocaleDateString(textosViaje(idioma).locale, {
    timeZone: ZONA, day: 'numeric', month: 'long', ...(anio(f) !== anio(new Date()) ? { year: 'numeric' } : {})
  })
}
// "mar, 5 ene" y, si se sabe, la hora
export function diaCorto (iso, idioma = 'es', conHora = false) {
  if (!iso) return ''
  return new Date(iso).toLocaleString(textosViaje(idioma).locale, {
    timeZone: ZONA, weekday: 'short', day: 'numeric', month: 'short', ...(conHora ? { hour: '2-digit', minute: '2-digit' } : {})
  })
}
const diaISO = f => f.toLocaleDateString('en-CA', { timeZone: ZONA })
export const yaPaso = iso => !!iso && diaISO(new Date(iso)) < diaISO(new Date())

// "Puerto de Arica, Chile" → "Puerto de Arica"
const corto = lugar => String(lugar || '').split(',')[0].trim()
export function nombrePuerto (lugar, idioma) {
  const n = corto(lugar)
  if (!n) return ''
  return idioma === 'en' ? n.replace(/^Puerto de (.+)$/, 'the port of $1') : n
}

// La frase de arriba del mapa: dónde está y cómo se sabe.
// quien: 'comprador' | 'cooperativa' | '' (página pública)
export function fraseViaje (viaje, { idioma = 'es', quien = '', aproximado = false, exportacion = null, ahora = Date.now() } = {}) {
  const t = textosViaje(idioma)
  const s = viaje?.situacion
  if (!s) return null
  const dia = diaLargo(s.hora, idioma)
  const destino = exportacion?.ciudad_destino || ''
  const donde = s.lugar ? (s.cerca ? t.cerca(s.lugar) : t.en(corto(s.lugar))) : ''

  switch (s.clave) {
    case 'sin_salir':
      return { comprobado: false, icono: 'schedule', texto: t.sinSalir }
    case 'entregado': {
      const confirmo = s.pruebas?.includes('comprador')
      const por = quien === 'comprador' ? (confirmo ? t.loConfirmaste : t.faltaConfirmes) : (confirmo ? t.entregadoPor.comprador : t.entregadoPor.cooperativa)
      return { comprobado: true, icono: 'where_to_vote', texto: `${t.entregado(dia)} ${por}` }
    }
    case 'en_puerto':
      return { comprobado: true, icono: 'anchor', texto: t.enPuerto(nombrePuerto(s.lugar, idioma) || t.puerto, dia) }
    case 'en_mar':
      return { comprobado: true, icono: 'directions_boat', texto: t.enMar(destino, corto(s.lugar), dia), ayuda: t.marAyuda }
    case 'en_destino':
      return { comprobado: true, icono: 'flag', texto: t.enDestino(corto(s.lugar) || t.costa(exportacion?.pais_destino), dia) }
    default: {
      if (aproximado) return { comprobado: true, icono: 'local_shipping', texto: t.enCaminoPublico(donde, dia), ayuda: t.publicoAyuda }
      if (s.pruebas?.includes('gps')) {
        const minutos = Math.max(0, Math.round((ahora - new Date(s.hora).getTime()) / 60000))
        return { comprobado: true, icono: 'my_location', texto: t.vistoGps(donde, t.hace(minutos)) }
      }
      return { comprobado: true, icono: 'local_shipping', texto: t.vistoCoop(donde, dia) }
    }
  }
}

// Lo que va al costado de la frase: atrasado, a tiempo, sin noticias
export function alertasViaje (viaje, { idioma = 'es', vencida = false } = {}) {
  const t = textosViaje(idioma)
  if (!viaje?.salio || viaje.entregado) return []
  const lista = []
  if (viaje.atraso_dias > 0) lista.push({ clave: 'atraso', icono: 'running_with_errors', texto: t.atrasado(viaje.atraso_dias), tono: 'mal' })
  if (viaje.sin_noticias) {
    const { desde, en_mar: enMar } = viaje.sin_noticias
    lista.push({ clave: 'noticias', icono: 'wifi_off', texto: (enMar ? t.sinNoticiasMar : t.sinNoticias)(diaLargo(desde, idioma)), tono: enMar ? 'neutro' : 'mal' })
  }
  if (!lista.length && !vencida && viaje.llegada_plan) lista.push({ clave: 'tiempo', icono: 'check_circle', texto: t.aTiempo, tono: 'bien' })
  return lista
}
