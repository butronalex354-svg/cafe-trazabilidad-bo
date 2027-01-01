// Si se cambia rápido de parcela, de lote o de filtro con internet lento, la
// respuesta del primero puede llegar DESPUÉS que la del segundo y quedarían a
// la vista los datos equivocados. Solo vale lo último que se pidió:
//
//   const vigente = turno('clima')
//   const { data } = await api.get(...)
//   if (vigente()) this.clima = data
const turnos = new Map()

export function turno (clave) {
  const mio = (turnos.get(clave) || 0) + 1
  turnos.set(clave, mio)
  return () => turnos.get(clave) === mio
}
