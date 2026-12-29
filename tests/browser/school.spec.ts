import { expect, openMenu, signIn, test, go, fitsScreen } from './fixtures'

test('the owner signs in and sees the school portal', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await expect(
    page.getByRole('heading', { name: 'Welcome, Sara Bekele' })
  ).toBeVisible()
  await openMenu(page)
  for (const item of ['People', 'Roles', 'Activity log', 'Recycle bin']) {
    await expect(page.getByRole('link', { name: item }).first()).toBeVisible()
  }
  expect(consoleErrors).toEqual([])
})

test('people are listed in the table', async ({ page, consoleErrors }) => {
  await signIn(page, 'demo.owner')
  await go(page, '/members')
  await expect(page.getByText('Halima Noor')).toBeVisible()
  expect(consoleErrors).toEqual([])
})

test('a teacher cannot open owner pages', async ({ page, consoleErrors }) => {
  await signIn(page, 'demo.teacher1')
  await expect(
    page.getByRole('heading', { name: 'Welcome, Halima Noor' })
  ).toBeVisible()
  await openMenu(page)
  await expect(page.getByRole('link', { name: 'Roles' })).toHaveCount(0)
  await go(page, '/roles')
  await expect(page.getByText('Page not found')).toBeVisible()
  expect(consoleErrors).toEqual([])
})

test('the activity log is complete and the recycle bin restores', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await go(page, '/activity')
  // Only role changes: other tests add many newer lines to the shared demo log.
  await page.getByRole('combobox', { name: 'Show' }).click()
  await page.getByRole('option', { name: 'Roles', exact: true }).click()
  await expect(
    page.getByText('Moved role “Old exam team” to the recycle bin').first()
  ).toBeVisible()
  await page.getByRole('button', { name: 'Check the log' }).click()
  await expect(page.getByText(/The log is complete/)).toBeVisible()

  await go(page, '/recycle-bin')
  await expect(page.getByText('Old exam team')).toBeVisible()
  // Many kinds of things can be in the bin: their tabs scroll, the page does not get wider.
  await fitsScreen(page)
  await page.getByRole('button', { name: 'Restore' }).click()
  await expect(page.getByText('Restored.')).toBeVisible()
  await expect(page.getByText('The recycle bin is empty.')).toBeVisible()

  // Put it back, so the next run finds the same demo data.
  await go(page, '/roles')
  await page
    .getByRole('row', { name: /Old exam team/ })
    .getByRole('button', { name: 'Move to recycle bin' })
    .click()
  await page
    .getByRole('alertdialog')
    .getByRole('button', { name: 'Move to recycle bin' })
    .click()
  await expect(page.getByText(/Moved to the recycle bin/)).toBeVisible()
  expect(consoleErrors).toEqual([])
})

test('dark mode works', async ({ page, consoleErrors }) => {
  await page.emulateMedia({ colorScheme: 'dark' })
  await signIn(page, 'demo.owner')
  await expect(
    page.getByRole('heading', { name: 'Welcome, Sara Bekele' })
  ).toBeVisible()
  await expect(page.locator('html')).toHaveClass(/dark/)
  expect(consoleErrors).toEqual([])
})
