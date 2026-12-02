// Datos de la cuenta que la persona todavía no anotó (los calcula el backend
// en GET /me/resumen -> faltantes). Mientras falte algo, el sistema le avisa:
// un puntito en el engranaje, un aviso al entrar y un recuadro en Ajustes.
const NOMBRES = {
  telefono: 'tu celular',
  entidad_verificadora: 'tu entidad',
  acreditacion: 'tu N° de acreditación'
}

function unir (partes) {
  if (partes.length <= 1) return partes[0] || ''
  return partes.slice(0, -1).join(', ') + ' y ' + partes[partes.length - 1]
}

export function textoFaltantes (faltantes = []) {
  return `Te falta registrar ${unir(faltantes.map(f => NOMBRES[f] || f))}`
}

export function motivoFaltantes (rol) {
  return {
    productor: 'Así el verificador y el administrador te pueden llamar si pasa algo con tus lotes.',
    verificador: 'Así los productores y el administrador saben quién verificó y te pueden contactar.',
    administrador: 'Así te pueden contactar si hay un problema con el sistema.'
  }[rol] || 'Así te pueden contactar si hace falta.'
}
