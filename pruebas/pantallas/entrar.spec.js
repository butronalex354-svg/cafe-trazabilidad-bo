// Entrar, crear la cuenta, salir, y todo lo que NO debe dejar entrar.
import { test, expect, como, ir, quieta, pedir, sesion, entrar, API, CLAVE, CELULAR } from './apoyo.js'

const ruta = (page) => new URL(page.url()).hash.slice(1)

test('con la contraseña mal no entra, con la buena sí', async ({ page }) => {
  await ir(page, '/login')
  await entrar(page, 'ana@pruebas.test', 'NoEsEsta1')
  await expect(page.getByText('Credenciales incorrectas')).toBeVisible()
  expect(ruta(page)).toBe('/login')
  await entrar(page, 'ana@pruebas.test', CLAVE)
  await expect(page).toHaveURL(/#\/productor$/)
  await expect(page.getByText('Ana Prueba').first()).toBeVisible()
})

test('un comprador crea su cuenta y entra al momento', async ({ page }) => {
  await ir(page, '/registro')
  const claves = page.locator('input[autocomplete="new-password"]')
  await page.getByPlaceholder('Tu nombre completo').fill('Nueva Compradora')
  await page.getByPlaceholder('Elige o escribe').fill('Perú')
  await page.getByPlaceholder('Elige o escribe').press('Tab')
  await page.locator('input[type=email]').fill('nueva@pruebas.test')
  await claves.nth(0).fill('corta1')
  await claves.nth(1).fill('corta1')
  await page.getByRole('button', { name: 'Crear cuenta y entrar' }).click()
  await expect(page.getByText(/Mínimo 8/).first()).toBeVisible()
  expect(ruta(page)).toBe('/registro')
  await expect(claves.nth(0)).toBeFocused() // la página lleva a la casilla que hay que corregir
  await claves.nth(0).fill(CLAVE)
  await claves.nth(1).fill(CLAVE)
  await page.getByRole('button', { name: 'Crear cuenta y entrar' }).click()
  await expect(page).toHaveURL(/#\/comprador/)
  const yo = await page.evaluate(() => JSON.parse(localStorage.getItem('user')))
  expect(yo.rol).toBe('comprador')
})

test('quien pide trabajo no entra hasta que el administrador lo acepta', async ({ page, browser }) => {
  await ir(page, '/registro?tipo=trabajo')
  await page.getByRole('button', { name: /^.*Productor/ }).first().click()
  await page.getByPlaceholder('Tu nombre completo').fill('Rosa Solicitante')
  await page.getByPlaceholder('1234567 LP').fill('555 LP')
  await page.getByPlaceholder('70000000').first().fill('71111111')
  await page.getByPlaceholder('Comunidad / municipio / provincia').fill('Irupana')
  await page.locator('input[type=email]').fill('rosa@pruebas.test')
  for (const n of [0, 1]) await page.locator('input[autocomplete="new-password"]').nth(n).fill(CLAVE)
  await page.getByRole('button', { name: 'Enviar', exact: false }).last().click()
  await expect(page.getByText('¡Listo, solicitud enviada!')).toBeVisible()

  await ir(page, '/login')
  await entrar(page, 'rosa@pruebas.test', CLAVE)
  await expect(page.getByText(/en revisión/)).toBeVisible()

  const otra = await browser.newContext()
  const jefe = await otra.newPage()
  await como(jefe, 'admin', { ruta: '/administrador' })
  const fila = jefe.locator('.solicitud', { hasText: 'rosa@pruebas.test' })
  await fila.getByRole('button', { name: 'Aceptar' }).click()
  await expect(fila).toHaveCount(0)
  await otra.close()

  await entrar(page, 'rosa@pruebas.test', CLAVE)
  await expect(page).toHaveURL(/#\/productor$/)
})

test('con una contraseña temporal solo se puede crear la propia', async ({ page }) => {
  await ir(page, '/login')
  await entrar(page, 'temporal@pruebas.test', 'Temporal99')
  await expect(page).toHaveURL(/#\/cambiar-contrasena$/)
  await page.goto('/#/productor/parcelas')
  await expect(page).toHaveURL(/#\/cambiar-contrasena$/)
  // Ni hablando directo con el servidor
  const token = await page.evaluate(() => localStorage.getItem('token') || sessionStorage.getItem('token'))
  expect((await pedir({ token }, 'GET', '/parcelas', null, false)).estado).toBe(403)
  for (const n of [0, 1]) await page.locator('input[autocomplete="new-password"]').nth(n).fill('MiPropia2026')
  await page.getByRole('button', { name: 'Guardar y entrar' }).click()
  await expect(page).toHaveURL(/#\/productor$/)
  expect((await pedir({ token }, 'GET', '/parcelas', null, false)).estado).toBe(200)
})

for (const [quien, rol] of [['ana', 'productor'], ['vera', 'verificador'], ['carla', 'comprador'], ['admin', 'administrador']]) {
  test(`${rol}: no puede abrir las pantallas de los demás`, async ({ page }) => {
    await como(page, quien, { ruta: `/${rol}` })
    for (const ajena of ['/productor/parcelas', '/verificador', '/comprador/compras', '/administrador', '/administrador/exportacion', '/login', '/registro', '/cambiar-contrasena'].filter((r) => !r.startsWith(`/${rol}`))) {
      await ir(page, ajena)
      expect(ruta(page), `al abrir ${ajena}`).toBe(`/${rol}`)
    }
  })
}

test('sin entrar, pide la cuenta y después lleva a donde quería ir', async ({ page }) => {
  await ir(page, '/productor/inventario')
  expect(ruta(page)).toMatch(/^\/login\?redirect=/)
  await entrar(page, 'ana@pruebas.test', CLAVE)
  await expect(page).toHaveURL(/#\/productor\/inventario$/)
})

test('un enlace tramposo no lleva fuera del sistema después de entrar', async ({ page }) => {
  for (const malo of ['https://malo.test', '//malo.test', '/administrador', 'javascript:alert(1)']) {
    await ir(page, `/login?redirect=${encodeURIComponent(malo)}`)
    await page.reload()
    await entrar(page, 'carla@pruebas.test', CLAVE)
    await expect(page).toHaveURL(/^http:\/\/localhost:9200\/#\/comprador$/)
    await page.evaluate(() => { localStorage.clear(); sessionStorage.clear() })
    await page.reload()
  }
})

test.describe('sesiones que ya no sirven', () => {
  test('si lo guardado en el navegador se daña, se puede volver a entrar', async ({ page }) => {
    for (const roto of ['{{{', 'null', '{}', '[]', '5']) {
      await page.goto('/#/login')
      await page.evaluate((r) => { localStorage.setItem('token', 'x'); localStorage.setItem('user', r) }, roto)
      await page.goto('/#/comprador')
      await page.reload()
      await expect(page.getByRole('button', { name: 'Ingresar al sistema' }), `con ${roto}`).toBeVisible()
    }
  })

  test.describe('vencidas', () => {
    test.use({ permitidos: [/status code 401/] }) // el navegador anota el «no» del servidor
    test('si la sesión venció, avisa y vuelve al ingreso', async ({ page }) => {
      await como(page, { token: '1|noexiste', user: sesion('ana').user })
      await page.goto('/#/productor')
      await expect(page.getByText(/Tu sesión se cerró/)).toBeVisible()
      expect(await page.evaluate(() => localStorage.getItem('token'))).toBeNull()
    })
  })

  test('la dirección de regreso de Google solo sirve si se empezó en este navegador', async ({ page }) => {
    // Un enlace armado por otra persona: «entra por aquí» (te metería en SU cuenta)
    await page.goto(`/#/auth/google/callback?token=${encodeURIComponent(sesion('carla').token)}`)
    await expect(page.getByText('No se pudo iniciar sesión con Google', { exact: false })).toBeVisible()
    expect(await page.evaluate(() => localStorage.getItem('token'))).toBeNull()
    // Empezando aquí, sí
    await page.evaluate(() => localStorage.setItem('google_inicio', String(Date.now())))
    await page.goto('about:blank')
    await page.goto(`/#/auth/google/callback?token=${encodeURIComponent(sesion('carla').token)}`)
    await expect(page).toHaveURL(/#\/comprador$/)
  })
})

test.describe('en el celular', () => {
  test.use(CELULAR)
  test('se puede salir, y la sesión deja de servir en el servidor', async ({ page }) => {
    const s = await (await fetch(`${API}/api/login`, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ email: 'beto@pruebas.test', password: CLAVE }) })).json()
    await como(page, s, { ruta: '/productor' })
    await page.locator('.pestana', { hasText: 'Más' }).click()
    await page.locator('.hoja__salir').click()
    await expect(page).toHaveURL(/#\/$/)
    expect((await pedir(s, 'GET', '/me', null, false)).estado).toBe(401)
    await page.goBack()
    await quieta(page)
    expect(ruta(page)).toMatch(/^\/(login|$)/)
  })
})
