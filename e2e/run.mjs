// Orquestador de las pruebas de pantalla.
//   node run.mjs                  -> levanta todo, corre las pruebas y lo apaga todo al terminar
//   node run.mjs --build          -> fuerza recompilar el frontend (si no, solo se recompila cuando cambió src)
//   node run.mjs nota             -> solo las pruebas cuyo archivo/nombre contenga "nota"
//   node run.mjs --ui             -> abre la ventana visible del navegador (para mirar)
//
// Todo es DESECHABLE: base de datos propia (puerto 3399), API propia (8092), Bsale falso (8093)
// y frontend estático (5199). No toca tu base local ni tus servidores (8000 / 5173).
import { spawn, spawnSync, execFileSync } from 'node:child_process'
import fs from 'node:fs'
import path from 'node:path'
import crypto from 'node:crypto'
import { fileURLToPath } from 'node:url'
import { iniciarBsaleFalso } from './servidores/bsale-falso.mjs'
import { iniciarEstatico } from './servidores/estatico.mjs'

const AQUI = path.dirname(fileURLToPath(import.meta.url))
const RAIZ = path.resolve(AQUI, '..')
const FRONT = path.join(RAIZ, 'vuexy-frontend')
const DATOS = path.join(AQUI, '.data', 'mysql')
const DIST = path.join(AQUI, '.dist')
const MYSQL_BIN = process.env.E2E_MYSQL_BIN || 'C:/xampp/mysql/bin'
const PHP = process.env.E2E_PHP || 'php'
const P = { mysql: 3399, api: 8092, bsale: 8093, web: 5199 }
const BASE_DE_DATOS = 'vialum_e2e'

const args = process.argv.slice(2)
const forzarBuild = args.includes('--build')
const conVentana = args.includes('--ui')
const filtros = args.filter(a => !a.startsWith('--'))

const log = m => console.log(`\x1b[36m[e2e]\x1b[0m ${m}`)
const hijos = []   // procesos que levanté yo (solo a estos los apago)
let bsale, estatico

function mysql(sql, db) {
  const a = ['-uroot', '-h127.0.0.1', `-P${P.mysql}`]
  if (db) a.push(db)
  return spawnSync(path.join(MYSQL_BIN, 'mysql.exe'), a, { input: sql, encoding: 'utf8' })
}

function entornoPhp() {
  return {
    ...process.env,
    APP_ENV: 'local', APP_DEBUG: 'true', APP_URL: `http://127.0.0.1:${P.api}`,
    APP_KEY: 'base64:' + crypto.createHash('sha256').update('vialum-e2e').digest('base64'),
    JWT_SECRET: 'e2e_secret_e2e_secret_e2e_secret_e2e_1234',
    DB_CONNECTION: 'mysql', DB_HOST: '127.0.0.1', DB_PORT: String(P.mysql), DB_DATABASE: BASE_DE_DATOS,
    DB_USERNAME: 'root', DB_PASSWORD: '',
    CACHE_STORE: 'file', SESSION_DRIVER: 'file', QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'log',
    // Servicios externos: apuntan a falsos o vacíos, para que NADA real se toque
    BSALE_BASE_URL: `http://127.0.0.1:${P.bsale}/v1/`, BSALE_ACCESS_TOKEN: 'token-falso-e2e',
    ANTHROPIC_API_KEY: '', WORKERA_API_USER: '', WORKERA_API_KEY: '',
  }
}

function php(argv, extra = {}) {
  const r = spawnSync(PHP, argv, { cwd: RAIZ, env: { ...entornoPhp(), ...extra }, encoding: 'utf8' })
  if (r.status !== 0) throw new Error(`php ${argv.join(' ')} falló:\n${(r.stdout || '') + (r.stderr || '')}`.slice(0, 3000))
  return r.stdout
}

async function esperar(fn, ms, que) {
  const fin = Date.now() + ms
  while (Date.now() < fin) {
    try { if (await fn()) return } catch { /* reintenta */ }
    await new Promise(r => setTimeout(r, 400))
  }
  throw new Error(`Tiempo agotado esperando: ${que}`)
}

async function levantarMysql() {
  if (!fs.existsSync(path.join(DATOS, 'mysql'))) {
    log('Creando la base de datos desechable (solo la primera vez)…')
    fs.mkdirSync(DATOS, { recursive: true })
    execFileSync(path.join(MYSQL_BIN, 'mysql_install_db.exe'), [`--datadir=${DATOS}`], { stdio: 'ignore' })
  }
  const ini = path.join(DATOS, 'my.ini')
  const p = spawn(path.join(MYSQL_BIN, 'mysqld.exe'),
    [`--defaults-file=${ini}`, `--datadir=${DATOS}`, `--port=${P.mysql}`, '--bind-address=127.0.0.1', '--console'],
    { stdio: 'ignore' })
  hijos.push({ nombre: 'mysqld', p })
  await esperar(() => mysql('select 1').status === 0, 60000, 'que arranque MariaDB')
}

