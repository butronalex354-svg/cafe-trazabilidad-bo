// Entrar con Google sale de la pagina y vuelve con la sesion en la direccion.
// Antes de salir se deja una marca en este navegador; al volver tiene que
// estar. Asi un enlace armado por otra persona ("entra por aqui") no puede
// meterte en una cuenta que no es la tuya.
const CLAVE = 'google_inicio'
const VALE_POR = 15 * 60 * 1000

export function marcarInicioGoogle () {
  try { localStorage.setItem(CLAVE, String(Date.now())) } catch { /* sin almacenamiento */ }
}

export function usarInicioGoogle (ahora = Date.now()) {
  try {
    const salida = Number(localStorage.getItem(CLAVE))
    localStorage.removeItem(CLAVE)
    return salida > 0 && ahora - salida >= 0 && ahora - salida < VALE_POR
  } catch {
    return false
  }
}
