import { test as base, expect } from '@playwright/test'
import { readFileSync } from 'node:fs'
import { crc32, deflateSync } from 'node:zlib'
import { API, CLAVE, SESIONES, WEB } from '../entorno.js'

export { expect, API, CLAVE, WEB }

const datos = () => JSON.parse(readFileSync(SESIONES, 'utf8'))
export const sesion = (quien) => datos().sesiones[quien]
export const lote = (clave) => datos().lotes[clave]
export const enlaceChofer = (cual = 'chofer') => datos()[cual]

export const CELULAR = { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true }
export const CHICO = { viewport: { width: 360, height: 640 }, hasTouch: true, isMobile: true }
export const COMPU = { viewport: { width: 1366, height: 768 } }

// Un punto gris de 1x1: lo que se ve en lugar del mapa de verdad (las pruebas no salen a internet)
const PUNTO = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mM8cuTIfwAGpgLhzS5lGAAAAABJRU5ErkJggg==', 'base64')

// Cada prueba vigila lo que una persona no ve: un error escondido de la página o un error del sistema. Si alguno es
// a propósito, la prueba lo anota en `permitidos` (un texto o una expresión)
export const test = base.extend({
  permitidos: async ({}, use) => use([]),
  vigilante: [
    async ({ context, permitidos }, use) => {
      const errores = []
      context.on('weberror', (e) => errores.push(`Error de la página: ${e.error().message}`))
      context.on('console', (m) => {
        // (los "no se encontró" los mira la línea de abajo, con su dirección)
        if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) errores.push(`Consola: ${m.text()}`)
      })
      context.on('response', (r) => {
        if (r.status() >= 500 || (r.status() >= 400 && /\.(js|css|png|jpg|svg|woff2?)(\?|$)/.test(r.url()))) {
          errores.push(`${r.status()} en ${r.request().method()} ${r.url()}`)
        }
      })
      await context.route((url) => url.hostname !== 'localhost', (ruta) => {
        const { hostname } = new URL(ruta.request().url())
        if (ruta.request().resourceType() === 'image' || /arcgis|tile/.test(hostname)) return ruta.fulfill({ contentType: 'image/png', body: PUNTO, headers: { 'Access-Control-Allow-Origin': '*' } })
        if (/fonts\./.test(hostname)) return ruta.fulfill({ contentType: 'text/css', body: '' })
        if (/nominatim/.test(hostname)) return ruta.fulfill({ json: [], headers: { 'Access-Control-Allow-Origin': '*' } })
        errores.push(`La página quiso salir a ${hostname}`)
        return ruta.abort()
      })
      await use(errores)
      const malos = errores.filter((e) => !permitidos.some((p) => (p instanceof RegExp ? p.test(e) : e.includes(p))))
      expect([...new Set(malos)], 'errores escondidos').toEqual([])
    },
    { auto: true },
  ],
})

// Deja la sesión de esa persona puesta en el navegador, como si ya hubiera entrado
export async function como (page, quien, { tema, idioma = 'es', ruta } = {}) {
  const s = quien ? (typeof quien === 'string' ? sesion(quien) : quien) : null
  await page.addInitScript(
    ([s, tema, idioma]) => {
      if (sessionStorage.getItem('puesta')) return // solo la primera vez: después manda la página
      sessionStorage.setItem('puesta', '1')
      if (s) {
        localStorage.setItem('token', s.token)
        localStorage.setItem('user', JSON.stringify(s.user))
      }
      if (tema) localStorage.setItem('tema', tema)
      localStorage.setItem('idioma_qr', idioma)
    },
    [s && { token: s.token, user: s.user }, tema, idioma],
  )
  if (ruta !== undefined) await ir(page, ruta)
}

export async function ir (page, ruta) {
  contar(page)
  await page.goto(`/#${ruta}`)
  await quieta(page)
}

