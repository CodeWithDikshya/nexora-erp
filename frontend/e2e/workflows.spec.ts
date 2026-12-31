import { expect, type Page, test } from '@playwright/test'
import { choose, signIn } from './helpers'

async function stockOf(page: Page, product: string): Promise<number> {
  await page.goto(`/inventory/stock?search=${encodeURIComponent(product)}`)
  const row = page.getByRole('row').filter({ hasText: product })
  await expect(row).toHaveCount(1)
  return Number((await row.getByRole('cell').nth(2).innerText()).replace(/,/g, ''))
}

test('order to cash: sell, deliver, invoice and collect', async ({ page }) => {
  await signIn(page, 'sales')
  const before = await stockOf(page, 'Gel pen')
  await page.goto('/sales-orders/new')
  await choose(page, 'Customer', 'Orchid Hotel')
  await choose(page, 'From warehouse', 'Main warehouse')
  await choose(page, /Product, line 1/, 'Gel pen')
  await page.getByLabel('Quantity, line 1').fill('10')
  await page.getByRole('button', { name: 'Create draft order' }).click()
  await page.getByRole('button', { name: 'Confirm order' }).click()
  await expect(page.getByText('Confirmed', { exact: true })).toBeVisible()
  const order = page.url()
  expect(await stockOf(page, 'Gel pen')).toBe(before) // reserved, not gone

  await signIn(page, 'inventory')
  await page.goto(order)
  await page.getByRole('button', { name: 'Deliver goods' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Deliver goods' }).click()
  await expect(page.locator('h1 + span')).toHaveText('Delivered')
  expect(await stockOf(page, 'Gel pen')).toBe(before - 10)

  await signIn(page, 'accountant')
  await page.goto(order)
  await page.getByRole('button', { name: 'Create invoice' }).click()
  await page.getByRole('button', { name: 'Issue invoice' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Issue invoice' }).click()
  await expect(page.getByRole('heading', { name: /^INV-/ })).toBeVisible()
  await expect(page.getByText('NPR 2,938.00')).toBeVisible() // 10 × 260 + 13%

  await page.getByRole('button', { name: 'Record payment' }).click()
  await page.getByLabel('Amount').fill('938')
  await page.getByRole('dialog').getByRole('button', { name: 'Record payment' }).click()
  await expect(page.getByText('Partially paid')).toBeVisible()
  await page.getByRole('button', { name: 'Record payment' }).click()
  await expect(page.getByLabel('Amount')).toHaveValue('2000.00')
  await page.getByRole('dialog').getByRole('button', { name: 'Record payment' }).click()
  await expect(page.locator('h1 ~ span').getByText('Paid', { exact: true })).toBeVisible()

  const [pdf] = await Promise.all([
    page.waitForEvent('download'),
    page.getByRole('button', { name: 'Download PDF' }).click(),
  ])
  expect(pdf.suggestedFilename()).toMatch(/^INV-.*\.pdf$/)
})

test('purchase to stock: order, approve and receive in parts', async ({ page }) => {
  await signIn(page, 'inventory')
  const before = await stockOf(page, 'Bookshelf')
  await page.goto('/purchase-orders/new')
  await choose(page, 'Supplier', 'Woodline Furniture')
  await choose(page, 'Deliver to', 'Main warehouse')
  await choose(page, /Product, line 1/, 'Bookshelf')
  await expect(page.getByLabel('Unit price, line 1')).toHaveValue('5200.00')
  await page.getByLabel('Quantity, line 1').fill('8')
  await page.getByRole('button', { name: 'Create draft order' }).click()
  await page.getByRole('button', { name: 'Send for approval' }).click()
  await expect(page.getByText('Submitted', { exact: true })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Approve order' })).toHaveCount(0)
  const order = page.url()

  await signIn(page, 'admin')
  await page.goto(order)
  await page.getByRole('button', { name: 'Approve order' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Approve order' }).click()
  await expect(page.locator('h1 + span')).toHaveText('Approved')

  await signIn(page, 'inventory')
  await page.goto(order)
  await page.getByRole('button', { name: 'Receive goods' }).click()
  const quantity = page.getByRole('dialog').getByLabel(/Bookshelf/)
  await quantity.fill('9')
  await page.getByRole('dialog').getByRole('button', { name: 'Receive goods' }).click()
  await expect(page.getByText('Enter 0 to 8 for Bookshelf.')).toBeVisible()
  await quantity.fill('3')
  await page.getByRole('dialog').getByRole('button', { name: 'Receive goods' }).click()
  await expect(page.locator('h1 + span')).toHaveText('Partially received')
  expect(await stockOf(page, 'Bookshelf')).toBe(before + 3)
})

test('leave: request, approve and see the result', async ({ page }) => {
  await signIn(page, 'employee')
  await page.goto('/leave')
  await page.getByRole('button', { name: 'Request leave' }).click()
  await choose(page, 'Type of leave', 'Sick leave')
  const year = new Date().getFullYear() + 1
  await page.getByLabel('First day').fill(`${year}-03-01`)
  await page.getByLabel('Last day').fill(`${year}-03-03`)
  await page.getByLabel('Reason').fill('Planned check-up')
  await page.getByRole('button', { name: 'Send request' }).click()
  await expect(page.getByRole('row').filter({ hasText: `1 Mar ${year}` })).toContainText('Pending')

  await signIn(page, 'hr')
  await page.goto('/leave')
  const row = page.getByRole('row').filter({ hasText: `1 Mar ${year}` })
  await row.getByRole('button', { name: 'Approve' }).click()
  await page.getByRole('button', { name: 'Approve leave' }).click()
  await expect(row).toContainText('Approved')

  await signIn(page, 'employee')
  // The queue delivers it a moment later, so look again until it is there.
  await expect(async () => {
    await page.reload()
    await expect(page.getByRole('button', { name: /Notifications, \d+ unread/ })).toBeVisible({
      timeout: 2_000,
    })
  }).toPass({ timeout: 20_000 })
  await page.getByRole('button', { name: /Notifications/ }).click()
  await expect(page.getByText('Leave approved').first()).toBeVisible()
})

test('attendance: check in once, then check out', async ({ page }) => {
  await signIn(page, 'employee')
  await page.getByRole('button', { name: 'Check in' }).click()
  await expect(page.getByText(/^In at/)).toBeVisible()
  await page.getByRole('button', { name: 'Check out' }).click()
  await expect(page.getByText(/out at/)).toBeVisible()
  await expect(page.getByRole('button', { name: 'Check in' })).toHaveCount(0)
})

test('payroll: an admin approves what HR prepared, and the employee can open the payslip', async ({
  page,
}) => {
  await signIn(page, 'admin')
  await page.goto('/payroll')
  await page.getByRole('row').filter({ hasText: 'Submitted' }).click()
  await page.getByRole('button', { name: 'Approve payroll' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Approve payroll' }).click()
  await expect(page.locator('h1 + span')).toHaveText('Approved')
  const number = await page.getByRole('heading', { level: 1 }).innerText()

  await signIn(page, 'employee')
  await page.goto('/my/payslips')
  await page.getByRole('row').filter({ hasText: 'Approved' }).click()
  await expect(page.getByText(new RegExp(number))).toBeVisible()
  await expect(page.getByText('How it was worked out')).toBeVisible()
})
