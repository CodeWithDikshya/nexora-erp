import { expect, type Page } from '@playwright/test'

export const PASSWORD = 'Password123'

export async function signIn(page: Page, who: string) {
  await page.context().clearCookies()
  await page.goto('/login')
  await page.getByLabel('Email').fill(`${who}@nexora.test`)
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD)
  await page.getByRole('button', { name: 'Sign in' }).click()
  await expect(page.getByRole('button', { name: /Account menu/ })).toBeVisible()
}

/** Picks an option from a searchable list. */
export async function choose(page: Page, label: string | RegExp, option: string) {
  await page.getByRole('combobox', { name: label }).click()
  await page.getByPlaceholder('Search', { exact: true }).fill(option)
  await page
    .getByRole('option', { name: new RegExp(option) })
    .first()
    .click()
}
