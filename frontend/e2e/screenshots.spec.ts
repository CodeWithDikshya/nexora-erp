import { test } from '@playwright/test'
import { signIn } from './helpers'

/** Refreshes docs/screenshots. Run with: SCREENSHOTS=1 npx playwright test screenshots */
test.skip(!process.env.SCREENSHOTS, 'only on request')

const out = '../docs/screenshots'
const shots: [string, string, string][] = [
  ['admin', '/', 'dashboard'],
  ['admin', '/purchase-orders/18', 'purchase-order'],
  ['admin', '/inventory/stock?tab=movements', 'stock-ledger'],
  ['admin', '/payslips/1', 'payslip'],
  ['admin', '/invoices', 'invoices'],
  ['admin', '/reports?report=revenue&from=2026-07-01&to=2026-12-31', 'reports'],
  ['admin', '/audit-log', 'audit-log'],
]

test('pages', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 })
  await signIn(page, 'admin')
  for (const [, url, name] of shots) {
    await page.goto(url)
    await page.waitForLoadState('networkidle')
    await page.screenshot({ path: `${out}/${name}.png` })
  }
  await page.evaluate(() => localStorage.setItem('nexora.theme', 'dark'))
  await page.goto('/')
  await page.waitForLoadState('networkidle')
  await page.screenshot({ path: `${out}/dashboard-dark.png` })
  await page.goto('/invoices/new')
  await page.waitForLoadState('networkidle')
  await page.screenshot({ path: `${out}/invoice-form-dark.png` })
})

test('phone', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto('/login')
  await page.waitForLoadState('networkidle')
  await page.screenshot({ path: `${out}/phone-login.png` })
  await signIn(page, 'admin')
  for (const [url, name] of [
    ['/', 'phone-dashboard'],
    ['/invoices', 'phone-invoices'],
    ['/sales-orders/new', 'phone-order-form'],
  ] as const) {
    await page.goto(url)
    await page.waitForLoadState('networkidle')
    await page.screenshot({ path: `${out}/${name}.png` })
    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    )
    if (overflow > 0) throw new Error(`${url} scrolls sideways by ${overflow}px on a phone`)
  }
})
