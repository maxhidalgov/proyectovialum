import { test, expect, foto, enviadoABsale } from './base.js'

// Escoge un producto de la lista y el cliente, como lo haría una persona
async function armarVenta(page, { producto, cliente }) {
  await page.goto('/venta-express', { waitUntil: 'domcontentloaded' })
  const buscador = page.getByRole('textbox', { name: 'Buscar producto o servicio' })
  await expect(buscador).toBeVisible()
  await buscador.fill(producto)
  await page.locator('.v-list-item').filter({ hasText: producto }).first().click()

  await page.getByRole('textbox', { name: 'Buscar cliente (nombre o RUT)' }).fill(cliente)
  await page.locator('.v-list-item').filter({ hasText: cliente }).first().click()
}

// La primera fila de "Formas de pago": escoge la forma y el monto
async function primerPago(page, forma, monto) {
  const selector = page.locator('.v-select').first()
  await selector.click()
  await page.getByRole('option', { name: forma, exact: true }).click()
  await selector.locator('xpath=..').locator('input[type="number"]').fill(String(monto))
}

test('Nota de venta con pago parcial y luego boleta desde la nota', async ({ page }) => {
  // ── 1. Armar la venta: 1 silicona ($10.000 neto = $11.900 con IVA) ──────────────
  await armarVenta(page, { producto: 'Silicona neutra', cliente: 'Juanito SpA' })
  await primerPago(page, 'Transferencia', 5000)
  await foto(page, '01-venta-armada-pago-parcial')

  // ── 2. Guardar como nota de venta (no va al SII) ──────────────────────────────
  await page.getByRole('button', { name: /Realizar Venta/i }).first().click()
  await expect(page.getByText('¿Qué documento emitir?')).toBeVisible()
  await foto(page, '02-elegir-documento')
  await page.getByRole('button', { name: /Nota de venta \(respaldo\)/ }).click()

  await expect(page.getByText(/Nota de venta creada/i)).toBeVisible()
  await expect(page.getByText(/Pagado \$5\.000 · Por cobrar \$6\.900/)).toBeVisible()
  await foto(page, '03-nota-creada')
  await page.getByRole('button', { name: 'Nueva' }).click()

  // Nada se mandó a Bsale todavía
  expect(await enviadoABsale()).toHaveLength(0)

  // ── 3. La nota aparece en "Notas abiertas" con su saldo ───────────────────────
  await page.getByRole('button', { name: 'Notas abiertas' }).click()
  const nota = page.locator('.v-dialog').filter({ hasText: 'Notas de venta abiertas' })
  await expect(nota.getByText('Por cobrar $6.900')).toBeVisible()
  await foto(page, '04-notas-abiertas')

  // ── 4. Emitir BOLETA desde la nota: el pago de $5.000 se traspasa, solo se cobra el saldo ─
  await nota.getByRole('button', { name: 'Boleta' }).click()
  const emite = page.locator('.v-dialog').filter({ hasText: 'Boleta desde' })
  await expect(emite.getByText('Ya pagado en la nota')).toBeVisible()
  await expect(emite.getByText(/pasa automáticamente a este documento/)).toBeVisible()
  await foto(page, '05-emitir-desde-nota')

  // El saldo ($6.900) se paga en efectivo y se emite
  const sel = emite.locator('.v-select').first()
  await sel.click()
  await page.getByRole('option', { name: 'Efectivo', exact: true }).click()
  await expect(emite.getByText(/Asignado \$6\.900 \/ \$6\.900/)).toBeVisible()
  await emite.getByRole('button', { name: /Emitir boleta/i }).click()

  await expect(page.getByText('Boleta emitida')).toBeVisible()
  await foto(page, '06-boleta-emitida')

  // A Bsale llegó UNA boleta por el total completo, con los dos pagos (el de la nota + el saldo)
  const enviados = await enviadoABsale()
  expect(enviados).toHaveLength(1)
  const doc = enviados[0].cuerpo
  console.log('  [payload a Bsale]', JSON.stringify(doc).slice(0, 900))
  const pagos = (doc.payments || []).map(p => p.amount).sort((a, b) => a - b)
  expect(pagos).toEqual([5000, 6900])

  // La nota ya no queda abierta
  await page.getByRole('button', { name: 'Nueva' }).click()
  await page.getByRole('button', { name: 'Notas abiertas' }).click()
  await expect(page.getByText('No hay notas de venta pendientes de documento.')).toBeVisible()
  await foto(page, '07-sin-notas-abiertas')
})
