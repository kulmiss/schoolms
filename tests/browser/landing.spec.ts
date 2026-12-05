import { expect, fitsScreen, go, signIn, test, track } from './fixtures'

// Phase 9: the public landing page, help centre and legal pages.

test('landing: visitors see the page; tabs, prices and FAQ work', async ({
  page,
  consoleErrors,
}) => {
  track(page)
  await page.goto('/')
  await expect(
    page.getByRole('heading', { level: 1, name: /Run your school/ })
  ).toBeVisible()
  await expect(
    page.getByRole('img', { name: /owner's dashboard/ })
  ).toBeVisible()
  await fitsScreen(page)

  await page.getByRole('tab', { name: 'Parents' }).click()
  await expect(page.getByRole('tabpanel')).toContainText('One page per child')

  const pro = page.locator('article', { hasText: 'Pro' })
  await page.getByRole('radio', { name: /Yearly/ }).click()
  await expect(pro.locator('[data-per]')).toHaveText('/ year')
  await page.getByLabel('Your region').selectOption('A')
  await expect(pro.locator('[data-price]')).toHaveText('$2,490')

  await page.getByText('Is it really free?').click()
  await expect(page.getByText('The Free plan has no time limit.')).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('landing: help centre search and an article', async ({
  page,
  consoleErrors,
}) => {
  track(page)
  await page.goto('/help')
  await page.getByLabel('Search the help').fill('receipt')
  await expect(
    page.getByRole('link', { name: /Fees and receipts/ })
  ).toBeVisible()
  await expect(page.getByRole('link', { name: /Take attendance/ })).toBeHidden()
  await page.getByRole('link', { name: /Fees and receipts/ }).click()
  await expect(
    page.getByRole('heading', { level: 1, name: 'Fees and receipts' })
  ).toBeVisible()
  await fitsScreen(page)
  await go(page, '/privacy')
  await expect(
    page.getByRole('heading', { name: 'Privacy policy' })
  ).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('landing: signed-in people get the app at "/"', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await go(page, '/')
  await expect(page.getByRole('heading', { name: /Welcome/ })).toBeVisible()
  expect(consoleErrors).toEqual([])
})
