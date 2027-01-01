// Sirve el frontend ya compilado (carpeta dist) con "fallback" a index.html como una SPA.
import http from 'node:http'
import fs from 'node:fs'
import path from 'node:path'

const tipos = { '.html': 'text/html; charset=utf-8', '.js': 'text/javascript', '.mjs': 'text/javascript', '.css': 'text/css',
  '.svg': 'image/svg+xml', '.png': 'image/png', '.jpg': 'image/jpeg', '.ico': 'image/x-icon', '.json': 'application/json',
  '.woff': 'font/woff', '.woff2': 'font/woff2', '.ttf': 'font/ttf' }

export function iniciarEstatico(carpeta, puerto) {
  const srv = http.createServer((req, res) => {
    const url = decodeURIComponent((req.url || '/').split('?')[0])
    let archivo = path.join(carpeta, path.normalize(url))
    if (!archivo.startsWith(carpeta)) { res.writeHead(403); return res.end() }
    if (!fs.existsSync(archivo) || fs.statSync(archivo).isDirectory()) {
      if (url.startsWith('/assets/')) { res.writeHead(404); return res.end() }
      archivo = path.join(carpeta, 'index.html')
    }
    res.writeHead(200, { 'Content-Type': tipos[path.extname(archivo)] || 'application/octet-stream' })
    fs.createReadStream(archivo).pipe(res)
  })
  return new Promise(ok => srv.listen(puerto, '127.0.0.1', () => ok(srv)))
}
