// Bsale FALSO para las pruebas de pantalla: nunca se emite nada real.
// Responde a cualquier POST/GET con un documento ficticio y guarda lo que le llega
// para que las pruebas puedan comprobar qué se habría enviado a Bsale.
import http from 'node:http'

export function iniciarBsaleFalso(puerto) {
  const recibidos = []
  let correlativo = 9000
  const srv = http.createServer((req, res) => {
    let cuerpo = ''
    req.on('data', c => (cuerpo += c))
    req.on('end', () => {
      if (req.url === '/__recibidos') {
        res.writeHead(200, { 'Content-Type': 'application/json' })
        return res.end(JSON.stringify(recibidos))
      }
      if (req.url === '/__reset') {
        recibidos.length = 0
        res.writeHead(200); return res.end('ok')
      }
      let json = null
      try { json = cuerpo ? JSON.parse(cuerpo) : null } catch { /* sin cuerpo JSON */ }
      recibidos.push({ metodo: req.method, url: req.url, cuerpo: json })
      correlativo++
      res.writeHead(200, { 'Content-Type': 'application/json' })
      res.end(JSON.stringify({
        id: correlativo, number: correlativo, urlPdf: `http://127.0.0.1:${puerto}/pdf/${correlativo}`,
        urlPdfOriginal: `http://127.0.0.1:${puerto}/pdf/${correlativo}`,
      }))
    })
  })
  return new Promise(ok => srv.listen(puerto, '127.0.0.1', () => ok(srv)))
}
