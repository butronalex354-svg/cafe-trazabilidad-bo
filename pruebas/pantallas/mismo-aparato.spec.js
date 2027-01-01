// El mismo celular o la misma compu para dos personas: la segunda no puede ver nada de la primera.
import { test, expect, como, ir, quieta, entrar, sesion, CLAVE, API } from './apoyo.js'

const texto = (page) => page.locator('body').innerText()
// Una sesión propia de esta prueba (al salir, el servidor la borra y las demás pruebas siguen con la suya)
const nueva = async (quien) => (await fetch(`${API}/api/login`, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ email: `${quien}@pruebas.test`, password: CLAVE }) })).json()
const salir = async (page) => {
  await page.getByText('Cerrar sesión').first().click()
  await expect(page).toHaveURL(/#\/$/)
}

test('sale Ana y entra Beto: no queda nada de Ana', async ({ page }) => {
  await como(page, await nueva('ana'))
  for (const p of ['parcelas', 'produccion', 'monitoreo', 'procesamiento', 'calidad', 'inventario', 'historial']) await ir(page, `/productor/${p}`)
  expect(await texto(page)).toContain('Ana')
  await salir(page)
  await page.getByRole('link', { name: /Ingresar|Entrar/ }).or(page.getByRole('button', { name: /Ingresar|Entrar/ })).first().click()
  await entrar(page, 'beto@pruebas.test', CLAVE)
  await expect(page).toHaveURL(/#\/productor$/)
  // Por el menú, sin volver a abrir la página (al abrirla de nuevo, la memoria se borra sola)
  for (const nombre of ['parcelas', 'produccion', 'monitoreo', 'procesamiento', 'calidad', 'inventario', 'historial']) {
    await page.evaluate((r) => { window.location.hash = r }, `#/productor/${nombre}`)
    await expect(page).toHaveURL(new RegExp(`/productor/${nombre}$`))
    await quieta(page)
    const t = await texto(page)
    for (const deAna of ['Santa Rosa', 'Ana Prueba', 'Santa Fe', 'Caturra', 'LOTE-']) expect(t, `${nombre} muestra «${deAna}», que es de Ana`).not.toContain(deAna)
  }
})

test.describe('con internet lento', () => {
  // El pedido de Ana queda a medias: es justo lo que se prueba
  test.use({ permitidos: [/AxiosError|CanceledError/] })
  test('una respuesta atrasada de la cuenta anterior no cierra la nueva ni muestra sus datos', async ({ page }) => {
    await como(page, await nueva('ana'), { ruta: '/productor' })
    let soltar
    const espera = new Promise((r) => { soltar = r })
    await page.route(`${API}/api/parcelas`, async (ruta) => {
      if (!ruta.request().headers().authorization?.includes('|')) return ruta.continue()
      await espera
      await ruta.continue() // ya con la sesión de Ana borrada: contesta 401
    }, { times: 1 })
    await page.evaluate(() => { window.location.hash = '#/productor/parcelas' })
    await expect(page).toHaveURL(/parcelas$/)
    await salir(page)
    await page.goto('/#/login')
    await entrar(page, 'beto@pruebas.test', CLAVE)
    await expect(page).toHaveURL(/#\/productor$/)
    soltar()
    await page.waitForTimeout(1500)
    await expect(page).toHaveURL(/#\/productor$/)
    expect(await page.evaluate(() => JSON.parse(localStorage.getItem('user') || sessionStorage.getItem('user')).nombre)).toBe('Beto Prueba')
  })
})

test('dos pestañas: si en una se sale, la otra también', async ({ page, context }) => {
  const s = await nueva('carla')
  await como(page, s, { ruta: '/comprador' })
  const otra = await context.newPage()
  await otra.goto('/#/comprador/pedidos')
  await expect(otra.getByText('Mis pedidos').first()).toBeVisible()
  await salir(page)
  await expect(otra).toHaveURL(/#\/(login.*)?$/)
})

test('dos pestañas: cada una sigue con su propia cuenta si no marcó «Recordarme»', async ({ page, context }) => {
  await ir(page, '/login')
  await entrar(page, 'carla@pruebas.test', CLAVE)
  await expect(page).toHaveURL(/#\/comprador$/)
  const otra = await context.newPage()
  await otra.goto('/#/login')
  await otra.evaluate((s) => { localStorage.setItem('token', s.token); localStorage.setItem('user', JSON.stringify(s.user)) }, sesion('ana'))
  await otra.goto('/#/productor')
  await ir(page, '/comprador/pedidos')
  await page.reload()
  await quieta(page)
  await expect(page).toHaveURL(/#\/comprador\/pedidos$/)
  expect(await texto(page)).not.toContain('Ana Prueba')
})
