import { expect, test } from '@playwright/test'

const email = process.env.E2E_EMAIL ?? ''
const password = process.env.E2E_PASSWORD ?? ''

test('master data: create, search, import and export', async ({ page }) => {
  test.skip(!email || !password, 'set E2E_EMAIL and E2E_PASSWORD')
  const code = `E2E${Date.now()}`

  await page.goto('/buyers')
  await page.waitForURL(/\/login/, { timeout: 30_000 })
  await page.getByLabel('Email').fill(email)
  await page.getByLabel('Password').fill(password)
  await page.getByRole('button', { name: 'Sign in' }).click()
  await page.goto('/buyers')
  await expect(page.getByRole('heading', { name: 'Buyers' })).toBeVisible({ timeout: 15_000 })
  expect(await page.evaluate(() => getComputedStyle(document.body).fontSize)).toBe('14px')

  await page.getByRole('button', { name: 'New buyer' }).click()
  await page.getByLabel('Code').fill(code)
  await page.getByLabel('Name').fill('Browser test buyer')
  await page.getByRole('button', { name: 'Save' }).click()
  await expect(page.getByRole('dialog')).toBeHidden()
  const searched = page.waitForRequest((r) => r.url().includes(`search=${code}`))
  await page.getByRole('searchbox', { name: 'Search' }).fill(code)
  await expect(page.getByRole('searchbox', { name: 'Search' })).toHaveValue(code)
  await searched
  await expect(page.getByRole('cell', { name: code })).toBeVisible()

  await page.getByLabel('CSV file').setInputFiles({ name: 'buyers.csv', mimeType: 'text/csv', buffer: Buffer.from(`code,name\n${code},Imported name\n`) })
  await expect(page.getByRole('cell', { name: 'Imported name' })).toBeVisible()

  const download = page.waitForEvent('download')
  await page.getByRole('button', { name: 'Export CSV' }).click()
  expect((await download).suggestedFilename()).toBe('buyers.csv')

  await page.getByRole('button', { name: 'Delete' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Delete' }).click()
  await expect(page.getByText('No matches.')).toBeVisible()

  await page.goto('/materials')
  await expect(page.getByRole('combobox', { name: 'Category' })).toContainText('Fabric')
})
