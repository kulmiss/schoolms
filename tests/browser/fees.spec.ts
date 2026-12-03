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

test('fees: the office finds a student and sees the fee setup', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await go(page, '/fees')
  await expect(page.getByRole('heading', { name: 'Fees' })).toBeVisible()

  await page.getByLabel('Find a student').fill('Joy')
  await page.getByRole('button', { name: /Joy / }).first().click()
  await expect(page.getByText('Still to pay').first()).toBeVisible()
  await fitsScreen(page)

  await page.getByRole('tab', { name: 'Fee setup' }).click()
  await expect(page.getByRole('heading', { name: 'Fee types' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Fee plans' })).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('fees: teachers cannot open fees', async ({ page, consoleErrors }) => {
  await signIn(page, 'demo.teacher1')
  const res = await page.request.get('/api/v1/fees/setup', {
    headers: {
      Accept: 'application/json',
      Referer: `${new URL(page.url()).origin}/`,
    },
  })
  expect(res.status()).toBe(403)
  expect(consoleErrors).toEqual([])
})

test('fees: the owner takes a payment from a student who owes', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await go(page, '/fees')
  // The most overdue student (top of the debtors list), found by number.
  await page.getByRole('tab', { name: 'Reports' }).click()
  const first = page
    .getByRole('table', { name: 'Debtors' })
    .locator('tbody tr')
    .first()
  const number = (
    await first.locator('td').first().locator('div').nth(1).innerText()
  )
    .split(' · ')[0]
    .trim()

  await page.getByRole('tab', { name: 'Students' }).click()
  await page.getByLabel('Find a student').fill(number)
  await page.getByRole('button', { name: new RegExp(number) }).click()
  await page.getByRole('button', { name: 'Take payment' }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Amount received').fill('10')
  await dialog.getByRole('button', { name: 'Save and make receipt' }).click()
  await expect(
    // Branch code first: MAIN or NORTH (the North campus has its own numbers).
    page.getByText(/Receipt [A-Z]+-\d{6}: .*10\.00 received\./)
  ).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('fees: reports show collected vs owed and debtors, with a file', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.accountant')
  await go(page, '/fees')
  await page.getByRole('tab', { name: 'Reports' }).click()
  const collection = page.getByRole('table', { name: 'Collected vs owed' })
  await expect(collection.getByRole('row', { name: /^Total/ })).toBeVisible()
  await expect(page.getByRole('table', { name: 'Debtors' })).toBeVisible()
  await fitsScreen(page)

  const download = page.waitForEvent('download')
  await page.getByRole('button', { name: 'Download (CSV)' }).click()
  expect((await download).suggestedFilename()).toMatch(
    /^debtors-\d{4}-\d{2}-\d{2}\.csv$/
  )

  await page.getByRole('tab', { name: 'Reminders' }).click()
  await expect(page.getByLabel('Day')).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('fees: the cashier sees the day to close and the closings', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.accountant')
  await go(page, '/fees')
  await page.getByRole('tab', { name: 'Cash' }).click()
  await expect(page.getByRole('heading', { name: 'My day' })).toBeVisible()
  await expect(page.getByText('Cash expected').first()).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Closings' })).toBeVisible()
  await expect(page.getByLabel('Cash counted in the drawer')).toBeVisible()
  await expect(
    page.getByRole('button', { name: /^Reopen the day of / }).first()
  ).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('fees: the owner sees money waiting for a decision', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await go(page, '/fees')
  await page.getByRole('tab', { name: /Waiting/ }).click()
  await expect(
    page.getByRole('heading', { name: 'Extra money on receipts' })
  ).toBeVisible()
  await expect(
    page
      .getByRole('button', { name: /^Keep the extra money on receipt / })
      .first()
  ).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})