// La pantalla terminó de cargar: no queda ningún pedido al servidor en camino ni ningún "cargando" a la vista.
// (Al pasar de una pantalla a otra la página no se vuelve a abrir, así que 'networkidle' no alcanza)
const enCamino = new WeakMap()
const delServidor = (p) => (p.url().startsWith(API) || p.url().startsWith(`${WEB}/assets/`)) && !/\/api\/cambios$/.test(p.url())
function contar (page) {
  if (enCamino.has(page)) return
  const pedidos = new Set()
  enCamino.set(page, pedidos)
  page.on('request', (p) => delServidor(p) && pedidos.add(p))
  for (const fin of ['requestfinished', 'requestfailed']) page.on(fin, (p) => pedidos.delete(p))
}
export async function quieta (page, { rapido = false } = {}) {
  contar(page)
  if (!rapido) await page.waitForLoadState('networkidle')
  let seguidas = 0
  await expect
    .poll(
      async () => {
        const cargando = await page.locator('.q-inner-loading:visible, .q-spinner:visible, .q-loading:visible').count()
        seguidas = enCamino.get(page)?.size || cargando ? 0 : seguidas + 1
        return seguidas
      },
      { intervals: [80], timeout: 20_000, message: 'la pantalla no terminó de cargar' },
    )
    .toBeGreaterThanOrEqual(3)
}

// Un pedido directo a la API, para los pasos que no son de esa prueba
export async function pedir (quien, metodo, ruta, cuerpo, debe = true) {
  const s = quien ? (typeof quien === 'string' ? sesion(quien) : quien) : null
  const r = await fetch(`${API}/api${ruta}`, {
    method: metodo,
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(s && { Authorization: `Bearer ${s.token}` }) },
    body: metodo === 'GET' ? undefined : JSON.stringify(cuerpo ?? {}),
  })
  const texto = await r.text()
  if (debe) expect(r.ok, `${metodo} ${ruta} → ${r.status}: ${texto.slice(0, 300)}`).toBe(true)
  return debe ? (texto ? JSON.parse(texto) : null) : { estado: r.status, json: texto ? JSON.parse(texto) : null }
}

