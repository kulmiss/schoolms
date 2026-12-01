import { expect, freshTotp, signIn, test, go } from './fixtures'

test('the Super Admin signs in with 2-step and opens the platform', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.platform')
  await expect(
    page.getByRole('heading', { name: '2-step sign-in' })
  ).toBeVisible()
  // The code is sent as soon as the 6th digit is typed.
  const code = await freshTotp('JBSWY3DPEHPK3PXP')
  await page.getByRole('textbox').first().pressSequentially(code)

  // Staff in no school land in Super Admin.
  await expect(page.getByText('Schools by plan')).toBeVisible()
  await go(page, '/admin/schools')
  await expect(
    page.getByRole('link', { name: 'Sunrise Demo School' })
  ).toBeVisible()
  await go(page, '/admin/log')
  await page.getByRole('button', { name: 'Check the log' }).click()
  await expect(page.getByText(/The log is complete/)).toBeVisible()
  expect(consoleErrors).toEqual([])
})

test('school people get "page not found" in Super Admin', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await expect(
    page.getByRole('heading', { name: 'Welcome, Sara Bekele' })
  ).toBeVisible()
  await go(page, '/admin')
  await expect(page.getByText('Page not found')).toBeVisible()
  expect(consoleErrors).toEqual([])
})
