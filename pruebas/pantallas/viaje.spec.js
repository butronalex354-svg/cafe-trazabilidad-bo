// El viaje del café: lo que ve el comprador, lo que NO ve el que escanea el QR, y el celular del chofer.
import { test, expect, como, ir, quieta, pedir, sesion, lote, enlaceChofer, foto, ventana, API, CELULAR } from './apoyo.js'

const plano = async (l) => (await l.innerText()).replace(/\s+/g, ' ')

test('el comprador ve dónde está, quién lo lleva y los pasos', async ({ page }) => {
  await como(page, 'carla', { ruta: '/comprador/compras' })
  const c = (clave) => page.locator('.compra', { hasText: lote(clave).codigo })
  await expect(c('gps').locator('.situacion')).toContainText(/Visto (en|cerca de) .* hace \d+ min, por el GPS del chofer/)
  const t = await plano(c('gps'))
  expect(t).toMatch(/Luis Chofer · placa 1234-ABC/)
  expect(t).toMatch(/Precinto:? ?BO-778/)
  expect(t).toMatch(/500 kg · 10 sacos/)
  await expect(c('vendido').locator('.situacion')).toContainText(/Calculado, sin confirmar/i)
  await expect(c('barco').locator('.situacion')).toBeVisible()
})

test('el QR dice por dónde va, sin el lugar exacto ni los datos del chofer', async ({ page }) => {
  const { codigo, id } = lote('gps')
  await ir(page, `/trazabilidad/${codigo}`)
  await expect(page.locator('.situacion')).toContainText(/cerca de/)
  const t = await plano(page.locator('body'))
  const crudo = JSON.stringify([await pedir(null, 'GET', `/trazabilidad/${codigo}`), await pedir(null, 'GET', `/trazabilidad/${codigo}/seguimiento`)])
  for (const privado of ['Luis Chofer', '1234-ABC', 'BO-778', 'Tostadora Carla', 'carla@pruebas.test', '71234567 ', '-17.95', '-67.12,']) {
    expect(t, privado).not.toContain(privado)
    expect(crudo, privado).not.toContain(privado)
  }
  expect((await pedir('dario', 'GET', `/comprador/compras/${id}/seguimiento`, null, false)).estado).toBe(404)
  expect((await pedir('ana', 'GET', `/administrador/lotes/${id}/seguimiento`, null, false)).estado).toBe(403)
})

test.describe('el celular del chofer', () => {
  test.use({ ...CELULAR, permissions: ['geolocation'], geolocation: { latitude: -16.5123, longitude: -68.1987, accuracy: 15 }, permitidos: [/AxiosError|ERR_|Network Error|CORS/] })
  test('pide permiso, comparte, guarda sin señal y lo manda al volver', async ({ page, context }) => {
    const ruta = `/chofer/${enlaceChofer('chofer_nuevo')}`
    // Sin aceptar, el servidor no recibe nada
    const punto = { posiciones: [{ lat: -16.5, lng: -68.1, precision_m: 10, registrado_en: new Date().toISOString() }] }
    expect((await pedir(null, 'POST', `${ruta}/posiciones`, punto, false)).estado).toBe(409)

    await context.route(`${API}/api/**`, (r) => r.abort('internetdisconnected'))
    await ir(page, ruta)
    await expect(page.getByText('No hay señal')).toBeVisible()
    await context.unroute(`${API}/api/**`)
    await page.getByRole('button', { name: 'Probar otra vez' }).click()

    await expect(page.getByText('Antes de empezar, lee esto')).toBeVisible()
    await expect(page.getByText('Compartiendo tu ubicación')).toHaveCount(0)
    await page.getByRole('button', { name: 'Acepto y empiezo' }).click()
    await expect(page.getByText(/Último envío/)).toBeVisible()
    const seguir = async () => (await pedir('admin', 'GET', `/administrador/lotes/${lote('vendido').id}/seguimiento`)).ultima_posicion_gps
    expect((await seguir()).lat).toBeCloseTo(-16.5123, 3)

    // Túnel: 50 km más adelante sin señal
    await context.route(`${API}/api/**`, (r) => r.abort('internetdisconnected'))
    await context.setGeolocation({ latitude: -16.95, longitude: -68.05, accuracy: 15 })
    await expect.poll(() => page.evaluate(() => Object.entries(localStorage).filter(([k]) => k.startsWith('chofer_cola')).map(([, v]) => JSON.parse(v).length)[0])).toBeGreaterThan(0)
    await context.unroute(`${API}/api/**`)
    await page.evaluate(() => window.dispatchEvent(new Event('online')))
    await expect.poll(async () => (await seguir()).lat).toBeCloseTo(-16.95, 2)

    await page.locator('input[type=file]').last().setInputFiles([foto('carga.png', 500)])
    await page.getByRole('button', { name: /Mandar/ }).click()
    await expect.poll(async () => (await pedir('admin', 'GET', '/administrador/lotes-exportados')).find((l) => l.id === lote('vendido').id).fotos_entrega.length).toBe(1)
    await page.getByRole('button', { name: 'Dejar de compartir' }).click()
    await expect(page.getByRole('button', { name: 'Empezar a compartir mi ubicación' })).toBeVisible()
  })
})

test('el administrador maneja el enlace, la carga y los documentos', async ({ page, context }) => {
  await context.grantPermissions(['clipboard-read', 'clipboard-write'])
  const { id, codigo } = lote('barco')
  await como(page, 'admin', { ruta: `/administrador/exportacion?ver=${id}` })
  const fila = page.locator(`#lote-${id}`)
  await fila.getByRole('button', { name: 'Crear enlace' }).click()
  await expect(ventana(page).getByText('Ubicación en vivo del chofer')).toBeVisible()
  await ventana(page).getByRole('button', { name: 'Copiar enlace' }).click()
  const enlace = await page.evaluate(() => navigator.clipboard.readText())
  const token = enlace.split('/chofer/')[1].split(/\s/)[0]
  expect((await pedir(null, 'GET', `/chofer/${token}`)).codigo).toBe(codigo)
  await ventana(page).getByRole('button', { name: 'Desactivar' }).click()
  await page.locator('.q-dialog').last().getByRole('button', { name: /OK|Sí|Desactivar/ }).last().click()
  await expect.poll(async () => (await pedir(null, 'GET', `/chofer/${token}`, null, false)).estado).toBe(404)
  await page.keyboard.press('Escape')
  await expect(page.locator('.q-dialog')).toHaveCount(0)

  await fila.locator('.accion--documentos').getByRole('button', { name: /documento/i }).last().click()
  await ventana(page).locator('input[type=file]').setInputFiles({ name: 'origen.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n%%EOF') })
  await ventana(page).getByLabel('Número (opcional)').fill('CO-55')
  await ventana(page).getByRole('button', { name: 'Subir' }).click()
  await expect(page.locator('.q-dialog', { hasText: 'Subir documento de exportación' })).toHaveCount(0)
  await quieta(page)
  const [d] = (await pedir('admin', 'GET', '/administrador/lotes-exportados')).find((l) => l.id === id).documentos
  expect(d.numero).toBe('CO-55')
  // Lo baja su comprador; otro comprador no
  const bajar = async (quien) => (await fetch(`${API}/api/comprador/compras/${id}/documentos/${d.id}`, { headers: { Accept: 'application/json', Authorization: `Bearer ${sesion(quien).token}` } })).status
  expect([await bajar('carla'), await bajar('dario')]).toEqual([200, 404])
})
