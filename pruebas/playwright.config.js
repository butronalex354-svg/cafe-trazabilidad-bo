import { defineConfig } from '@playwright/test'
import { API, AQUI, PAGINA, PUERTOS, WEB } from './entorno.js'

const enCI = Boolean(process.env.CI)

export default defineConfig({
  testDir: './pantallas',
  // «mirar» y «botones» no guardan nada: se reparten entre varias ventanas. Los procesos («usar») van después
  // porque sí cambian la base; ahí cada archivo usa sus propias personas
  // (sin el paso a paso de cada clic, que las hace el doble de lentas: con la foto alcanza)
  projects: [
    { name: 'mirar', testMatch: /recorrido\.spec\.js/, fullyParallel: true, use: { trace: 'off' } },
    { name: 'botones', testMatch: /botones\.spec\.js/, fullyParallel: true, use: { trace: 'off' } },
    { name: 'usar', testIgnore: /(recorrido|botones)\.spec\.js/, dependencies: ['mirar', 'botones'] },
  ],
  workers: 3,
  fullyParallel: false,
  forbidOnly: enCI,
  // En GitHub la máquina es más lenta: se espera más y se reintenta una vez (no es un error del sistema)
  retries: enCI ? 1 : 0,
  timeout: enCI ? 90_000 : 60_000,
  expect: { timeout: enCI ? 20_000 : 10_000 },
  reporter: enCI ? [['list'], ['github'], ['html', { open: 'never' }]] : [['list'], ['html', { open: 'never' }]],
  use: {
    baseURL: WEB,
    actionTimeout: enCI ? 25_000 : 12_000,
    // El Chrome que ya está instalado (en la compu y en GitHub): no se descarga otro navegador
    channel: 'chrome',
    locale: 'es-BO',
    timezoneId: 'America/La_Paz',
    viewport: { width: 1366, height: 768 },
    reducedMotion: 'reduce',
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
  },
  webServer: [
    { command: 'node servidor.mjs', cwd: AQUI, url: `${API}/up`, gracefulShutdown: { signal: 'SIGTERM', timeout: 3000 } },
    // El mismo que entrega la página en Railway, con las mismas cabeceras (serve.json)
    { command: `node node_modules/serve/build/main.js -s "${PAGINA}" -l ${PUERTOS.pagina} -L`, cwd: AQUI, url: WEB },
  ],
})
