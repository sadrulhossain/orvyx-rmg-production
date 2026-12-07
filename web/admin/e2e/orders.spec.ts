import { expect, test, type Page } from '@playwright/test'

const email = process.env.E2E_EMAIL ?? ''
const password = process.env.E2E_PASSWORD ?? ''

async function create(page: Page, button: string, fields: Record<string, string>, selects: Record<string, string | number> = {}) {
  await page.getByRole('button', { name: button }).click()
  const dialog = page.getByRole('dialog')
  for (const [label, value] of Object.entries(fields)) await dialog.getByLabel(label).fill(value)
  for (const [label, value] of Object.entries(selects)) {
    await dialog.getByLabel(label).selectOption(typeof value === 'number' ? { index: value } : { label: value })
  }
  await dialog.getByRole('button', { name: 'Save' }).click()
  await expect(dialog).toBeHidden()
}

// Leaves its records behind: a planned order cannot be deleted.
test('order: style with materials, quantities, file, plan and shortage', async ({ page }) => {
  // One long journey from a new buyer to printed bundle tickets.
  test.setTimeout(300_000)
  test.skip(!email || !password, 'set E2E_EMAIL and E2E_PASSWORD')
  const run = `E2E${Date.now()}`
  const section = (name: string) => page.getByRole('region', { name })

  await page.goto('/buyers')
  await page.waitForURL(/\/login/, { timeout: 30_000 })
  await page.getByLabel('Email').fill(email)
  await page.getByLabel('Password').fill(password)
  await page.getByRole('button', { name: 'Sign in' }).click()
  await page.goto('/buyers')
  await expect(page.getByRole('heading', { name: 'Buyers' })).toBeVisible({ timeout: 15_000 })
  await create(page, 'New buyer', { Code: run, Name: `Buyer ${run}` })

  await page.goto('/materials')
  await create(page, 'New material', { Code: run, Name: `Fabric ${run}`, 'Wastage %': '4' }, { Category: 'Fabric', Unit: 'm' })

  await page.goto('/colours')
  await create(page, 'New colour', { Code: run, Name: `Colour ${run}` })

  await page.goto('/styles')
  await create(page, 'New style', { 'Style code': run, Name: 'Browser test shirt' }, { Buyer: `Buyer ${run}`, 'Garment type': 1 })
  await page.waitForURL(/\/styles\/\d+/)

  const bom = section('Bill of materials')
  await bom.getByRole('button', { name: 'Add material' }).click()
  await bom.getByLabel('Material', { exact: true }).selectOption({ label: `${run} - Fabric ${run}` })
  await bom.getByLabel('Per piece').fill('1.5')
  await bom.getByRole('button', { name: 'Save materials' }).click()
  await expect(page.getByText('Bill of materials saved')).toBeVisible()

  const files = section('Files')
  await files.getByLabel('Choose a file').setInputFiles({ name: 'tech-pack.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF') })
  await expect(files.getByText('tech-pack.pdf', { exact: false })).toBeVisible()
  const download = page.waitForEvent('download')
  await files.getByRole('button', { name: 'Download tech-pack.pdf' }).click()
  expect((await download).suggestedFilename()).toBe('tech-pack.pdf')

  await page.goto('/orders')
  await create(page, 'New order', { 'Order number': run, 'Order date': '2030-01-02', 'Delivery date': '2030-04-01' }, { Style: `${run} - Browser test shirt` })
  await page.waitForURL(/\/orders\/\d+/)

  const quantities = section('Quantities')
  await quantities.getByLabel('Add colour').selectOption({ label: `Colour ${run}` })
  await quantities.getByLabel(`Colour ${run} M`, { exact: true }).fill('30')
  await quantities.getByLabel(`Colour ${run} M`, { exact: true }).press('Control+Enter')
  await expect(page.getByText('Quantities saved')).toBeVisible()
  await expect(page.getByText('30 pieces', { exact: false })).toBeVisible()

  await page.getByRole('button', { name: 'Confirm', exact: true }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Confirm', exact: true }).click()

  const plan = section('Order plan')
  await plan.getByLabel('Material needed by').fill('2030-02-01')
  await plan.getByLabel('Cutting starts').fill('2030-02-10')
  await plan.getByRole('button', { name: 'Plan order' }).click()
  await expect(section('Batches (3)')).toBeVisible()

  await page.goto('/shortages')
  await page.getByRole('searchbox', { name: 'Search' }).fill(run)
  await expect(page.getByRole('row').filter({ hasText: run }).getByRole('cell', { name: '46.8 m' })).toBeVisible()

  // Line loading with a typed target, then cutting down to printable tickets.
  await page.goto('/sections')
  await create(page, 'New section', { Code: run, Name: `Sewing ${run}` }, { 'Kind of work': 'Sewing' })
  await page.goto('/lines')
  await create(page, 'New line', { Code: run, Name: 'Browser test line', Operators: '20' }, { Section: `Sewing ${run}` })

  await page.goto('/line-loading')
  const load = section('Load an order')
  await load.getByLabel('Order').selectOption({ label: `${run} (30 pcs, due 2030-04-01)` })
  await load.getByLabel('Stage').selectOption({ label: 'Assembly' })
  await load.getByLabel('Line').selectOption({ label: `${run} - Browser test line` })
  await load.getByLabel('Target per hour').fill('10')
  await load.getByRole('button', { name: 'Load' }).click()
  await expect(section(`${run} - Browser test line`).getByRole('cell', { name: 'Assembly' })).toBeVisible()

  await page.goto('/cutting')
  await page.getByRole('link', { name: run, exact: true }).click()
  await page.getByRole('button', { name: 'New lay' }).click()
  const lay = page.getByRole('form', { name: 'New lay' })
  await lay.getByLabel('Marker length').fill('1.5')
  await lay.getByLabel('Marker M', { exact: true }).fill('1')
  await lay.getByLabel('Roll number').fill('R1')
  await lay.getByLabel('Shade lot').fill('A')
  await lay.getByLabel('Plies').fill('30')
  await lay.getByLabel('Fabric used').fill('45')
  await lay.getByRole('button', { name: 'Save lay' }).click()
  await page.getByRole('button', { name: 'Cut', exact: true }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Cut', exact: true }).click()
  await expect(page.getByText('cut into 3 bundles')).toBeVisible()

  await page.getByRole('link', { name: 'Tickets', exact: true }).click()
  await expect(page.getByRole('img', { name: /^QR code/ })).toHaveCount(3)
  await expect(page.getByRole('img', { name: `QR code ${run}#3` })).toBeVisible()
})
