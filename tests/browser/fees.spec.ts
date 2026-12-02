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
