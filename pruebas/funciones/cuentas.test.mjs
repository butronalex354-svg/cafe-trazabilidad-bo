// Las cuentas y los textos que arma la página: fechas, quintales, precios, hectáreas, claves.
//   npm run funciones   (no necesita base, ni servidor, ni navegador)
process.env.TZ = 'America/La_Paz'
import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { aFecha, hoyISO, diasPermitidos, mesActual } from '../../frontend/src/utils/fechas.js'
import { textoDuracion } from '../../frontend/src/utils/duracion.js'
import { areaHectareas, bordeValido, centro, formatoHa } from '../../frontend/src/utils/geo.js'
import * as cafe from '../../frontend/src/utils/cafe.js'
import { esVecino, llegaPorTierra, tramosDe } from '../../frontend/src/utils/transporte.js'
import { mensajeDeError, passwordValida, reglaPassword, reglaPasswordIdioma } from '../../frontend/src/utils/validacionPassword.js'
import { motivoFaltantes, textoFaltantes } from '../../frontend/src/utils/datosFaltantes.js'

const casi = (a, b, margen) => assert.ok(Math.abs(a - b) <= margen, `${a} no está cerca de ${b}`)

test('una fecha sin hora es ese día en Bolivia, no el anterior', () => {
  for (const f of ['2026-03-15', '2026-03-15T00:00:00Z', '2026-03-15T00:00:00.000000Z']) {
    assert.deepEqual([aFecha(f).getFullYear(), aFecha(f).getMonth(), aFecha(f).getDate()], [2026, 2, 15], f)
  }
  // Con hora de verdad sí se pasa a la hora de Bolivia
  assert.equal(aFecha('2026-03-15T02:00:00Z').getDate(), 14)
})

test('el calendario no deja elegir mañana ni antes del mínimo', () => {
  const hoy = hoyISO().replace(/-/g, '/')
  const manana = new Date(Date.now() + 864e5)
  const texto = `${manana.getFullYear()}/${String(manana.getMonth() + 1).padStart(2, '0')}/${String(manana.getDate()).padStart(2, '0')}`
  const puede = diasPermitidos('2026-01-10T00:00:00Z')
  assert.equal(puede(hoy), true)
  assert.equal(puede(texto), false)
  assert.equal(puede('2026/01/10'), true)
  assert.equal(puede('2026/01/09'), false)
  assert.equal(diasPermitidos()('1999/12/31'), false)
  assert.match(mesActual(), /^\d{4}\/\d{2}$/)
})

test('las horas largas también se dicen en días', () => {
  assert.equal(textoDuracion(12), '12 h')
  assert.equal(textoDuracion(36.5), '36,5 h')
  assert.equal(textoDuracion(240), '10 días (240 h)')
  assert.equal(textoDuracion(60, 'en'), '2.5 days (60 h)')
  for (const nada of [0, -3, null, undefined, '', 'x', Infinity]) assert.equal(textoDuracion(nada), '')
})

test('la superficie de una parcela sale de su borde', () => {
  // Un cuadrado de 0,001° en Caranavi: unos 111,2 m por 107 m
  const borde = [[-15.8, -67.6], [-15.8, -67.599], [-15.801, -67.599], [-15.801, -67.6]]
  casi(areaHectareas(borde), 1.19, 0.01)
  casi(areaHectareas([...borde].reverse()), areaHectareas(borde), 1e-9) // dibujado al revés, da lo mismo
  casi(centro(borde).lat, -15.8005, 1e-9)
  for (const mal of [null, [], [[1, 2], [3, 4]], [[1, 2], [3, 4], ['x', 5]], [[1, 2], [3, 4], [5]]]) {
    assert.equal(bordeValido(mal), false)
    assert.equal(areaHectareas(mal), 0)
    assert.equal(centro(mal), null)
  }
  assert.equal(formatoHa(3.456), '3,46')
})

test('quintales, sacos y precios', () => {
  assert.equal(cafe.aQuintales(460), 10)
  assert.equal(cafe.aSacos(690), 10)
  assert.equal(cafe.aQuintales('x'), 0)
  assert.equal(cafe.formatoNumero(1234.56), '1.234,6')
  assert.equal(cafe.formatoNumero(null), '0')
  // El mismo precio dicho por quintal, por kilo y por libra es el mismo
  casi(cafe.precioPorKg(460, 'qq'), 10, 1e-9)
  casi(cafe.precioPorKg(4.5359237, 'lb'), 10, 1e-9)
  assert.deepEqual(cafe.textoPrecio({ precio: 460, moneda: 'USD', unidad: 'qq' }), { principal: 'USD 460 por quintal (46 kg)', equivalencias: '≈ USD 10/kg · USD 4,54/lb' })
  assert.match(cafe.textoPrecio({ precio: 10, moneda: 'BOB', unidad: 'kg' }, 'en').principal, /^Bs 10 per kg$/)
  assert.deepEqual(cafe.textoPrecio({ precio: null }), { principal: '', equivalencias: '' })
  assert.deepEqual(cafe.textoPrecio(undefined), { principal: '', equivalencias: '' })
})

test('el puntaje de taza dice su nivel y desde 80 es especialidad', () => {
  const nivel = (p) => [cafe.nivelSca(p).nombre, cafe.nivelSca(p).especialidad]
  assert.deepEqual(nivel(90), ['Excepcional', true])
  assert.deepEqual(nivel(89.99), ['Excelente', true])
  assert.deepEqual(nivel(80), ['Muy bueno', true])
  assert.deepEqual(nivel(79.99), ['Por debajo de especialidad', false])
  assert.equal(cafe.nivelSca('x'), null)
})

