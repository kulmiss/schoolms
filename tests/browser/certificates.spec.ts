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

test('certificates: the office picks a class and sees the ready templates', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await go(page, '/certificates')
  await expect(
    page.getByRole('heading', { name: 'Certificates and letters' })
  ).toBeVisible()

  await page.getByRole('combobox', { name: 'Template' }).click()
  await page.getByRole('option', { name: 'Study letter' }).click()
  await page.getByRole('combobox', { name: 'Class' }).click()
  await page.getByRole('option').first().click()
  await page
    .getByRole('checkbox', { name: 'Pick everyone in this list' })
    .click()
  await expect(
    page.getByRole('button', { name: /^Give to \d+ students$/ })
  ).toBeEnabled()
  await fitsScreen(page)

  await page.getByRole('tab', { name: 'Templates' }).click()
  for (const name of [
    'Certificate of achievement',
    'Study letter',
    'Leaving letter',
  ])
    await expect(page.getByRole('heading', { name })).toBeVisible()
  await page.getByRole('button', { name: 'Change Study letter' }).click()
  await expect(page.getByRole('button', { name: 'Full name' })).toBeVisible()
  await fitsScreen(page)
  await page.keyboard.press('Escape')

  await page.getByRole('tab', { name: 'Given' }).click()
  await expect(page.getByLabel('Find by name or number')).toBeVisible()
  expect(consoleErrors).toEqual([])
})

test('certificates: teachers do not see the menu item', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.teacher1')
  await go(page, '/')
  await expect(page.getByRole('link', { name: 'Certificates' })).toHaveCount(0)
  expect(consoleErrors).toEqual([])
})
