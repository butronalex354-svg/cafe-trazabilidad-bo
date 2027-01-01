// La venta entera, con las cuatro personas: se verifica, se ofrece, se acepta, se exporta y el comprador dice «Ya me llegó».
import { test, expect, como, ir, quieta, pedir, personaNueva, loteListo, elegir, ventana, aviso, foto, CELULAR } from './apoyo.js'

test.describe.configure({ mode: 'serial' })

let productor, comprador, lote
test.beforeAll(async () => {
  productor = await personaNueva('productor', 'Vicente Vende')
  comprador = await personaNueva('comprador', 'Clara Compra')
  lote = await loteListo(productor, { kg: 920 })
  await pedir(productor, 'POST', `/cosechas/${lote.id}/solicitar-verificacion`)
})
const tarjeta = (page, clase) => page.locator(clase, { hasText: lote.codigo }).last()
const pedidoDelAdmin = (page) => page.locator('.q-card', { hasText: lote.codigo }).last()

test('el verificador primero lo observa (con su motivo) y después lo aprueba', async ({ page }) => {
  await como(page, 'vera', { ruta: '/verificador/pendientes' })
  const abrir = async () => {
    await page.locator('.q-item', { hasText: lote.codigo }).getByRole('button', { name: 'Revisar' }).click()
    await expect(ventana(page).getByText('Resolución', { exact: true })).toBeVisible()
    await quieta(page)
  }
  await abrir()
  await elegir(ventana(page), 'Nuevo estado', /Observado/)
  await ventana(page).getByRole('button', { name: 'Guardar resolución' }).click()
  await expect(page.locator('.q-notification.bg-negative').last()).toBeVisible() // sin decir por qué, no
  await ventana(page).getByLabel(/Observaciones/).fill('Falta la foto del secado')
  await ventana(page).getByRole('button', { name: 'Guardar resolución' }).click()
  await aviso(page, 'Verificación actualizada')
  await pedir(productor, 'POST', `/cosechas/${lote.id}/solicitar-verificacion`)

  // El productor cambia algo mientras ella mira: no se aprueba a ciegas
  await ir(page, '/verificador/pendientes')
  await page.reload()
  await quieta(page)
  await abrir()
  await pedir(productor, 'PUT', `/cosechas/${lote.id}/beneficio`, { tipo_proceso: 'lavado', kg_pergamino: 460, kg_oro: 380 })
  await elegir(ventana(page), 'Nuevo estado', 'Verificado')
  await ventana(page).getByRole('button', { name: 'Guardar resolución' }).click()
  await expect(page.locator('.q-notification.bg-warning').last()).toBeVisible()
  await quieta(page)
  await ventana(page).getByRole('button', { name: 'Guardar resolución' }).click()
  await aviso(page, 'Verificación actualizada')
  expect((await pedir(productor, 'GET', '/cosechas'))[0].verificacion.estado).toBe('verificado')
})

test('el comprador lo encuentra y lo pide', async ({ page }) => {
  await como(page, comprador, { ruta: '/comprador' })
  await page.getByLabel(/Buscar/).first().fill(lote.codigo)
  await expect(page.getByRole('button', { name: 'Me interesa' })).toHaveCount(1)
  await quieta(page)
  await page.getByRole('button', { name: 'Me interesa' }).click()
  await ventana(page).getByLabel('¿Cuánto quieres? (opcional)').fill('99999')
  await ventana(page).getByRole('button', { name: 'Enviar pedido' }).click()
  await expect(ventana(page)).toBeVisible() // más de lo que hay: no
  await expect(ventana(page).locator('.text-negative, [role=alert]').first()).toBeVisible()
  await ventana(page).getByLabel('¿Cuánto quieres? (opcional)').fill('5')
  await ventana(page).getByLabel('Mensaje (opcional)').fill('¿Precio en Arica?')
  await ventana(page).getByRole('button', { name: 'Enviar pedido' }).click()
  await expect(page.locator('.q-dialog')).toHaveCount(0)
  await ir(page, '/comprador/pedidos')
  await expect(page.getByText('Esperando respuesta').first()).toBeVisible()
})

test('el administrador le manda una oferta con precio', async ({ page }) => {
  await como(page, 'admin', { ruta: '/administrador/pedidos' })
  await expect(pedidoDelAdmin(page).getByText('¿Precio en Arica?')).toBeVisible()
  await pedidoDelAdmin(page).getByRole('button', { name: 'Hacer oferta' }).click()
  await ventana(page).getByRole('button', { name: 'Mandar la oferta' }).click()
  await expect(ventana(page)).toBeVisible() // sin precio, no
  await ventana(page).getByLabel('Precio *').fill('320.50')
  await ventana(page).getByLabel('Quintales').fill('5')
  await ventana(page).getByLabel('Mensaje (opcional)').fill('Ensacado en yute')
  await ventana(page).getByRole('button', { name: 'Mandar la oferta' }).click()
  await expect(page.locator('.q-dialog')).toHaveCount(0)
  await expect(pedidoDelAdmin(page).getByText(/320,5/).first()).toBeVisible()
})

