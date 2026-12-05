import { expect, fitsScreen, go, signIn, test } from './fixtures'

// Phase 8: the home dashboard per role, with charts that fit every screen.

test('dashboard: the owner sees the school in numbers and charts', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await go(page, '/')
  for (const name of [
    'Students',
    'Attendance today',
    'Fees',
    'Attendance, last 30 days',
    'Fees by class, this year',
  ]) {
    await expect(page.getByRole('region', { name, exact: true })).toBeVisible()
  }
  await fitsScreen(page)

  const trend = page.getByRole('region', { name: 'Attendance, last 30 days' })
  await expect(
    trend.getByRole('img', { name: 'Attendance, last 30 days' })
  ).toBeVisible()
  await trend.getByRole('button', { name: 'Show as a table' }).click()
  await expect(trend.getByRole('table')).toBeVisible()
  await expect(trend.getByRole('row').nth(1)).toContainText('%')
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('dashboard: a teacher sees only her classes, no money', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.teacher1')
  await go(page, '/')
  await expect(
    page.getByRole('region', { name: 'My classes, last 30 days' }).first()
  ).toBeVisible()
  await expect(
    page.getByRole('region', { name: 'Fees', exact: true })
  ).toHaveCount(0)
  await expect(
    page.getByRole('region', { name: 'Students', exact: true })
  ).toHaveCount(0)
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})
