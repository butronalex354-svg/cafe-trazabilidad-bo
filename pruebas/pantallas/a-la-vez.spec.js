// Dos toques o dos personas en el mismo instante. Los pedidos llegan de verdad juntos (hay 4 servidores PHP): si el
// sistema mira primero y guarda después sin cuidarse, aquí se vende dos veces el mismo café.
import { test, expect, pedir, personaNueva, loteListo, CLAVE } from './apoyo.js'

const juntos = (veces, hacer) => Promise.all(Array.from({ length: veces }, (_, i) => hacer(i)))
const bien = (respuestas) => respuestas.filter((r) => r.estado < 300).length
const ninguno500 = (respuestas) => expect(respuestas.map((r) => r.estado).filter((e) => e >= 500)).toEqual([])

let productor, lote, a, b
test.beforeAll(async () => {
  productor = await personaNueva('productor', 'Ala Vez')
  ;[a, b] = [await personaNueva('comprador', 'Compra Uno'), await personaNueva('comprador', 'Compra Dos')]
  lote = await loteListo(productor, { kg: 1000, hasta: 'verificado' })
})

test('del almacén no sale dos veces el mismo café', async () => {
  const otro = await loteListo(productor, { kg: 500 })
  const i = (await pedir(productor, 'GET', '/inventario')).find((x) => x.cosecha_id === otro.id)
  const hay = Number(i.cantidad_disponible)
  const r = await juntos(5, () => pedir(productor, 'POST', `/inventario/${i.id}/salida`, { cantidad: hay * 0.6 }, false))
  ninguno500(r)
  expect(bien(r)).toBe(1)
  expect(Number((await pedir(productor, 'GET', '/inventario')).find((x) => x.id === i.id).cantidad_disponible)).toBeCloseTo(hay * 0.4, 1)
})

test('pedir la verificación varias veces deja una sola', async () => {
  const otro = await loteListo(productor, { kg: 300 })
  const r = await juntos(4, () => pedir(productor, 'POST', `/cosechas/${otro.id}/solicitar-verificacion`, {}, false))
  ninguno500(r)
  expect((await pedir('vera', 'GET', '/verificador/solicitudes')).filter((v) => v.cosecha_id === otro.id)).toHaveLength(1)
})

test('el mismo pedido, el mismo corazón y el mismo correo entran una vez', async () => {
  const pedidos = await juntos(5, () => pedir(a, 'POST', '/comprador/pedidos', { codigo: lote.codigo, cantidad_qq: 2 }, false))
  ninguno500(pedidos)
  expect(await pedir(a, 'GET', '/comprador/pedidos')).toHaveLength(1)
  const corazones = await juntos(5, () => pedir(a, 'POST', '/comprador/guardados', { codigo: lote.codigo }, false))
  ninguno500(corazones)
  expect(await pedir(a, 'GET', '/comprador/guardados')).toHaveLength(1)
  const email = `gemelos.${Date.now()}@pruebas.test`
  const altas = await juntos(4, () => pedir(null, 'POST', '/register', { nombre: 'Gemelo', email, password: CLAVE, password_confirmation: CLAVE, tipo: 'comprador', pais: 'Chile' }, false))
  ninguno500(altas)
  expect(bien(altas)).toBe(1)
})

test('un lote se vende una sola vez, aunque dos personas lo autoricen juntas', async () => {
  const destino = { pais_destino: 'Chile', ciudad_destino: 'Valparaíso', medio_transporte: 'camion', lat_destino: -33.04, lng_destino: -71.61, kg: 200, sacos: 4 }
  const r = await juntos(4, (i) => pedir('admin', 'PUT', `/administrador/lotes/${lote.id}/autorizar-exportacion`, { ...destino, comprador_id: (i % 2 ? a : b).user.comprador?.id, comprador: 'Comprador' }, false))
  ninguno500(r)
  expect(bien(r), JSON.stringify(r.map((x) => x.json?.message))).toBe(1)
  expect((await pedir('admin', 'GET', '/administrador/lotes-exportados')).filter((l) => l.id === lote.id)).toHaveLength(1)
})

test('«Ya me llegó» apretado muchas veces entrega una vez', async () => {
  const otro = await loteListo(productor, { kg: 700, hasta: 'verificado' })
  const id = (await pedir('admin', 'GET', '/administrador/compradores')).find((c) => JSON.stringify(c).includes(b.user.email))?.id
  await pedir('admin', 'PUT', `/administrador/lotes/${otro.id}/autorizar-exportacion`, { pais_destino: 'Chile', ciudad_destino: 'Valparaíso', medio_transporte: 'camion', comprador_id: id, kg: 200, sacos: 4 })
  const r = await juntos(5, () => pedir(b, 'PUT', `/comprador/compras/${otro.id}/recibido`, { llegada: 'bien', puntaje: 85, sacos_recibidos: 4, precinto_llegada: 'ok' }, false))
  ninguno500(r)
  const compra = (await pedir(b, 'GET', '/comprador/compras')).find((l) => l.id === otro.id)
  expect(compra.envios.filter((e) => e.estado === 'entregado')).toHaveLength(1)
})
