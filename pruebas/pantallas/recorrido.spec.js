// Todas las pantallas del sistema, en celular y en computadora, de día y de noche: que abran, que no muestren
// cosas raras, que entren en el ancho y que no escondan errores.
import { test, expect, como, ir, fallasDe, lote, enlaceChofer, CELULAR, CHICO, COMPU } from './apoyo.js'

const PANTALLAS = {
  admin: ['/administrador', '/administrador/auditoria', '/administrador/archivo', '/administrador/exportacion', '/administrador/pedidos', '/administrador/reclamos', '/administrador/buscar', '/administrador/catalogos'],
  vera: ['/verificador', '/verificador/pendientes', '/verificador/observados', '/verificador/verificados', '/verificador/rechazados', '/verificador/historial'],
  ana: ['/productor', '/productor/parcelas', '/productor/produccion', '/productor/monitoreo', '/productor/procesamiento', '/productor/calidad', '/productor/inventario', '/productor/historial'],
  // El que recién empieza: todo vacío
  beto: ['/productor', '/productor/parcelas', '/productor/produccion', '/productor/monitoreo', '/productor/procesamiento', '/productor/calidad', '/productor/inventario', '/productor/historial'],
  // El que escribió código en todas las casillas
  malo: ['/productor', '/productor/parcelas', '/productor/produccion', '/productor/monitoreo', '/productor/procesamiento', '/productor/calidad', '/productor/inventario', '/productor/historial'],
  carla: ['/comprador', '/comprador/mapa', '/comprador/productores', '/comprador/guardados', '/comprador/pedidos', '/comprador/compras', '/comprador/avisos'],
}
const PUBLICAS = () => [
  '/', '/login', '/registro', '/no-existe', '/trazabilidad/NO-EXISTE', '/chofer/no-existe',
  ...['en_venta', 'vendido', 'gps', 'barco', 'entregado', 'malo', 'malo_vendido'].map((c) => `/trazabilidad/${lote(c).codigo}`),
  `/chofer/${enlaceChofer()}`, `/chofer/${enlaceChofer('chofer_nuevo')}`,
]

const APARATOS = {
  'celular de día': { uso: CELULAR, tema: 'claro' },
  'celular chico de noche': { uso: CHICO, tema: 'oscuro' },
  'compu de noche': { uso: COMPU, tema: 'oscuro' },
}

// FOTOS=1 npm run pantallas → guarda una foto de cada pantalla en .datos/fotos, para mirarlas
async function recorrer (page, rutas, opciones) {
  const mal = {}
  const carpeta = test.info().titlePath.slice(1).join(' ').replace(/[^\wáéíóúñ]+/gi, '-')
  for (const ruta of rutas) {
    await ir(page, ruta)
    const fallas = await fallasDe(page, opciones)
    // (que no haya rebotado a otra pantalla)
    if (new URL(page.url()).hash.split('?')[0] !== `#${ruta}`) fallas.push(`terminó en ${new URL(page.url()).hash}`)
    if (fallas.length) mal[ruta] = fallas
    if (process.env.FOTOS) await page.screenshot({ path: `.datos/fotos/${carpeta}/${ruta.replace(/\W+/g, '_') || 'inicio'}.png`, fullPage: true })
  }
  expect(mal).toEqual({})
}

for (const [aparato, { uso, tema }] of Object.entries(APARATOS)) {
  test.describe(aparato, () => {
    test.use(uso)
    for (const [quien, rutas] of Object.entries(PANTALLAS)) {
      test(`las pantallas de ${quien}`, async ({ page }) => {
        await como(page, quien, { tema })
        await recorrer(page, rutas)
      })
    }
    test('las pantallas sin cuenta', async ({ page }) => {
      await como(page, null, { tema })
      await recorrer(page, PUBLICAS())
    })
  })
}

test.describe('en inglés', () => {
  test.use(CELULAR)
  test('lo que ve el comprador', async ({ page }) => {
    await como(page, 'carla', { idioma: 'en' })
    await recorrer(page, PANTALLAS.carla, { ingles: true })
  })
  test('lo que ve cualquiera', async ({ page }) => {
    await como(page, null, { idioma: 'en' })
    await recorrer(page, PUBLICAS().filter((r) => !r.startsWith('/chofer') && r !== '/no-existe'), { ingles: true })
  })
})
