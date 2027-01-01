// Aprieta TODOS los botones de todas las pantallas. Nada se guarda de verdad (el servidor contesta «no se pudo»): se
// mira que ninguno rompa la página, deje una ventana vacía o muestre algo raro.
import { test, expect, como, fallasDe, quieta, lote, enlaceChofer, API, CELULAR } from './apoyo.js'

// (el «no se pudo» de mentira deja estos dos avisos en la consola del navegador)
test.use({ ...CELULAR, permitidos: [/AxiosError|CanceledError/] })

const PANTALLAS = {
  admin: ['/administrador', '/administrador/auditoria', '/administrador/archivo', '/administrador/pedidos', '/administrador/exportacion', '/administrador/reclamos', '/administrador/buscar', '/administrador/catalogos'],
  vera: ['/verificador', '/verificador/historial'],
  ana: ['/productor', '/productor/parcelas', '/productor/produccion', '/productor/inventario', '/productor/monitoreo', '/productor/procesamiento', '/productor/calidad', '/productor/historial'],
  carla: ['/comprador', '/comprador/mapa', '/comprador/productores', '/comprador/guardados', '/comprador/pedidos', '/comprador/compras', '/comprador/avisos'],
  'sin cuenta': ['/', '/registro', '/login', '/trazabilidad/…', '/chofer/…'],
}
const APRETABLE = '.q-btn, button, [role=button], .q-item--clickable, .cursor-pointer, .q-field--labeled.q-select'
// Salen de la página o de la sesión: se prueban en entrar.spec.js
// (y el de día y noche: cada pantalla se prueba entera con los dos)
const NO_TOCAR = /cerrar sesión|salir|google|whatsapp|ingresar al sistema|modo oscuro|dark mode|light_mode|dark_mode/i
// La lista trae muchas filas iguales: con unas cuantas alcanza
const TOPE = 24

const casos = Object.entries(PANTALLAS).flatMap(([quien, rutas]) => rutas.flatMap((nombre) => (quien === 'sin cuenta' ? ['claro'] : ['claro', 'oscuro']).map((tema) => ({ quien, nombre, tema }))))
for (const { quien, nombre, tema } of casos) {
  test(`${tema === 'claro' ? 'de día' : 'de noche'}: los botones de ${quien} en ${nombre}`, async ({ page, context }) => {
    test.setTimeout(200_000)
    const ruta = nombre.replace('/trazabilidad/…', () => `/trazabilidad/${lote('gps').codigo}`).replace('/chofer/…', () => `/chofer/${enlaceChofer()}`)
    await page.addInitScript(() => { window.open = () => null; window.print = () => {} })
    await context.route(`${API}/api/**`, (r) => (r.request().method() === 'GET' ? r.continue() : r.fulfill({ status: 422, json: { message: 'Prueba: no se guardó.' }, headers: { 'Access-Control-Allow-Origin': '*' } })))
    await como(page, quien === 'sin cuenta' ? null : quien, { tema })

    // Abre la pantalla de cero (con otro número en la dirección, el navegador la carga de nuevo). Desde la segunda
    // vez alcanza con esperar a que estén los mismos botones que al principio
    let vez = 0
    let cuantos = 0
    const abrir = async () => {
      await page.goto(`/?v=${++vez}#${ruta}`)
      await quieta(page, { rapido: vez > 1 })
      if (cuantos) await expect.poll(() => page.locator(APRETABLE).count(), { intervals: [60], timeout: 5000 }).toBeGreaterThanOrEqual(cuantos)
      else cuantos = await page.locator(APRETABLE).count()
    }
    const errores = []
    page.on('pageerror', (e) => errores.push(e.message))

    await abrir()
    const firmas = await page.locator(APRETABLE).evaluateAll((es) => es.map((e) => (e.checkVisibility() && !e.closest('.q-drawer') ? (e.getAttribute('aria-label') || e.innerText || e.className).replace(/[\d\s]+/g, ' ').trim().slice(0, 60) : null)))
    const vistas = new Map()
    firmas.forEach((f, i) => { if (f !== null && !NO_TOCAR.test(f) && !vistas.has(f)) vistas.set(f, i) })

    const mal = {}
    for (const [firma, i] of [...vistas].slice(0, TOPE)) {
      errores.length = 0
      // (si quedó tapado o ya no está, es de otra parte de la pantalla)
      await page.locator(APRETABLE).nth(i).click({ timeout: 1500 }).catch(() => {})
      await quieta(page, { rapido: true })
      const raros = await fallasDe(page)
      // Si se abrió una ventana, se aprieta su botón principal con todo vacío
      const d = page.locator('.q-dialog:visible').last()
      if (await d.count()) {
        if (!(await d.innerText()).trim() && !(await d.locator('img, input').count())) raros.push('ventana vacía')
        const principal = d.locator('.q-btn:visible:not([disabled])').last()
        if (await principal.count() && !NO_TOCAR.test(await principal.innerText())) {
          await principal.click({ timeout: 1500 }).catch(() => {})
          await quieta(page, { rapido: true })
          raros.push(...(await fallasDe(page)))
        }
      }
      raros.push(...errores)
      if (raros.length) mal[firma] = [...new Set(raros)]
      // De vuelta a como estaba
      if (new URL(page.url()).hash.split('?')[0] !== `#${ruta}` || await page.locator('.q-dialog, .q-menu').count() || raros.length) await abrir()
    }
    expect(mal).toEqual({})
    expect(vistas.size, 'no encontró botones').toBeGreaterThan(0)
  })
}
