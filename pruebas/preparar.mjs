// Deja todo listo antes de las pruebas: una base nueva con sus datos y la página compilada.
//   node preparar.mjs                  base y página
//   node preparar.mjs --sin-compilar   solo la base (si el frontend no cambió)
import { cpSync, existsSync, mkdirSync, rmSync } from 'node:fs'
import { join } from 'node:path'
import { spawnSync } from 'node:child_process'
import { API, ARCHIVOS, BACKEND, BASE, DATOS, ENV_BACKEND, FRONTEND, PAGINA, PHP } from './entorno.js'

function correr (programa, argumentos, carpeta, env) {
  const r = spawnSync(programa, argumentos, { cwd: carpeta, env: { ...process.env, ...env }, encoding: 'utf8', shell: programa === 'npx' })
  if (r.status !== 0) {
    console.error(`Falló: ${programa} ${argumentos.join(' ')}\n${r.stdout}\n${r.stderr}`)
    process.exit(1)
  }
}

mkdirSync(DATOS, { recursive: true })
rmSync(ARCHIVOS, { recursive: true, force: true })
for (const carpeta of ['app/private', 'app/public', 'framework/cache/data', 'framework/views', 'framework/sessions', 'logs']) {
  mkdirSync(join(ARCHIVOS, carpeta), { recursive: true })
}

console.log('Base de pruebas…')
const { DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD } = ENV_BACKEND
correr('php', ['-r', `new PDO("mysql:host=${DB_HOST};port=${DB_PORT}", "${DB_USERNAME}", "${DB_PASSWORD}")->exec("CREATE DATABASE IF NOT EXISTS ${BASE} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");`.replace('new PDO(', '(new PDO(').replace(')->exec', '))->exec')], BACKEND, ENV_BACKEND)
correr('php', [...PHP, 'artisan', 'migrate:fresh', '--force', '--seed', '--seeder=PantallasSeeder'], BACKEND, ENV_BACKEND)

if (!process.argv.includes('--sin-compilar') || !existsSync(join(PAGINA, 'index.html'))) {
  console.log('Compilando la página…')
  correr('npx', ['quasar', 'build'], FRONTEND, { API_URL: API })
  rmSync(PAGINA, { recursive: true, force: true })
  cpSync(join(FRONTEND, 'dist', 'spa'), PAGINA, { recursive: true })
}
console.log('Listo.')
