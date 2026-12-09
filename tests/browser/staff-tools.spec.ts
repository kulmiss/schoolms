import { expect, fitsScreen, go, signIn, test } from './fixtures'

// Phase 7: leave, payroll, payslips, lesson plans, class diary on the demo school.

test('payroll: the owner opens this month’s draft', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await go(page, '/payroll')
  const months = page.getByRole('list', { name: 'Months' })
  await expect(months.getByText('Approved')).toBeVisible()
  await fitsScreen(page)
  await months
    .getByRole('listitem')
    .filter({ hasText: 'Draft' })
    .getByRole('button', { name: 'Open' })
    .click()
  await expect(
    page.getByRole('button', { name: 'Approve and lock' })
  ).toBeVisible()
  await expect(page.getByRole('table').getByRole('row').nth(1)).toBeVisible()
  await fitsScreen(page)

  await page.getByRole('tab', { name: 'Allowances and deductions' }).click()
  await expect(
    page
      .getByRole('list', { name: 'Allowances and deductions' })
      .getByText('Income tax')
  ).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('payroll: staff cannot run it, but see their own payslips', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.teacher1')
  const res = await page.request.get('/api/v1/payroll/runs', {
    headers: {
      Accept: 'application/json',
      Referer: `${new URL(page.url()).origin}/`,
    },
  })
  expect(res.status()).toBe(403)
  await go(page, '/payslips')
  await expect(
    page.getByRole('list', { name: 'My payslips' }).getByRole('listitem')
  ).toHaveCount(1)
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('leave and lesson plans: a teacher and the principal', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.teacher1')
  await go(page, '/leave')
  await expect(page.getByText(/of 21 days left/)).toBeVisible()
  await fitsScreen(page)
  await page.getByRole('button', { name: 'Ask for leave' }).click()
  await expect(page.getByRole('dialog')).toBeVisible()
  await fitsScreen(page)
  await page.keyboard.press('Escape')

  await go(page, '/lesson-plans')
  await expect(
    page.getByRole('list', { name: 'My plans' }).getByText('Needs changes')
  ).toBeVisible()
  await fitsScreen(page)
  await page.getByRole('button', { name: 'New plan' }).click()
  await expect(page.getByRole('dialog')).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('leave: the principal sees requests to decide', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.principal')
  await go(page, '/leave')
  await page.getByRole('tab', { name: 'To decide' }).click()
  await expect(page.getByRole('list', { name: 'To decide' })).toBeVisible()
  await fitsScreen(page)
  await go(page, '/lesson-plans')
  await page.getByRole('tab', { name: 'All plans' }).click()
  await expect(page.getByRole('list', { name: 'All plans' })).toBeVisible()
  expect(consoleErrors).toEqual([])
})

test('diary: a teacher opens the diary', async ({ page, consoleErrors }) => {
  await signIn(page, 'demo.teacher1')
  await go(page, '/diary')
  await expect(page.getByRole('form', { name: 'Write' })).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('diary: the demo child reads the class diary', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.student')
  await go(page, '/portal/me')
  await page
    .getByRole('region', { name: 'Class diary' })
    .getByRole('link', { name: 'See more' })
    .click()
  await expect(page.getByRole('heading', { name: 'Class diary' })).toBeVisible()
  await expect(
    page
      .getByRole('list', { name: 'Class diary' })
      .getByRole('listitem')
      .first()
  ).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})
