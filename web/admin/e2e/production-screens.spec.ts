import { expect, test } from '@playwright/test'

const email = process.env.E2E_EMAIL ?? ''
const password = process.env.E2E_PASSWORD ?? ''

// Each screen opens with its heading and without an error, also with an empty database.
const SCREENS: [path: string, heading: RegExp][] = [
  ['/live', /^Live dashboard$/],
  ['/planner-list', /^Planner list$/],
  ['/reports', /^Reports$/],
  ['/operators', /^Operators$/],
  // The wall board is headed by its section's name.
  ['/wall', /.+/],
]

test('the production screens open', async ({ page }) => {
  test.skip(!email || !password, 'set E2E_EMAIL and E2E_PASSWORD')

  const errors: string[] = []
  page.on('pageerror', (error) => errors.push(error.message))
  page.on('response', (response) => {
    if (response.url().includes('/api/v1/') && response.status() >= 400) errors.push(`${response.status()} ${response.url()}`)
  })

  await page.goto('/')
  await page.waitForURL(/\/login/, { timeout: 30_000 })
  await page.getByLabel('Email').fill(email)
  await page.getByLabel('Password').fill(password)
  await page.getByRole('button', { name: 'Sign in' }).click()
  await expect(page.getByRole('navigation', { name: 'Main navigation' })).toBeVisible()

  for (const [path, heading] of SCREENS) {
    // In-app navigation: the tokens live in memory, so a reload would sign in again.
    await page.evaluate((to) => {
      window.history.pushState({}, '', to)
      window.dispatchEvent(new PopStateEvent('popstate'))
    }, path)
    await expect(page.getByRole('heading', { level: 1, name: heading })).toBeVisible()
    await page.waitForLoadState('networkidle')
    await expect(page.getByRole('alert')).toHaveCount(0)
  }

  expect(errors).toEqual([])
})
