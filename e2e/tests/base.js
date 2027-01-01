import { test as base, expect, request } from '@playwright/test'
import fs from 'node:fs'
import path from 'node:path'

const API = process.env.E2E_API
const BSALE = process.env.E2E_BSALE
const API_QUE_USA_EL_FRONT = 'http://localhost:8000'   // así está escrito en axiosInstance.js para localhost

const cors = (req) => ({
  'access-control-allow-origin': req.headers()['origin'] || '*',
  'access-control-allow-headers': req.headers()['access-control-request-headers'] || 'authorization,content-type,accept,x-requested-with',
  'access-control-allow-methods': 'GET,POST,PUT,PATCH,DELETE,OPTIONS',
  'access-control-allow-credentials': 'true',
})

export const CARPETA_CAPTURAS = path.resolve('capturas')

export const test = base.extend({
  // Cada prueba arranca ya con sesión iniciada (usuario de prueba) y con el frontend conectado a la API de pruebas
  page: async ({ page }, use, info) => {
    const externas = []
    await fetch(`${BSALE}/__reset`)   // cada prueba parte con el Bsale falso vacío

    // Todo lo que no sea local se corta (fuentes de internet, etc.): pruebas rápidas y sin tocar nada externo
    await page.route(u => !/^(localhost|127\.0\.0\.1)$/.test(u.hostname), route => route.abort())
    page.on('requestfailed', r => console.log('  [falló]', r.url().slice(0, 140), r.failure()?.errorText))
    page.on('console', m => { if (m.type() === 'error') console.log('  [consola]', m.text().slice(0, 250)) })
    page.on('response', r => { if (!r.ok() && r.status() !== 304) console.log('  [respuesta]', r.status(), r.request().method(), r.url().slice(0, 120)) })
    page.on('framenavigated', f => { if (f === page.mainFrame()) console.log('  [navega a]', f.url()) })
    page.on('pageerror', e => console.log('  [error en la página]', String(e).slice(0, 300)))

    // El frontend (en localhost) le habla a localhost:8000 = TU servidor. Aquí se redirige a la API de pruebas.
    await page.route(`${API_QUE_USA_EL_FRONT}/**`, async (route) => {
      const req = route.request()
      if (req.method() === 'OPTIONS') return route.fulfill({ status: 204, headers: cors(req) })
      const resp = await route.fetch({ url: req.url().replace(API_QUE_USA_EL_FRONT, API), timeout: 45_000 })
      await route.fulfill({ response: resp, headers: { ...resp.headers(), ...cors(req) } })
    })
    // Lo de producción jamás se toca
    await page.route(/railway\.app|bsale\.(io|cl)/, route => { externas.push(route.request().url()); return route.abort() })

    const ctx = await request.newContext()
    const r = await ctx.post(`${API}/api/login`, { data: { email: 'e2e@vialum.test', password: 'e2e-clave-1234' } })
    expect(r.ok(), 'login del usuario de prueba: ' + r.status() + ' ' + (await r.text()).slice(0, 600)).toBeTruthy()
    const { token, user } = await r.json()
    await page.addInitScript(([t, u]) => { localStorage.setItem('token', t); localStorage.setItem('user', u) }, [token, JSON.stringify(user)])

    await use(page)
    await page.unrouteAll({ behavior: 'ignoreErrors' })   // evita ruido por peticiones en vuelo al terminar
    expect(externas, 'la prueba intentó hablar con producción/Bsale real').toEqual([])
  },
})

export { expect }

/** Captura con nombre (queda en e2e/capturas/) para revisar cómo se ve cada paso. */
export async function foto(page, nombre) {
  await page.waitForTimeout(600)   // deja terminar las animaciones de los diálogos
  fs.mkdirSync(CARPETA_CAPTURAS, { recursive: true })
  await page.screenshot({ path: path.join(CARPETA_CAPTURAS, `${nombre}.png`), fullPage: false })
}

/** Lo que el sistema le habría mandado a Bsale (el Bsale de pruebas lo registra). */
export async function enviadoABsale() {
  const r = await fetch(`${BSALE}/__recibidos`)
  return r.json()
}