function prepararBase() {
  log('Preparando base limpia (estructura + migraciones nuevas + datos de prueba)…')
  const r0 = mysql(`drop database if exists ${BASE_DE_DATOS}; create database ${BASE_DE_DATOS} character set utf8mb4 collate utf8mb4_unicode_ci;`)
  if (r0.status !== 0) throw new Error(r0.stderr)
  for (const f of ['schema.sql', 'migrations_data.sql']) {
    const r = mysql(fs.readFileSync(path.join(AQUI, 'fixtures', f), 'utf8'), BASE_DE_DATOS)
    if (r.status !== 0) throw new Error(`No se pudo cargar ${f}: ${r.stderr}`)
  }
  php(['artisan', 'migrate', '--force'])            // aplica las migraciones más nuevas que el dump
  php([path.join('e2e', 'fixtures', 'seed.php')])
}

function carpetaModulosNode() {
  const propio = path.join(FRONT, 'node_modules')
  if (fs.existsSync(propio)) return { dir: propio, temporal: false }
  // Copia de trabajo (worktree): reutiliza los node_modules de la carpeta principal del repositorio
  const comun = execFileSync('git', ['rev-parse', '--git-common-dir'], { cwd: RAIZ, encoding: 'utf8' }).trim()
  const principal = path.resolve(RAIZ, comun, '..')
  const origen = path.join(principal, 'vuexy-frontend', 'node_modules')
  if (!fs.existsSync(origen)) throw new Error('No encuentro node_modules del frontend. Ejecuta "npm install" en vuexy-frontend.')
  fs.symlinkSync(origen, propio, 'junction')
  return { dir: propio, temporal: true }
}

function ultimoCambio(dir) {
  let max = 0
  for (const e of fs.readdirSync(dir, { withFileTypes: true })) {
    const f = path.join(dir, e.name)
    max = Math.max(max, e.isDirectory() ? ultimoCambio(f) : fs.statSync(f).mtimeMs)
  }
  return max
}

function compilarFrontend() {
  const idx = path.join(DIST, 'index.html')
  if (!forzarBuild && fs.existsSync(idx) && fs.statSync(idx).mtimeMs > ultimoCambio(path.join(FRONT, 'src'))) {
    log('Frontend al día (no hace falta recompilar).')
    return
  }
  log('Compilando el frontend (≈1 min)…')
  const nm = carpetaModulosNode()
  try {
    const r = spawnSync(process.execPath, [path.join(nm.dir, 'vite', 'bin', 'vite.js'), 'build', '--outDir', DIST, '--emptyOutDir'],
      { cwd: FRONT, encoding: 'utf8', env: { ...process.env } })
    if (r.status !== 0) throw new Error('Falló la compilación del frontend:\n' + (r.stdout + r.stderr).slice(-3000))
  } finally {
    if (nm.temporal) fs.rmSync(nm.dir, { force: true })         // borra solo el enlace, no el contenido
    // Vite reescribe estos dos archivos generados; se dejan como estaban
    spawnSync('git', ['checkout', '--', 'vuexy-frontend/components.d.ts', 'vuexy-frontend/typed-router.d.ts'], { cwd: RAIZ })
  }
}

async function levantarApi() {
  const p = spawn(PHP, ['-d', 'display_errors=0', '-d', 'log_errors=1', '-d', `error_log=${path.join(AQUI, '.data', 'php-errores.log')}`, '-S', `127.0.0.1:${P.api}`, '-t', '.', path.join(RAIZ, 'vendor', 'laravel', 'framework', 'src', 'Illuminate', 'Foundation', 'resources', 'server.php')],
    { cwd: path.join(RAIZ, 'public'), env: entornoPhp(), stdio: 'ignore' })
  hijos.push({ nombre: 'php', p })
  await esperar(async () => (await fetch(`http://127.0.0.1:${P.api}/api/login`, { method: 'POST' })).status > 0, 30000, 'que arranque la API')
}

function apagarTodo() {
  log('Apagando todo lo que levanté…')
  try { bsale?.close() } catch {}
  try { estatico?.close() } catch {}
  try { spawnSync(path.join(MYSQL_BIN, 'mysqladmin.exe'), ['-uroot', '-h127.0.0.1', `-P${P.mysql}`, 'shutdown']) } catch {}
  for (const h of hijos.reverse()) {
    try { spawnSync('taskkill', ['/PID', String(h.p.pid), '/T', '/F'], { stdio: 'ignore' }) } catch {}
  }
}

let codigo = 1
try {
  await levantarMysql()
  prepararBase()
  compilarFrontend()
  await levantarApi()
  bsale = await iniciarBsaleFalso(P.bsale)
  estatico = await iniciarEstatico(DIST, P.web)
  log('Todo arriba. Corriendo las pruebas…\n')
  const cli = path.join(AQUI, 'node_modules', '@playwright', 'test', 'cli.js')
  const hijo = spawn(process.execPath, [cli, 'test', '--config', path.join(AQUI, 'playwright.config.js'), ...filtros], {
    cwd: AQUI, stdio: 'inherit',
    env: { ...process.env, E2E_API: `http://127.0.0.1:${P.api}`, E2E_WEB: `http://127.0.0.1:${P.web}`, E2E_BSALE: `http://127.0.0.1:${P.bsale}`,
      ...(conVentana ? { E2E_VENTANA: '1' } : {}) },
  })
  codigo = await new Promise(ok => hijo.on('exit', c => ok(c ?? 1)))
} catch (e) {
  console.error('\n[e2e] ERROR:', e.message)
} finally {
  apagarTodo()
}
process.exit(codigo)
