// Regla de contrasena IGUAL a la del backend (Password::min(8)->letters()->numbers()),
// para avisar mientras se escribe y no recien al guardar.
export const MENSAJE_PASSWORD = 'Mínimo 8 caracteres, con letras y números'

export function passwordValida (valor) {
  return !!valor && valor.length >= 8 && /\p{L}/u.test(valor) && /\p{N}/u.test(valor)
}

// Para :rules de q-input
export const reglaPassword = (valor) => passwordValida(valor) || MENSAJE_PASSWORD

// Lo mismo para las pantallas que también ven compradores de afuera (registro)
export const MENSAJE_PASSWORD_EN = 'At least 8 characters, with letters and numbers'
export const reglaPasswordIdioma = (idioma) => (valor) => passwordValida(valor) || (idioma === 'en' ? MENSAJE_PASSWORD_EN : MENSAJE_PASSWORD)

// Mensaje claro cuando el backend rechaza los datos (422), en vez del generico "Datos invalidos".
export function mensajeDeError (err, porDefecto, idioma = 'es') {
  const errores = err.response?.data?.errors || {}
  const en = idioma === 'en'
  if (errores.password || errores.password_nueva) return (en ? MENSAJE_PASSWORD_EN : MENSAJE_PASSWORD) + '.'
  if (errores.email) return en ? 'The email is not valid or is already registered.' : 'El correo no es válido o ya está registrado.'
  return err.response?.data?.message || porDefecto
}
