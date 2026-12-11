import { api } from '@/boot/axios'

// Descarga un archivo que da el backend (documentos de exportacion,
// certificaciones). Se pide con axios y no con un enlace directo porque las
// rutas privadas necesitan el token de la sesion.
export async function descargarDesdeApi (ruta, nombre = 'documento') {
  const { data } = await api.get(ruta, { responseType: 'blob' })
  const url = URL.createObjectURL(data)
  const a = document.createElement('a')
  a.href = url
  a.download = nombre
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(url), 10000)
}

// El backend responde los errores en JSON, pero con responseType blob llegan
// como Blob: esto saca el mensaje para mostrarlo.
export async function mensajeDeError (err, porDefecto) {
  const data = err?.response?.data
  if (data instanceof Blob) {
    try {
      return JSON.parse(await data.text()).message || porDefecto
    } catch {
      return porDefecto
    }
  }
  return data?.message || porDefecto
}

// Arma el FormData de un formulario con archivo (los booleanos van como 1/0,
// que es lo que entiende la validacion "boolean" de Laravel)
export function aFormData (datos) {
  const form = new FormData()
  for (const [clave, valor] of Object.entries(datos)) {
    if (valor === null || valor === undefined || valor === '') continue
    form.append(clave, typeof valor === 'boolean' ? (valor ? '1' : '0') : valor)
  }
  return form
}
