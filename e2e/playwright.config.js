import { defineConfig } from '@playwright/test'

export default defineConfig({
  testDir: './tests',
  outputDir: './resultados',
  timeout: 60_000,
  expect: { timeout: 10_000 },
  workers: 1,               // una sola base compartida: las pruebas corren una tras otra
  fullyParallel: false,
  reporter: [['list'], ['html', { outputFolder: './informe', open: 'never' }]],
  use: {
    baseURL: process.env.E2E_WEB,
    // Usa el Chrome (o Edge) ya instalado: no hay que descargar ningún navegador
    channel: process.env.E2E_NAVEGADOR || 'chrome',
    headless: !process.env.E2E_VENTANA,
    viewport: { width: 1440, height: 900 },
    locale: 'es-CL',
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
  },
})
