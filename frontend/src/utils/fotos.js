import { api } from '@/boot/axios'
import { sinRecargar } from '@/utils/enVivo'

// Fotos de la entrega (los sacos de café al llegar). Una foto de celular pesa
// 3 a 12 MB: antes de subirla se achica en el mismo teléfono, así sale rápido
// aunque la señal sea mala. De paso se le quitan los datos escondidos (el
// lugar exacto donde se sacó, el modelo del celular).
export const MAX_FOTOS = 4
const LADO_MAXIMO = 1600
const PESO_MAXIMO = 5 * 1024 * 1024
const TIPOS = ['image/jpeg', 'image/png', 'image/webp']

async function abrir (archivo) {
  if ('createImageBitmap' in window) {
    try {
      return await createImageBitmap(archivo, { imageOrientation: 'from-image' })
    } catch { /* se prueba de la otra forma */ }
  }
  const url = URL.createObjectURL(archivo)
  try {
    const img = new Image()
    img.src = url
    await img.decode()
    return img
  } finally {
    setTimeout(() => URL.revokeObjectURL(url), 5000)
  }
}

// Devuelve la foto lista para subir, o null si ese archivo no es una foto
export async function achicarFoto (archivo) {
  let imagen
  try {
    imagen = await abrir(archivo)
  } catch {
    return null
  }
  try {
    const ancho = imagen.naturalWidth || imagen.width
    const alto = imagen.naturalHeight || imagen.height
    const escala = Math.min(1, LADO_MAXIMO / Math.max(ancho, alto))
    const lienzo = document.createElement('canvas')
    lienzo.width = Math.max(1, Math.round(ancho * escala))
    lienzo.height = Math.max(1, Math.round(alto * escala))
    const pincel = lienzo.getContext('2d')
    pincel.fillStyle = '#fff'
    pincel.fillRect(0, 0, lienzo.width, lienzo.height)
    pincel.drawImage(imagen, 0, 0, lienzo.width, lienzo.height)
    imagen.close?.()
    const datos = await new Promise(resolve => lienzo.toBlob(resolve, 'image/jpeg', 0.82))
    if (!datos) throw new Error('sin datos')
    return new File([datos], 'foto.jpg', { type: 'image/jpeg' })
  } catch {
    // Se abrió pero el celular no pudo achicarla (poca memoria): si el servidor la acepta, va como está
    return TIPOS.includes(archivo.type) && archivo.size <= PESO_MAXIMO ? archivo : null
  }
}

// Las sube de a una: si se corta la señal, las que ya subieron no se pierden.
// Devuelve las que subieron, las que faltan y el error (si hubo).
export function subirFotos (ruta, fotos, alAvanzar = () => {}) {
  return sinRecargar(async () => {
    const subidas = []
    for (let i = 0; i < fotos.length; i++) {
      alAvanzar(i + 1, fotos.length)
      const form = new FormData()
      form.append('foto', fotos[i])
      try {
        const { data } = await api.post(ruta, form)
        subidas.push(data)
      } catch (error) {
        return { subidas, faltan: fotos.slice(i), error }
      }
    }
    return { subidas, faltan: [], error: null }
  })
}