// Lo que tiene que cumplir cualquier pantalla, sea cual sea. Devuelve la lista de lo que está mal
export async function fallasDe (page, { ingles = false } = {}) {
  // (lo que aparece de a poco, primero que termine de aparecer)
  await page.waitForFunction(() => document.getAnimations().every((a) => a.playState !== 'running' || a.effect?.getComputedTiming().endTime === Infinity), null, { timeout: 3000 }).catch(() => {})
  return page.evaluate((ingles) => {
    const mal = []
    const texto = document.body.innerText
    if (texto.trim().length < 30) mal.push('está casi vacía')
    for (const m of texto.matchAll(/.{0,25}(\bundefined\b|\bNaN\b|\bnull\b|\[object |Invalid Date|\{\{).{0,25}/g)) mal.push(`muestra «${m[0].trim()}»`)
    const ancho = document.documentElement.clientWidth
    // Un texto o un botón que se sale del ancho y no se puede alcanzar deslizando. (No basta con medir la página:
    // lo que sobra queda recortado, y el ancho total no cambia)
    const alcanzable = (e) => {
      for (let p = e.parentElement; p; p = p.parentElement) if (/auto|scroll/.test(getComputedStyle(p).overflowX) && p !== document.scrollingElement && p !== document.body && p.scrollWidth > p.clientWidth) return true
      return false
    }
    for (const e of document.body.querySelectorAll('*')) {
      const tieneTexto = [...e.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim())
      if (!(tieneTexto || /^(BUTTON|INPUT|TEXTAREA|SELECT|A)$/.test(e.tagName)) || e.closest('.leaflet-container, [aria-hidden="true"], .q-drawer--left, script, style')) continue
      const r = e.getBoundingClientRect()
      if (!r.width || !r.height || !e.checkVisibility({ opacityProperty: true, visibilityProperty: true })) continue
      // (menos de 3 px es redondeo)
      if ((r.right > ancho + 3 || r.left < -3) && !alcanzable(e)) {
        mal.push(`se sale del ancho: «${(e.innerText || e.value || e.tagName).trim().slice(0, 50)}» (de ${Math.round(r.left)} a ${Math.round(r.right)}, y la pantalla mide ${ancho})`)
        break
      }
    }
    // Un texto aplastado (una palabra por renglón) o tapado por el botón o la etiqueta de al lado
    for (const fila of document.querySelectorAll('.q-item')) {
      if (!fila.checkVisibility() || fila.closest('.q-drawer')) continue
      const [texto] = [...fila.querySelectorAll(':scope > .q-item__section--main')]
      if (!texto || !texto.innerText.trim()) continue
      const t = texto.getBoundingClientRect()
      if (t.width < 110 && t.height > 90) mal.push(`texto aplastado (${Math.round(t.width)} px): «${texto.innerText.replace(/\s+/g, ' ').slice(0, 50)}»`)
      for (const lado of fila.querySelectorAll(':scope > .q-item__section--side .q-btn, :scope > .q-item__section--side .q-badge')) {
        const l = lado.getBoundingClientRect()
        const pisado = [...texto.querySelectorAll('.q-item__label, .q-badge')].some((e) => {
          const c = document.createRange(); c.selectNodeContents(e)
          return [...c.getClientRects()].some((r) => r.width > 2 && r.right > l.left + 3 && r.left < l.right - 3 && r.bottom > l.top + 3 && r.top < l.bottom - 3)
        })
        if (pisado) mal.push(`«${lado.innerText.trim().slice(0, 40)}» tapa el texto de al lado`)
      }
    }
    // Un botón de ancho completo corrido respecto a las casillas de su formulario
    for (const e of document.querySelectorAll('.q-form > .full-width')) {
      const casilla = e.parentElement.querySelector(':scope > .q-field, :scope > * > .q-field')
      if (!casilla || !e.checkVisibility() || !casilla.checkVisibility()) continue
      const [b, c] = [e.getBoundingClientRect(), casilla.getBoundingClientRect()]
      // (con el mouse encima, el botón crece un poquito a propósito)
      if (Math.abs(b.left - c.left) > 6) mal.push(`«${e.innerText.trim().slice(0, 40)}» no está alineado con las casillas`)
    }
    // El texto de una etiqueta o de un botón que se sale de su borde
    for (const e of document.querySelectorAll('.q-chip, .q-badge, .q-btn')) {
      if (!e.checkVisibility() || !e.innerText.trim()) continue
      const c = document.createRange(); c.selectNodeContents(e)
      const caja = e.getBoundingClientRect()
      if ([...c.getClientRects()].some((r) => r.width > 2 && (r.right > caja.right + 4 || r.left < caja.left - 4))) mal.push(`el texto se sale de su etiqueta: «${e.innerText.trim().slice(0, 40)}»`)
    }
    // Un texto del color del fondo: no se lee. (El fondo se arma sumando los de sus cajas; con una foto detrás no se puede)
    // (el navegador también los escribe como «color(srgb 0.9 0.8 0.7 / 0.5)», de 0 a 1)
    const partes = (c) => (c.match(/[\d.]+/g) || []).map((n, i) => (c.startsWith('color(') && i < 3 ? n * 255 : Number(n)))
    const sobre = ([r, g, b, a = 1], [R, G, B]) => [r * a + R * (1 - a), g * a + G * (1 - a), b * a + B * (1 - a)]
    const fondos = new Map()
    const fondo = (e) => {
      if (!e) return [255, 255, 255]
      if (fondos.has(e)) return fondos.get(e)
      const s = getComputedStyle(e)
      let color = fondo(e.parentElement)
      const pintar = (c) => { const [r, g, b, a = 1] = partes(c); color = color && sobre([r, g, b, a * s.opacity], color) }
      pintar(s.backgroundColor)
      if (s.backgroundImage.includes('url(')) color = null
      else if (s.backgroundImage !== 'none') {
        const tonos = s.backgroundImage.match(/(?:rgba?|color)\([^)]+\)/g) || []
        if (tonos.length) pintar(`rgba(${[0, 1, 2, 3].map((i) => tonos.reduce((suma, c) => suma + (partes(c)[i] ?? 1), 0) / tonos.length).join()})`)
      }
      fondos.set(e, color)
      return color
    }
    const brillo = (c) => { const [r, g, b] = c.map((v) => ((v /= 255) <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)); return 0.2126 * r + 0.7152 * g + 0.0722 * b }
    for (const e of document.body.querySelectorAll('*')) {
      if (![...e.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim()) || e.closest('.leaflet-container, .disabled, [disabled], [aria-disabled="true"], [aria-hidden="true"], script, style')) continue
      if (!e.checkVisibility({ opacityProperty: true, visibilityProperty: true }) || !e.getBoundingClientRect().width) continue
      const s = getComputedStyle(e)
      const detras = fondo(e)
      if (!detras || s.webkitTextFillColor === 'rgba(0, 0, 0, 0)') continue
      let opacidad = 1
      for (let p = e; p; p = p.parentElement) opacidad *= getComputedStyle(p).opacity
      const [r, g, b, a = 1] = partes(s.color)
      const [x, y] = [brillo(sobre([r, g, b, a * opacidad], detras)), brillo(detras)]
      const contraste = (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05)
      // (la letra blanca sobre el verde de los botones tiene 2,6: de ahí para abajo, ya cuesta)
      if (contraste < 2.5) mal.push(`no se lee «${e.innerText.trim().slice(0, 40)}» (contraste ${contraste.toFixed(1)}: ${s.color} sobre ${detras.map(Math.round)})`)
    }
    // El código que escribió «Malo» tiene que verse como texto, nunca volverse parte de la página
    if (document.querySelector('img[src="x"]') || window.hackeado) mal.push('¡dibujó el código que escribió una persona!')
    if (document.querySelector('.leaflet-pane') && !document.querySelector('.leaflet-pane').closest('.leaflet-container')) mal.push('el mapa perdió su estilo')
    for (const i of document.images) if (i.complete && !i.naturalWidth && i.getAttribute('src') && i.offsetParent) mal.push(`imagen rota: ${i.src.slice(0, 90)}`)
    if (ingles) {
      const m = texto.match(/.{0,20}\b(Guardar|Cancelar|Cerrar|Buscar|Todavía|Cargando|Pedir|Ver más|Quintales|Ninguno|Aceptar)\b.{0,20}/)
      if (m) mal.push(`en inglés dice «${m[0].trim()}»`)
    }
    return [...new Set(mal)]
  }, ingles)
}

// Llena el ingreso y aprieta el botón
export async function entrar (page, correo, clave) {
  await page.locator('input[type=email]').fill(correo)
  await page.locator('input[type=password]').fill(clave)
  await page.getByRole('button', { name: 'Ingresar al sistema' }).click()
}

// Elige una opción de una lista desplegable
export async function elegir (donde, etiqueta, opcion) {
  await donde.getByLabel(etiqueta).first().click()
  const page = donde.page ? donde.page() : donde
  await page.locator('.q-menu').getByRole('option', { name: opcion }).first().click()
}

// Una cuenta recién hecha y ya aceptada, para las pruebas que cambian muchas cosas
export async function personaNueva (trabajo, nombre) {
  const email = `${nombre.toLowerCase().replace(/\W+/g, '.')}.${Date.now()}@pruebas.test`
  const datos = { nombre, email, password: CLAVE, password_confirmation: CLAVE, telefono: '71234567' }
  if (trabajo === 'comprador') return pedir(null, 'POST', '/register', { ...datos, tipo: 'comprador', pais: 'Chile' })
  await pedir(null, 'POST', '/register', { ...datos, trabajo, ci: '123 LP', direccion: 'Coroico', acreditacion: 'Q Grader 1' })
  const { id } = (await pedir('admin', 'GET', '/administrador/usuarios')).find((u) => u.email === email)
  await pedir('admin', 'PUT', `/administrador/usuarios/${id}/aprobar`)
  return pedir(null, 'POST', '/login', { email, password: CLAVE })
}

// Una foto de verdad (PNG de un solo color), del tamaño que se pida
export function foto (nombre = 'foto.png', lado = 300) {
  const parte = (tipo, datos) => {
    const cuerpo = Buffer.concat([Buffer.from(tipo), datos])
    const r = Buffer.alloc(8 + cuerpo.length)
    r.writeUInt32BE(datos.length, 0)
    cuerpo.copy(r, 4)
    r.writeUInt32BE(crc32(cuerpo), 4 + cuerpo.length)
    return r
  }
  const cabeza = Buffer.alloc(13)
  cabeza.writeUInt32BE(lado, 0)
  cabeza.writeUInt32BE(lado, 4)
  cabeza.set([8, 2], 8)
  const filas = Buffer.concat(Array.from({ length: lado }, () => Buffer.concat([Buffer.from([0]), Buffer.alloc(lado * 3, 0x6b)])))
  const buffer = Buffer.concat([Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]), parte('IHDR', cabeza), parte('IDAT', deflateSync(filas)), parte('IEND', Buffer.alloc(0))])
  return { name: nombre, mimeType: 'image/png', buffer }
}