test('los nombres salen en los dos idiomas y lo desconocido se muestra tal cual', () => {
  for (const lista of [cafe.PROCESOS, cafe.ETAPAS, cafe.CERTIFICACIONES, cafe.ENTREGAS]) {
    for (const [clave, n] of Object.entries(lista)) assert.ok(n.es && n.en, clave)
  }
  assert.equal(cafe.nombreProceso('honey', 'en'), 'Honey')
  assert.equal(cafe.nombreProceso(null), '')
  assert.equal(cafe.nombreEtapa('otra cosa'), 'otra cosa')
  assert.equal(cafe.nombreCertificacion({ tipo: 'organico', nombre: 'Orgánico Bolivia' }), 'Orgánico Bolivia')
  assert.equal(cafe.nombreCertificacion({ tipo: 'organico', nombre: 'Orgánico Bolivia' }, 'en'), 'Organic')
  assert.equal(cafe.nombreCertificacion({ tipo: 'otra', nombre: 'Mi sello' }, 'en'), 'Mi sello')
})

test('los lugares no repiten un nombre ni dejan comas sueltas', () => {
  assert.equal(cafe.lugarParcela({ comunidad: null, municipio: 'Caranavi', provincia: 'Caranavi', departamento: 'La Paz' }), 'Caranavi, La Paz')
  assert.equal(cafe.lugarParcela(null), '')
  assert.equal(cafe.lugarLote({ origen: { comunidad: 'Illampu', provincia: 'Caranavi' } }), 'Illampu, Caranavi')
  assert.equal(cafe.lugarLote(undefined), '')
})

test('las notas de cata salen sueltas solo si son cortas', () => {
  assert.deepEqual(cafe.notasCata({ notas_cata: 'Chocolate, miel; naranja, ' }), ['Chocolate', 'miel', 'naranja'])
  assert.deepEqual(cafe.notasCata({ notas_cata: 'Una frase muy larga que no es una lista de sabores' }), [])
  assert.deepEqual(cafe.notasCata(null), [])
})

test('un aviso guardado se describe con sus filtros', () => {
  assert.equal(cafe.describirAviso({ departamento: 'La Paz', proceso: 'lavado', puntaje_min: 85, altitud_min: 1500, certificacion: 'organico' }), 'La Paz · Lavado · 85 puntos o más · desde 1.500 msnm · Orgánico')
  assert.equal(cafe.describirAviso({ altitud_min: 1500 }, 'en'), 'from 1,500 masl')
  assert.equal(cafe.describirAviso(null), '')
})

test('a dónde se llega solo en camión, igual que en el servidor', () => {
  const php = readFileSync(new URL('../../backend/config/rutas.php', import.meta.url), 'utf8')
  const paises = [...php.match(/'paises_por_tierra' => \[([^\]]+)\]/)[1].matchAll(/'([^']+)'/g)].map((m) => m[1])
  assert.ok(paises.length >= 10)
  for (const p of paises) assert.equal(llegaPorTierra(p), true, p)
  for (const p of ['Alemania', 'Estados Unidos', 'Japón', '', null]) assert.equal(llegaPorTierra(p), false)
  assert.equal(esVecino(' PERÚ '), true)
  assert.equal(esVecino('Colombia'), false)
  assert.deepEqual(tramosDe({ medio: 'camion', distancia_km: 20, ruta_fuente: 'osrm' }), [{ medio: 'camion', km: 20, fuente: 'osrm' }])
  assert.deepEqual(tramosDe(null), [])
})

test('la contraseña: 8 caracteres, con letras y números', () => {
  for (const si of ['Clave2026', 'ñandú123', 'a1234567']) assert.equal(passwordValida(si), true, si)
  for (const no of ['', null, 'abc123', 'solo letras', '1234567890']) assert.equal(passwordValida(no), false, String(no))
  assert.equal(reglaPassword('corta'), 'Mínimo 8 caracteres, con letras y números')
  assert.match(reglaPasswordIdioma('en')('corta'), /^At least 8/)
})

test('el motivo del rechazo se dice claro', () => {
  const error = (errors, message) => ({ response: { data: { errors, message } } })
  assert.match(mensajeDeError(error({ password: ['x'] }), 'No se pudo'), /Mínimo 8/)
  assert.match(mensajeDeError(error({ email: ['x'] }), 'No se pudo', 'en'), /already registered/)
  assert.equal(mensajeDeError(error(undefined, 'Cuenta desactivada'), 'No se pudo'), 'Cuenta desactivada')
  assert.equal(mensajeDeError({}, 'No se pudo'), 'No se pudo') // sin internet
})

test('lo que falta registrar se pide en una sola frase', () => {
  assert.equal(textoFaltantes(['telefono']), 'Te falta registrar tu celular')
  assert.equal(textoFaltantes(['telefono', 'entidad_verificadora', 'acreditacion']), 'Te falta registrar tu celular, tu entidad y tu N° de acreditación')
  assert.equal(textoFaltantes(['telefono', 'pais'], true), 'Please add your phone number and your country')
  for (const rol of ['productor', 'verificador', 'administrador', 'comprador', undefined]) assert.ok(motivoFaltantes(rol).length > 10)
})
