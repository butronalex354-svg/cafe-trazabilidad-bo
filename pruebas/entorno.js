// Todo lo que usan las pruebas: puertos, base y carpeta propias, para no tocar lo que tengas abierto en la
// compu (8000, 9000) ni tu base local. Estas variables le ganan al .env del backend.
import { fileURLToPath } from 'node:url'
import { join } from 'node:path'

export const AQUI = fileURLToPath(new URL('.', import.meta.url))
export const BACKEND = join(AQUI, '..', 'backend')
export const FRONTEND = join(AQUI, '..', 'frontend')
export const DATOS = join(AQUI, '.datos')
export const SESIONES = join(DATOS, 'sesiones.json')
// Lo que se sube en las pruebas (fotos, documentos): no se mezcla con lo de tu sistema local
export const ARCHIVOS = join(DATOS, 'storage')
// La página compilada para las pruebas (no la de frontend/dist)
export const PAGINA = join(DATOS, 'pagina')

export const PUERTOS = {
  api: 8200, // el repartidor (servidor.mjs)
  php: [8201, 8202, 8203, 8204], // varios, como en la nube: así de verdad llegan dos pedidos a la vez
  ia: 8210, // la inteligencia artificial, de mentira: siempre contesta lo mismo
  pagina: 9200,
}
export const API = `http://localhost:${PUERTOS.api}`
export const WEB = `http://localhost:${PUERTOS.pagina}`

// La misma contraseña que PantallasSeeder::CLAVE
export const CLAVE = 'Clave2026x'
export const BASE = 'cafe_trazabilidad_pantallas'

export const ENV_BACKEND = {
  APP_ENV: 'testing',
  APP_DEBUG: 'true',
  APP_KEY: 'base64:cHJ1ZWJhcy1kZS1wYW50YWxsYXMtZGVsLWNhZmUtMSE=',
  APP_URL: API,
  FRONTEND_URL: WEB,
  APP_LOCALE: 'es',
  BCRYPT_ROUNDS: '4',
  DB_CONNECTION: 'mysql',
  DB_HOST: process.env.DB_HOST || '127.0.0.1',
  DB_PORT: process.env.DB_PORT || '3307',
  DB_DATABASE: BASE,
  DB_USERNAME: process.env.DB_USERNAME || 'root',
  DB_PASSWORD: process.env.DB_PASSWORD || '',
  DB_URL: '',
  LARAVEL_STORAGE_PATH: ARCHIVOS,
  CACHE_STORE: 'file',
  SESSION_DRIVER: 'array',
  QUEUE_CONNECTION: 'sync',
  MAIL_MAILER: 'array',
  LOG_CHANNEL: 'stderr',
  // Nada sale de la compu: ni rutas, ni clima, ni correos
  SERVICIOS_EXTERNOS: 'false',
  IA_SERVICE_URL: `http://127.0.0.1:${PUERTOS.ia}`,
  CLIMA_URL: `http://127.0.0.1:${PUERTOS.ia}/clima`,
  GOOGLE_CLIENT_ID: '',
  GOOGLE_CLIENT_SECRET: '',
  ADMIN_EMAIL: '',
  ADMIN_PASSWORD: '',
  CAFE_DE_EJEMPLO: '',
  RAILWAY_ENVIRONMENT_NAME: '',
  SESIONES_PRUEBA: SESIONES,
}

// variables_order: para que Laravel vea LARAVEL_STORAGE_PATH, que lee de $_ENV
export const PHP = ['-d', 'variables_order=EGPCS', '-d', 'display_errors=stderr', '-d', 'upload_max_filesize=8M', '-d', 'post_max_size=10M']
