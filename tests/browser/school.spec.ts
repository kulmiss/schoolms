import { expect, openMenu, signIn, test } from './fixtures'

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
  await page.goto('/members')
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
  await page.goto('/roles')
  await expect(page.getByText('Page not found')).toBeVisible()
  expect(consoleErrors).toEqual([])
})

test('the activity log is complete and the recycle bin restores', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await page.goto('/activity')
  await expect(
    page.getByText('Moved role “Old exam team” to the recycle bin').first()
  ).toBeVisible()
  await page.getByRole('button', { name: 'Check the log' }).click()
  await expect(page.getByText(/The log is complete/)).toBeVisible()

  await page.goto('/recycle-bin')
  await expect(page.getByText('Old exam team')).toBeVisible()
  await page.getByRole('button', { name: 'Restore' }).click()
  await expect(page.getByText('Restored.')).toBeVisible()
  await expect(page.getByText('The recycle bin is empty.')).toBeVisible()

  // Put it back, so the next run finds the same demo data.
  await page.goto('/roles')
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
