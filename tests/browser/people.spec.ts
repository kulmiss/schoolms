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

/** The number in a "123 students" line, once the list has loaded. */
async function count(page: Page, pattern: RegExp): Promise<number> {
  await expect(
    page
      .getByText(/^[A-Z]+-\d{4}-\d{4}/)
      .filter({ visible: true })
      .first()
  ).toBeVisible()
  const text = await page.getByText(pattern).first().textContent()
  return Number((text ?? '').replace(/[^0-9]/g, ''))
}

test('the owner finds a student and sees the family', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await go(page, '/students')
  await expect(page.getByText('822 students')).toBeVisible()
  await fitsScreen(page)

  await page.getByPlaceholder('Search name or number').fill('Joy Achieng')
  // The demo parent's younger child is in KG 1.
  await page
    .getByRole('row')
    .filter({ hasText: 'KG 1' })
    .getByRole('link', { name: /Joy Achieng/ })
    .first()
    .click()
  await expect(page.getByRole('heading', { name: 'Joy Achieng' })).toBeVisible()
  await expect(
    page
      .getByText(/DEMO-\d{4}-\d{4}/)
      .filter({ visible: true })
      .first()
  ).toBeVisible()
  await page.getByRole('tab', { name: 'Guardians' }).click()
  await expect(
    page.getByText('Mary Achieng').filter({ visible: true }).first()
  ).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('a teacher sees only the students she teaches', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.teacher1')
  await go(page, '/students')
  const mine = await count(page, /^\d+ students?$/)
  expect(mine).toBeGreaterThan(0)
  expect(mine).toBeLessThan(822)
  expect(consoleErrors).toEqual([])
})

test('staff records show work, qualifications and lessons', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await go(page, '/staff')
  await expect(page.getByText(/^\d+ staff members$/)).toBeVisible()
  await fitsScreen(page)
  await page.getByPlaceholder('Search name, number or job').fill('Halima')
  await page.getByRole('link', { name: 'Halima Noor' }).click()
  await expect(page.getByRole('heading', { name: 'Halima Noor' })).toBeVisible()
  await expect(
    page.getByText('Mathematics teacher').filter({ visible: true }).first()
  ).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('classes and years show last year as archived', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await go(page, '/academic')
  await expect(
    page.getByText('2025/2026').filter({ visible: true }).first()
  ).toBeVisible()
  await expect(
    page.getByText('Archived (read-only)').filter({ visible: true }).first()
  ).toBeVisible()
  await page.getByRole('tab', { name: 'Classes' }).click()
  await expect(
    page.getByText('Grade 12').filter({ visible: true }).first()
  ).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('the timetable has full weeks', async ({ page, consoleErrors }) => {
  await signIn(page, 'demo.owner')
  await go(page, '/timetable')
  await expect(
    page.getByText('Literacy').filter({ visible: true }).first()
  ).toBeVisible()
  await fitsScreen(page)
  await go(page, '/import')
  await expect(page.getByRole('heading', { name: 'Import' })).toBeVisible()
  expect(consoleErrors).toEqual([])
})

test('a teacher sees her own week', async ({ page, consoleErrors }) => {
  await signIn(page, 'demo.teacher1')
  await go(page, '/timetable')
  await expect(
    page.getByText('Mathematics').filter({ visible: true }).first()
  ).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('the setup guide shows every step as done', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.hope.owner')
  await go(page, '/setup')
  await expect(
    page.getByRole('heading', { name: 'Set up your school' })
  ).toBeVisible()
  await expect(
    page.getByText('Current year: 2019 E.C.', { exact: true })
  ).toBeVisible()
  await expect(
    page.getByText('Setup is finished. You can still change anything here.')
  ).toBeVisible()
  await expect(page.getByRole('img', { name: 'Not done yet' })).toHaveCount(0)
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('a centre that opens on Saturday shows Saturday lessons', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.skills.owner')
  await go(page, '/timetable')
  await expect(
    page.getByText('Mathematics').filter({ visible: true }).first()
  ).toBeVisible()
  // Wide screens show the week; phones show one day with a day picker.
  const picker = page.getByRole('combobox', { name: 'Day' })
  if (await picker.isVisible()) {
    await picker.click()
    await expect(page.getByRole('option', { name: 'Saturday' })).toBeVisible()
    await expect(page.getByRole('option', { name: 'Friday' })).toHaveCount(0)
    await page.keyboard.press('Escape')
  } else {
    await expect(page.getByText('Saturday', { exact: true })).toBeVisible()
    await expect(page.getByText('Friday', { exact: true })).toHaveCount(0)
  }
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})