test('el comprador acepta la oferta', async ({ page }) => {
  await como(page, comprador, { ruta: '/comprador/pedidos' })
  await expect(page.getByText(/320,5/).first()).toBeVisible()
  await page.getByRole('button', { name: 'Aceptar oferta' }).click()
  await ventana(page).getByRole('button', { name: 'Sí, acepto' }).click()
  await expect(page.locator('.q-page').getByText(/Aceptaste la oferta el/).first()).toBeVisible()
  expect((await pedir(comprador, 'GET', '/comprador/pedidos'))[0].estado).toBe('aceptado')
})

test('el administrador se lo vende y lo manda', async ({ page, context }) => {
  await context.route(/nominatim/, (r) => r.fulfill({ headers: { 'Access-Control-Allow-Origin': '*' }, json: [{ lat: '-33.0472', lon: '-71.6127', display_name: 'Valparaíso, Chile', address: { city: 'Valparaíso', country: 'Chile' } }] }))
  await como(page, 'admin', { ruta: '/administrador/pedidos' })
  await pedidoDelAdmin(page).getByRole('link', { name: 'Venderle ahora' }).or(pedidoDelAdmin(page).getByRole('button', { name: 'Venderle ahora' })).click()
  await expect(ventana(page).getByText('Autorizar exportación')).toBeVisible()
  await quieta(page)
  await expect(ventana(page).getByText(/Clara Compra/).first()).toBeVisible() // ya viene elegido
  await ventana(page).getByLabel('País de destino').fill('Chile')
  await page.locator('.q-menu').getByRole('option', { name: 'Chile' }).first().click()
  await ventana(page).getByLabel(/Ciudad o puerto de destino/).fill('Valparaíso')
  await ventana(page).getByRole('button', { name: 'Camión', exact: true }).click()
  await ventana(page).getByLabel('Kilos que se mandan').fill('230')
  await ventana(page).getByLabel('Sacos (opcional)').fill('5')
  await ventana(page).getByRole('button', { name: 'Autorizar' }).click()
  await aviso(page, 'Exportación autorizada')
  const fila = page.locator(`#lote-${lote.id}`)
  await expect(fila).toBeVisible()
  // Otra vez no se puede, aunque se pida directo
  expect((await pedir('admin', 'PUT', `/administrador/lotes/${lote.id}/autorizar-exportacion`, { pais_destino: 'Chile', ciudad_destino: 'Arica', comprador: 'Otro', medio_transporte: 'camion' }, false)).estado).toBe(422)

  await ir(page, `/administrador/exportacion?ver=${lote.id}`)
  await fila.getByRole('button', { name: 'Agregar estado de envío' }).click()
  await elegir(ventana(page), 'Nuevo estado', /tránsito|camino/i)
  await ventana(page).getByLabel('Nota (opcional)').fill('Salió a las 6')
  await ventana(page).getByRole('button', { name: 'Guardar' }).click()
  await expect(page.locator('.q-dialog')).toHaveCount(0)
  expect((await pedir('admin', 'GET', '/administrador/lotes-exportados')).find((l) => l.id === lote.id).envios.at(-1).estado).toBe('en_transito')
})

test.describe('desde el celular', () => {
  test.use(CELULAR)
  test('el comprador sigue el viaje y dice «Ya me llegó», con fotos', async ({ page }) => {
    await como(page, comprador, { ruta: '/comprador/compras' })
    const c = tarjeta(page, '.compra')
    await expect(c.getByText('En camino').first()).toBeVisible()
    await c.getByRole('button', { name: 'Ya me llegó' }).click()
    await ventana(page).getByText('Llegó bien').click()
    await ventana(page).getByLabel(/Cuántos sacos llegaron/).fill('4')
    await expect(ventana(page).getByText(/Salieron 5 y contaste 4/)).toBeVisible()
    await ventana(page).locator('input[type=file][multiple]').last().setInputFiles([{ name: 'falsa.jpg', mimeType: 'image/jpeg', buffer: Buffer.from('no soy una foto') }])
    await expect(ventana(page).getByText(/no es una foto que se pueda abrir/)).toBeVisible()
    await ventana(page).locator('input[type=file][multiple]').last().setInputFiles([foto('sacos.png', 600)])
    await expect(ventana(page).locator('.elegida')).toHaveCount(1)
    await ventana(page).getByLabel(/Tu puntaje/).fill('88')
    await ventana(page).getByRole('button', { name: 'Guardar' }).click()
    await expect(page.locator('.q-dialog')).toHaveCount(0)
    await expect(c.getByText('Llegó bien').first()).toBeVisible()
    await expect(c.locator('.foto img')).toHaveCount(1)
    await expect(c.getByText('Entregado').first()).toBeVisible()
  })

  test('el productor y el QR ven que llegó, sin los datos privados', async ({ page }) => {
    await como(page, productor, { ruta: '/productor/historial' })
    await expect(page.getByText(lote.codigo).first()).toBeVisible()
    await ir(page, `/trazabilidad/${lote.codigo}`)
    await expect(page.getByText(/Entregado/).first()).toBeVisible()
    const t = await page.locator('body').innerText()
    for (const privado of ['Clara Compra', 'clara.compra', '320,5', 'Ensacado en yute']) expect(t).not.toContain(privado)
  })
})
