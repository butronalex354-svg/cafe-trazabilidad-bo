// Internet de verdad: se corta, va lento, el servidor falla, y la gente aprieta dos veces.
import { test, expect, como, ir, quieta, pedir, fallasDe, enlaceChofer, lote, personaNueva, loteListo, ventana, aviso, elegir, ponerHoy, API, CELULAR } from './apoyo.js'

test.use(CELULAR)

const PANTALLAS = {
  admin: ['', '/auditoria', '/archivo', '/exportacion', '/pedidos', '/reclamos', '/buscar', '/catalogos'].map((r) => `/administrador${r}`),
  vera: ['', '/pendientes', '/historial'].map((r) => `/verificador${r}`),
  ana: ['', '/parcelas', '/produccion', '/monitoreo', '/procesamiento', '/calidad', '/inventario', '/historial'].map((r) => `/productor${r}`),
  carla: ['', '/mapa', '/productores', '/guardados', '/pedidos', '/compras', '/avisos'].map((r) => `/comprador${r}`),
  nadie: () => [`/trazabilidad/${lote('en_venta').codigo}`, `/chofer/${enlaceChofer()}`],
}
const AVISA = /conexi[oó]n|señal|internet|no se pud|intent[ae]|error/i

test.describe('sin internet', () => {
  // (los pedidos que fallan quedan anotados en la consola del navegador: aquí es a propósito)
  test.use({ permitidos: [/AxiosError|ERR_|Network Error|CORS policy|50[23] en/] })
  for (const [quien, rutas] of Object.entries(PANTALLAS)) {
    test(`las pantallas de ${quien} lo dicen, en vez de inventar que no hay nada`, async ({ page, context }) => {
      await como(page, quien === 'nadie' ? null : quien)
      await ir(page, '/no-existe')
      await context.route(`${API}/api/**`, (r) => r.abort('internetdisconnected'))
      const mal = {}
      for (const ruta of typeof rutas === 'function' ? rutas() : rutas) {
        await ir(page, '/no-existe')
        await ir(page, ruta)
        const fallas = await fallasDe(page)
        const t = await page.locator('body').innerText()
        if (/Todavía no|No hay solicitudes|No hay lotes|No encontramos/.test(t)) fallas.push(`miente: «${t.match(/.{0,30}(Todavía no|No hay solicitudes|No hay lotes|No encontramos).{0,40}/)[0]}»`)
        if (!AVISA.test(t)) fallas.push(`no avisa: «${t.replace(/\s+/g, ' ').slice(-250)}»`)
        if (fallas.length) mal[ruta] = fallas
      }
      expect(mal).toEqual({})
    })
  }

  test('al volver el internet, la pantalla se carga sola; con el botón, al momento', async ({ page, context }) => {
    await como(page, 'ana')
    await ir(page, '/no-existe')
    await context.route(`${API}/api/**`, (r) => r.abort('internetdisconnected'))
    await ir(page, '/productor/parcelas')
    await expect(page.getByText('No hay conexión')).toBeVisible()
    await context.unroute(`${API}/api/**`)
    await page.getByRole('button', { name: 'Reintentar' }).click()
    await expect(page.getByText('Santa Rosa').first()).toBeVisible()
    await expect(page.getByText('No hay conexión')).toHaveCount(0)

    await context.route(`${API}/api/**`, (r) => r.abort('internetdisconnected'))
    await ir(page, '/productor/calidad')
    await expect(page.getByText('No hay conexión')).toBeVisible()
    await context.unroute(`${API}/api/**`)
    await page.evaluate(() => window.dispatchEvent(new Event('online')))
    await expect(page.getByText('Santa Rosa').first()).toBeVisible()
  })

  test('si falla solo una parte, se ve lo demás con un aviso', async ({ page, context }) => {
    await como(page, 'ana')
    await ir(page, '/no-existe')
    await context.route(`${API}/api/productor/certificaciones`, (r) => r.fulfill({ status: 503, body: 'x', headers: { 'Access-Control-Allow-Origin': '*' } }))
    await ir(page, '/productor/parcelas')
    await expect(page.getByText('Santa Rosa').first()).toBeVisible()
    await expect(page.getByText('lo que ves puede estar incompleto')).toBeVisible()
  })
})

