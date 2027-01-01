// Lo que cuida la sesión y los datos a la vista cuando hay dos pestañas, internet lento o un enlace ajeno.
import test, { beforeEach } from 'node:test'
import assert from 'node:assert/strict'

const guardado = () => {
  const m = new Map()
  return { getItem: (k) => m.get(k) ?? null, setItem: (k, v) => m.set(k, String(v)), removeItem: (k) => m.delete(k) }
}
const poner = (nombre, valor) => Object.defineProperty(globalThis, nombre, { value: valor, configurable: true, writable: true })
beforeEach(() => { poner('localStorage', guardado()); poner('sessionStorage', guardado()) })
poner('localStorage', guardado())
poner('sessionStorage', guardado())

const { clearAuth, getToken, getUser, setAuth, updateStoredUser } = await import('../../frontend/src/utils/authStorage.js')
const { marcarInicioGoogle, usarInicioGoogle } = await import('../../frontend/src/utils/inicioGoogle.js')
const { turno } = await import('../../frontend/src/utils/turno.js')
const { anotarFalla, anotarRespuesta, empezarPantalla, sinConexion, sinNada } = await import('../../frontend/src/utils/conexion.js')
const { alertasViaje, fraseViaje, nombrePuerto, TEXTOS_VIAJE, yaPaso } = await import('../../frontend/src/utils/viaje.js')

test('"recordarme" guarda la sesión; sin él dura lo que la pestaña', () => {
  setAuth('t1', { nombre: 'Ana' }, true)
  assert.equal(localStorage.getItem('token'), 't1')
  setAuth('t2', { nombre: 'Beto' }, false)
  assert.equal(localStorage.getItem('token'), null)
  assert.equal(getToken(), 't2')
  clearAuth()
  assert.deepEqual([getToken(), getUser()], [null, null])
})

test('la sesión de esta pestaña manda sobre la que guardó otra', () => {
  setAuth('mio', { nombre: 'Ana' }, false)
  localStorage.setItem('token', 'de otra persona')
  localStorage.setItem('user', '{"nombre":"Otra"}')
  assert.equal(getToken(), 'mio')
  assert.equal(getUser().nombre, 'Ana')
  updateStoredUser({ nombre: 'Ana María' })
  assert.equal(getUser().nombre, 'Ana María')
  assert.equal(JSON.parse(localStorage.getItem('user')).nombre, 'Otra')
})

test('si lo guardado se dañó, es como no haber entrado', () => {
  localStorage.setItem('token', 't')
  localStorage.setItem('user', '{"nombre":')
  assert.equal(getUser(), null)
})

test('entrar con Google vale una sola vez, un rato, y solo si salió de aquí', () => {
  assert.equal(usarInicioGoogle(), false) // un enlace que armó otra persona
  marcarInicioGoogle()
  assert.equal(usarInicioGoogle(), true)
  assert.equal(usarInicioGoogle(), false) // ya se usó
  marcarInicioGoogle()
  assert.equal(usarInicioGoogle(Date.now() + 16 * 60 * 1000), false)
  localStorage.setItem('google_inicio', 'cualquier cosa')
  assert.equal(usarInicioGoogle(), false)
})

test('con internet lento solo vale lo último que se pidió', () => {
  const primero = turno('clima')
  const otraCosa = turno('lotes')
  const segundo = turno('clima')
  assert.deepEqual([primero(), segundo(), otraCosa()], [false, true, true])
})

test('distingue «no hay internet» de «no tienes nada»', () => {
  const pedido = (url, method = 'get') => ({ url, method })
  empezarPantalla()
  anotarFalla({ config: pedido('/parcelas') })
  assert.deepEqual([sinConexion.value, sinNada.value], [true, true])
  anotarRespuesta(pedido('/cosechas')) // llegó una parte: alcanza con un aviso
  assert.deepEqual([sinConexion.value, sinNada.value], [true, false])
  anotarRespuesta(pedido('/parcelas'))
  assert.equal(sinConexion.value, false)
  // Nada de esto es falta de internet
  for (const e of [
    { config: pedido('/parcelas'), response: { status: 403 } },
    { config: pedido('/parcelas'), code: 'ERR_CANCELED' },
    { config: pedido('/parcelas', 'post') },
    { config: pedido('/cambios') },
  ]) anotarFalla(e)
  assert.equal(sinConexion.value, false)
  anotarFalla({ config: pedido('/parcelas'), response: { status: 503 } })
  assert.equal(sinConexion.value, true)
  empezarPantalla()
  assert.equal(sinConexion.value, false)
})

test('la frase del viaje dice solo lo que se comprobó', () => {
  const ahora = new Date('2026-08-10T15:00:00Z').getTime()
  const gps = { situacion: { clave: 'en_camino', hora: '2026-08-10T14:35:00Z', lugar: 'Patacamaya, Bolivia', pruebas: ['gps'] } }
  assert.equal(fraseViaje(gps, { ahora }).texto, 'Visto en Patacamaya hace 25 min, por el GPS del chofer.')
  // En la página del QR no sale el lugar exacto ni cuándo se lo vio
  const publico = fraseViaje({ situacion: { ...gps.situacion, lugar: undefined } }, { ahora, aproximado: true })
  assert.match(publico.texto, /^En camino \(/)
  assert.match(publico.ayuda, /no se muestra el lugar exacto/)
  assert.equal(fraseViaje({ situacion: { clave: 'sin_salir' } }).comprobado, false)
  assert.equal(fraseViaje(null), null)
  const entregado = (pruebas) => fraseViaje({ situacion: { clave: 'entregado', hora: '2026-08-10T15:00:00Z', pruebas } }, { quien: 'comprador' }).texto
  assert.match(entregado(['comprador']), /Lo confirmaste tú\.$/)
  assert.match(entregado(['cooperativa']), /falta que tú lo confirmes\.$/)
})

test('atrasado, a tiempo y sin noticias', () => {
  const claves = (v, o) => alertasViaje(v, o).map((a) => a.clave)
  assert.deepEqual(claves({ salio: true, llegada_plan: '2026-09-01' }), ['tiempo'])
  assert.deepEqual(claves({ salio: true, atraso_dias: 2, sin_noticias: { desde: '2026-08-01' } }), ['atraso', 'noticias'])
  assert.deepEqual(claves({ salio: false, atraso_dias: 2 }), [])
  assert.deepEqual(claves({ salio: true, entregado: true, atraso_dias: 2 }), [])
  assert.equal(alertasViaje({ salio: true, atraso_dias: 1 })[0].texto, 'Va 1 día atrasado')
  assert.equal(nombrePuerto('Puerto de Arica, Chile', 'en'), 'the port of Arica')
  assert.equal(yaPaso('2020-01-01T12:00:00Z'), true)
  assert.equal(yaPaso(new Date().toISOString()), false)
})

test('los textos del viaje están completos en los dos idiomas', () => {
  const claves = (o, antes = '') => Object.entries(o).flatMap(([k, v]) => (v && typeof v === 'object' && !Array.isArray(v) ? claves(v, `${antes}${k}.`) : [`${antes}${k}`])).sort()
  assert.deepEqual(claves(TEXTOS_VIAJE.en), claves(TEXTOS_VIAJE.es))
})
