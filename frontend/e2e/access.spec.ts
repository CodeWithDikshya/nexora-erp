import { expect, test } from '@playwright/test'
import { signIn } from './helpers'

test('a wrong password is refused with a clear message', async ({ page }) => {
  await page.goto('/login')
  await page.getByLabel('Email').fill('admin@nexora.test')
  await page.getByLabel('Password', { exact: true }).fill('not-the-password')
  await page.getByRole('button', { name: 'Sign in' }).click()
  await expect(page.getByText('These details do not match an active account.')).toBeVisible()
})

test('signing in returns to the page that was asked for, and signing out ends the session', async ({
  page,
}) => {
  await page.goto('/invoices')
  await expect(page).toHaveURL(/\/login$/)
  await page.getByLabel('Email').fill('accountant@nexora.test')
  await page.getByLabel('Password', { exact: true }).fill('Password123')
  await page.getByRole('button', { name: 'Sign in' }).click()
  await expect(page.getByRole('heading', { name: 'Invoices' })).toBeVisible()

  await page.getByRole('button', { name: /Account menu/ }).click()
  await page.getByRole('menuitem', { name: 'Sign out' }).click()
  await expect(page).toHaveURL(/\/login$/)
  await page.goto('/invoices')
  await expect(page).toHaveURL(/\/login$/)
})

test('an employee sees self-service only, and the API refuses the rest', async ({ page }) => {
  await signIn(page, 'employee')
  const menu = page.getByRole('navigation', { name: 'Main' })
  await expect(menu.getByRole('link', { name: 'My payslips' })).toBeVisible()
  await expect(menu.getByRole('link', { name: 'Invoices' })).toHaveCount(0)
  await page.goto('/invoices')
  await expect(page.getByText('You do not have access to this page')).toBeVisible()
  expect(
    (
      await page.request.get('/api/v1/invoices', {
        headers: { Accept: 'application/json', Origin: new URL(page.url()).origin },
      })
    ).status(),
  ).toBe(403)
})

test('switching organization replaces everything on screen', async ({ page }) => {
  await signIn(page, 'admin')
  await page.getByRole('link', { name: 'Products', exact: true }).click()
  await expect(page.getByText('A4 paper ream')).toBeVisible()
  await page.getByRole('button', { name: /Switch organization/ }).click()
  await page.getByRole('menuitem', { name: 'Lakeside Traders' }).click()
  await page.getByRole('link', { name: 'Products', exact: true }).click()
  await expect(page.getByText('Rain poncho')).toBeVisible()
  await expect(page.getByText('A4 paper ream')).toHaveCount(0)
})

test('a table row opens from the keyboard', async ({ page }) => {
  await signIn(page, 'hr')
  await page.goto('/employees')
  await page.getByRole('button', { name: 'EMP-0001' }).focus()
  await page.keyboard.press('Enter')
  await expect(page.getByRole('heading', { name: 'Asmita Rai' })).toBeVisible()
})
