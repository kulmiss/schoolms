import { type Page } from '@playwright/test'
import { expect, go, settle, signIn, test } from './fixtures'

/** The page never scrolls sideways (phones and tablets included). */
async function fitsScreen(page: Page) {
  await settle(page)
  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth - window.innerWidth
  )
  expect(overflow, 'page wider than the screen').toBeLessThanOrEqual(1)
}

test('expenses: the accountant records an expense and voids it', async ({
  page,
  consoleErrors,
}, info) => {
  const note = `Browser test ${info.project.name} ${Date.now()}`
  await signIn(page, 'demo.accountant')
  await go(page, '/finance')
  await expect(
    page.getByRole('heading', { name: 'Expenses and income' })
  ).toBeVisible()
  await fitsScreen(page)

  await page.getByRole('button', { name: 'Add expense' }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Amount').fill('123')
  await dialog.getByLabel('Note (optional)').fill(note)
  await dialog.getByRole('button', { name: 'Save' }).click()
  await expect(dialog).toBeHidden()
  const row = page.getByRole('listitem').filter({ hasText: note })
  await expect(row).toBeVisible()

  await row.getByRole('button', { name: /^Void / }).click()
  const confirm = page.getByRole('alertdialog')
  await confirm.getByLabel('Reason').fill('Browser test')
  await confirm.getByRole('button', { name: 'Void' }).click()
  await expect(row.getByText('Void', { exact: true })).toBeVisible()
  expect(consoleErrors).toEqual([])
})

test('expenses: income vs expenses for the last year', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await go(page, '/finance')
  await page.getByRole('tab', { name: 'Income vs expenses' }).click()
  const table = page.getByRole('table', { name: 'Income vs expenses' })
  await expect(table.getByRole('row', { name: /^Fees received/ })).toBeVisible()
  await expect(table.getByRole('row', { name: /^Left over/ })).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('expenses: the principal only looks', async ({ page, consoleErrors }) => {
  await signIn(page, 'demo.principal')
  await go(page, '/finance')
  await expect(
    page.getByRole('heading', { name: 'Expenses and income' })
  ).toBeVisible()
  await expect(page.getByRole('button', { name: 'Add expense' })).toHaveCount(0)
  expect(consoleErrors).toEqual([])
})
