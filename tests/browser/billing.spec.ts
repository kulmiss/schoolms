import { expect, fitsScreen, freshTotp, go, signIn, test } from './fixtures'

// Phase 8: our billing of schools (D164).

test('billing: the owner sees the plan page; the demo school is never billed', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await go(page, '/settings/billing')
  await expect(
    page.getByRole('heading', { name: 'Plan & billing' })
  ).toBeVisible()
  await expect(
    page.getByRole('heading', { name: 'What you use' })
  ).toBeVisible()
  await expect(
    page.getByText('This is a demo school. It is never billed.')
  ).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('billing: a teacher has no plan page', async ({ page, consoleErrors }) => {
  await signIn(page, 'demo.teacher1')
  await go(page, '/settings/billing')
  await expect(page.getByText('Page not found')).toBeVisible()
  expect(consoleErrors).toEqual([])
})

test('billing: Super Admin sets company details and opens a school', async ({
  page,
  consoleErrors,
}) => {
  // A fresh 2-step code may need up to 30 s (each code is used once).
  test.setTimeout(90_000)
  await signIn(page, 'demo.platform')
  const code = await freshTotp('JBSWY3DPEHPK3PXP')
  await page.getByRole('textbox').first().pressSequentially(code)
  await expect(page.getByText('Schools by plan', { exact: true })).toBeVisible()

  await go(page, '/admin/billing')
  await expect(page.getByRole('heading', { name: 'Billing' })).toBeVisible()
  await page.getByRole('tab', { name: 'Company & regions' }).click()
  await page.getByLabel('Tax % (0 = no tax)').fill('16')
  await page.getByRole('button', { name: 'Save' }).click()
  await expect(page.getByText('Saved').first()).toBeVisible()
  await expect(page.getByText(/^AD, AE, AG/)).toBeVisible()
  await fitsScreen(page)

  await go(page, '/admin/schools')
  await page.getByRole('link', { name: 'Sunrise Demo School' }).click()
  await expect(
    page.getByText('This is a demo school. It is never billed.')
  ).toBeVisible()
  await expect(
    page.getByRole('button', { name: 'Activate or renew' })
  ).toHaveCount(0)
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})
