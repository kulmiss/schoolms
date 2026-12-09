import { expect, fitsScreen, freshTotp, go, signIn, test } from './fixtures'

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
  await expect(page.getByText('Schools by plan', { exact: true })).toBeVisible()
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

test('log in as: the owner views the app as a teacher, then ends it', async ({
  page,
  consoleErrors,
}) => {
  // A fresh 2-step code may need up to 30 s (each code is used once).
  test.setTimeout(90_000)
  await signIn(page, 'demo.platform')
  const code = await freshTotp('JBSWY3DPEHPK3PXP')
  await page.getByRole('textbox').first().pressSequentially(code)
  await expect(page.getByText('Schools by plan', { exact: true })).toBeVisible()

  await go(page, '/admin/schools')
  await page.getByRole('link', { name: 'Sunrise Demo School' }).click()
  await page.getByRole('button', { name: 'Log in as…' }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByPlaceholder('Search name or email…').fill('Halima')
  await dialog.getByRole('button', { name: /Halima Noor/ }).click()
  await dialog
    .getByLabel('Reason (kept in the private log)')
    .fill('Browser test')
  await dialog.getByRole('button', { name: 'Log in as Halima Noor' }).click()

  const banner = page.getByText(
    /You are viewing as Halima Noor \(Sunrise Demo School\)/
  )
  await expect(banner).toBeVisible()
  await fitsScreen(page)
  // The session stays good across pages.
  await go(page, '/settings/notifications')
  await expect(banner).toBeVisible()

  await page.getByRole('button', { name: 'End' }).click()
  await expect(page.getByRole('button', { name: 'Log in as…' })).toBeVisible()
  await expect(banner).toHaveCount(0)
  expect(consoleErrors).toEqual([])
})