test('en la misma pestaña, otro código muestra el otro lote', async ({ page }) => {
  await ir(page, `/trazabilidad/${lote('en_venta').codigo}`)
  await expect(page.getByText(lote('en_venta').codigo).first()).toBeVisible()
  await ir(page, `/trazabilidad/${lote('barco').codigo}`)
  await expect(page.getByText(lote('barco').codigo).first()).toBeVisible()
  await expect(page.getByText(lote('en_venta').codigo)).toHaveCount(0)
})

test('con internet lento, al cambiar rápido de lote quedan los datos del último', async ({ page }) => {
  const yo = await personaNueva('productor', 'Lento Dos Lotes')
  const a = await loteListo(yo)
  const parcela = (await pedir(yo, 'GET', '/parcelas'))[0]
  const b = await pedir(yo, 'POST', '/cosechas', { parcela_id: parcela.id, fecha: new Date().toISOString().slice(0, 10), cantidad: 50, variedad_cafe: 'Bourbon' })
  await como(page, yo, { ruta: '/productor/procesamiento' })
  // El primero que elige tiene 3 etapas y llega tarde; el segundo no tiene ninguna
  await page.route(`${API}/api/etapas-procesamiento?cosecha_id=${a.id}`, async (r) => { await new Promise((f) => setTimeout(f, 1500)); await r.continue() })
  await elegir(page, 'Lote (cosecha)', new RegExp(a.codigo))
  await elegir(page, 'Lote (cosecha)', new RegExp(b.codigo_trazabilidad))
  await page.waitForTimeout(2200)
  await expect(page.getByText('Responsable: Él mismo').or(page.getByText('Él mismo'))).toHaveCount(0)
})

test('apretar dos veces «Guardar» guarda una sola vez', async ({ page }) => {
  const yo = await personaNueva('productor', 'Dos Veces')
  await como(page, yo, { ruta: '/productor/parcelas' })
  await page.route(`${API}/api/parcelas`, async (r) => { if (r.request().method() === 'POST') await new Promise((f) => setTimeout(f, 800)); await r.continue() })
  await page.getByRole('button', { name: 'Nueva parcela' }).click()
  await ventana(page).getByLabel('Nombre de la parcela').fill('Una sola')
  const guardar = ventana(page).getByRole('button', { name: 'Guardar' })
  await guardar.dblclick()
  await guardar.click({ force: true, noWaitAfter: true }).catch(() => {})
  await aviso(page, 'Parcela guardada')
  await page.waitForTimeout(500)
  expect(await pedir(yo, 'GET', '/parcelas')).toHaveLength(1)
})

test('si el guardado falla, lo escrito no se pierde', async ({ page }) => {
  const yo = await personaNueva('productor', 'No Pierde')
  await loteListo(yo)
  await como(page, yo, { ruta: '/productor/monitoreo' })
  await page.getByRole('button', { name: 'Nueva observación' }).click()
  await ponerHoy(ventana(page))
  await ventana(page).getByLabel('Nota').fill('Un texto largo que costó escribir')
  await page.route(`${API}/api/observaciones`, (r) => r.abort('internetdisconnected'), { times: 1 })
  await ventana(page).getByRole('button', { name: 'Guardar' }).click()
  await expect(page.locator('.q-notification.bg-negative').last()).toBeVisible()
  await expect(ventana(page).getByLabel('Nota')).toHaveValue('Un texto largo que costó escribir')
  await ventana(page).getByRole('button', { name: 'Guardar' }).click()
  await expect(page.locator('.q-dialog')).toHaveCount(0)
  await expect(page.getByText('Un texto largo que costó escribir')).toBeVisible()
})