// El calendario: pone la fecha de hoy
export async function ponerHoy (ventana) {
  const page = ventana.page()
  await ventana.locator('.q-field', { hasText: 'Fecha' }).locator('.q-icon', { hasText: 'event' }).click()
  await page.locator('.q-date .q-date__today').click()
  await page.locator('.q-date').getByRole('button', { name: 'Cerrar' }).click()
  await expect(page.locator('.q-date')).toHaveCount(0)
}

// La ventana que está abierta
export const ventana = (page) => page.locator('.q-dialog').last()
export const aviso = (page, texto) => expect(page.locator('.q-notification', { hasText: texto }).last()).toBeVisible()

const hace = (dias) => new Date(Date.now() - dias * 864e5).toISOString().slice(0, 10)

// Un lote listo para pedir la verificación, de una parcela nueva (por la API: eso ya lo prueba productor.spec.js).
// Con `hasta: 'verificado'` queda a la venta
export async function loteListo (dueno, { kg = 920, hasta } = {}) {
  const parcela = await pedir(dueno, 'POST', '/parcelas', {
    nombre_parcela: 'Parcela de prueba', ubicacion: '-15.9000, -67.6000', tamano_terreno: 4, tipo_suelo: 'Franco', origen_manual: true,
    altitud_msnm: 1500, municipio: 'Caranavi', provincia: 'Caranavi', departamento: 'La Paz',
    poligono: [[-15.899, -67.601], [-15.899, -67.599], [-15.901, -67.599], [-15.901, -67.601]],
  })
  await pedir('vera', 'PUT', `/verificador/parcelas/${parcela.id}/parametros-suelo`, { ph_suelo: 5.2, humedad_suelo: 40, fertilidad: 'media' })
  await pedir('vera', 'PUT', `/verificador/parcelas/${parcela.id}/deforestacion`, { resultado: 'sin_deforestacion' })
  const lote = await pedir(dueno, 'POST', '/cosechas', { parcela_id: parcela.id, fecha: hace(40), cantidad: kg, variedad_cafe: 'Geisha' })
  await pedir(dueno, 'PUT', `/cosechas/${lote.id}/beneficio`, { tipo_proceso: 'lavado', kg_pergamino: kg / 2, kg_oro: kg * 0.4 })
  for (const [etapa, dias] of [['despulpado', 39], ['lavado', 38], ['secado', 30]]) await pedir(dueno, 'POST', '/etapas-procesamiento', { cosecha_id: lote.id, etapa, fecha: hace(dias), duracion_horas: 12, responsable: 'Él mismo' })
  await pedir(dueno, 'POST', '/control-calidad', { cosecha_id: lote.id, fecha: hace(20), humedad: 11, defectos: 2, clasificacion: 'primera', puntaje_taza: 87 })
  if (hasta) {
    await pedir(dueno, 'POST', `/cosechas/${lote.id}/solicitar-verificacion`)
    const s = (await pedir('vera', 'GET', '/verificador/solicitudes?estado=pendiente')).find((x) => x.cosecha_id === lote.id)
    await pedir('vera', 'PUT', `/verificador/solicitudes/${s.id}`, { estado: hasta, observaciones: 'Todo en orden' })
  }
  return { id: lote.id, codigo: lote.codigo_trazabilidad, parcela: parcela.id }
}
