import { expect, fitsScreen, freshTotp, go, signIn, test } from './fixtures'

// Phase 8 step 9: Super Admin tools, seen from a school and from Super Admin.

test("tools: feedback and What's new from a school", async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.teacher1')
  await go(page, '/whats-new')
  await expect(page.getByRole('heading', { name: "What's new" })).toBeVisible()
  await fitsScreen(page)

  await page.getByRole('button', { name: 'Halima Noor', exact: true }).click()
  await page.getByRole('menuitem', { name: 'Send feedback' }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Message').fill('Browser test: all good here.')
  await dialog.getByRole('button', { name: 'Send' }).click()
  await expect(page.getByText('Thank you! We got your message.')).toBeVisible()
  expect(consoleErrors).toEqual([])
})

test('tools: Super Admin pages open and fit the screen', async ({
  page,
  consoleErrors,
}) => {
  // A fresh 2-step code may need up to 30 s (each code is used once).
  test.setTimeout(90_000)
  await signIn(page, 'demo.platform')
  const code = await freshTotp('JBSWY3DPEHPK3PXP')
  await page.getByRole('textbox').first().pressSequentially(code)
  await expect(page.getByText('Schools by plan', { exact: true })).toBeVisible()
  await expect(
    page.getByRole('region', { name: 'New schools per month' })
  ).toBeVisible()
  await fitsScreen(page)

  for (const [path, heading] of [
    ['/admin/maintenance', 'Maintenance'],
    ['/admin/whats-new', "What's new"],
    ['/admin/feedback', 'Feedback'],
    ['/admin/closures', 'Closure requests'],
    ['/admin/staff', 'Helpers'],
  ] as const) {
    await go(page, path)
    await expect(page.getByRole('heading', { name: heading })).toBeVisible()
    await fitsScreen(page)
  }
  expect(consoleErrors).toEqual([])
})
