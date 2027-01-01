// El backend de las pruebas: varios PHP (cada uno atiende de a una petición) y adelante un repartidor, para
// que dos pedidos lleguen de verdad a la vez, como en la nube. También hace de inteligencia artificial y de
// servicio del clima: las pruebas no salen a internet y siempre dan lo mismo.
import http from 'node:http'
import { createReadStream, existsSync } from 'node:fs'
import { join, normalize } from 'node:path'
import { spawn } from 'node:child_process'
import { ARCHIVOS, BACKEND, ENV_BACKEND, PHP, PUERTOS } from './entorno.js'

const hijos = PUERTOS.php.map((puerto) =>
  spawn('php', [...PHP, '-S', `127.0.0.1:${puerto}`, '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'], {
    cwd: join(BACKEND, 'public'),
    env: { ...process.env, ...ENV_BACKEND },
    stdio: ['ignore', 'ignore', process.env.VER_PHP ? 'inherit' : 'ignore'],
  }),
)
const cerrar = () => {
  for (const h of hijos) h.kill()
  process.exit(0)
}
for (const senal of ['SIGINT', 'SIGTERM', 'SIGHUP']) process.on(senal, cerrar)
process.on('exit', () => hijos.forEach((h) => h.kill()))

function clima () {
  const dias = Array.from({ length: 7 }, (_, i) => new Date(Date.now() + i * 864e5).toISOString().slice(0, 10))
  const todos = (v) => dias.map(() => v)
  return {
    current: { temperature_2m: 22, relative_humidity_2m: 80, precipitation_probability: 40 },
    daily: {
      time: dias, temperature_2m_max: todos(28), temperature_2m_min: todos(16), apparent_temperature_max: todos(30), apparent_temperature_min: todos(15),
      precipitation_probability_max: todos(70), precipitation_sum: todos(5), windspeed_10m_max: todos(9), uv_index_max: todos(8),
      sunrise: dias.map((d) => `${d}T05:50`), sunset: dias.map((d) => `${d}T18:40`),
    },
  }
}

// Cada pedido parece venir de otra persona: los límites por minuto (que se prueban en el backend) no frenan a
// las pruebas, que entran muchas veces desde la misma compu
const visitante = () => `10.${[1, 2, 3].map(() => 1 + Math.floor(Math.random() * 253)).join('.')}`

const ocupados = PUERTOS.php.map(() => 0)
http
  .createServer((pedido, respuesta) => {
    // Las dos carpetas de fotos que se publican (ver config/filesystems.php), desde la carpeta de las pruebas
    const foto = /^\/storage\/(diagnosticos|observaciones)\/([\w.-]+)$/.exec(pedido.url)
    if (foto) {
      const archivo = normalize(join(ARCHIVOS, 'app', 'public', foto[1], foto[2]))
      if (!existsSync(archivo)) return respuesta.writeHead(404).end()
      return createReadStream(archivo).pipe(respuesta.writeHead(200, { 'Content-Type': 'image/png' }))
    }
    const k = ocupados.indexOf(Math.min(...ocupados))
    ocupados[k]++
    let libre = () => {
      ocupados[k]--
      libre = () => {}
    }
    const salida = http.request(
      { host: '127.0.0.1', port: PUERTOS.php[k], path: pedido.url, method: pedido.method, headers: { ...pedido.headers, 'x-forwarded-for': visitante() } },
      (r) => {
        respuesta.writeHead(r.statusCode, r.headers)
        r.pipe(respuesta)
        r.on('end', () => libre())
      },
    )
    salida.on('error', () => {
      libre()
      if (!respuesta.headersSent) respuesta.writeHead(502)
      respuesta.end()
    })
    pedido.pipe(salida)
  })
  .listen(PUERTOS.api)

http
  .createServer((pedido, respuesta) => {
    pedido.resume()
    pedido.on('end', () => {
      respuesta.writeHead(200, { 'Content-Type': 'application/json' })
      respuesta.end(JSON.stringify(pedido.url.startsWith('/clima') ? clima() : { resultado: 'plaga', confianza: 91.5, reconocido: true }))
    })
  })
  .listen(PUERTOS.ia)
