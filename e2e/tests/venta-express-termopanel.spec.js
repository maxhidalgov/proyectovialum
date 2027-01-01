import { test, expect, foto, enviadoABsale } from './base.js'

test('Termopanel propio: pide color del separador y entra a Órdenes de termopanel; el importado no', async ({ page }) => {
  await page.goto('/venta-express', { waitUntil: 'domcontentloaded' })
  const buscador = page.getByRole('textbox', { name: 'Buscar producto o servicio' })

  // El listado muestra de quién es cada termopanel
  await buscador.fill('termopanel')
  await expect(page.getByText('PROPIO · Vialum')).toBeVisible()
  await expect(page.getByText('PROVEEDOR · Digosa')).toBeVisible()
  await foto(page, '10-termopaneles-propio-y-proveedor')

  // ── El importado (Digosa) NO pide separador ───────────────────────────────────
  await page.locator('.v-list-item').filter({ hasText: 'importado' }).first().click()
  const medidas = page.locator('.v-dialog').filter({ hasText: 'Medidas del vidrio' })
  await expect(medidas).toBeVisible()
  await expect(medidas.getByText('Color del separador')).toHaveCount(0)
  await medidas.getByRole('button', { name: 'Cancelar' }).click()

  // ── El propio (Vialum) SÍ lo pide ─────────────────────────────────────────────
  await buscador.fill('termopanel')
  await page.locator('.v-list-item').filter({ hasText: 'PROPIO' }).first().click()
  await expect(medidas.getByText('Color del separador').first()).toBeVisible()
  await medidas.getByLabel('Ancho (mm)').fill('1000')
  await medidas.getByLabel('Alto (mm)').fill('1000')
  await medidas.locator('.v-select .v-field').click()
  await page.locator('.v-overlay-container .v-list-item').filter({ hasText: 'BRONCE CLARO' }).click()
  await foto(page, '11-medidas-con-separador')
  await medidas.getByRole('button', { name: 'Agregar' }).click()

  // ── Se vende (boleta, efectivo) ───────────────────────────────────────────────
  const selector = page.locator('.v-select').first()
  await selector.click()
  await page.getByRole('option', { name: 'Efectivo', exact: true }).click()
  await selector.locator('xpath=..').locator('input[type="number"]').fill('59500')   // 50.000 neto × 1,19
  await page.getByRole('button', { name: /Realizar Venta/i }).first().click()
  await page.getByRole('dialog').getByRole('button', { name: 'Boleta', exact: true }).click()
  await expect(page.getByText('Boleta emitida')).toBeVisible()
  await foto(page, '12-boleta-termopanel')
  expect(await enviadoABsale()).toHaveLength(1)

  // ── Quedó una orden de fabricación con el color elegido ───────────────────────
  await page.goto('/produccion/termopaneles', { waitUntil: 'domcontentloaded' })
  await expect(page.getByText(/BRONCE CLARO/i).first()).toBeVisible()
  await foto(page, '13-ordenes-de-termopanel')
})
