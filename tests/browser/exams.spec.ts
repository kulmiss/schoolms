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

test('the office sees the term’s exams, grading and setup', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await go(page, '/exams')
  await expect(
    page.getByRole('heading', { name: 'Exams', exact: true })
  ).toBeVisible()
  // The demo has three exams in every term; every class adds up to 100%.
  await expect(page.getByRole('heading', { name: 'CAT 1' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'End of term' })).toBeVisible()
  await expect(page.getByText(/^Grade 1: 100%$/)).toBeVisible()
  await expect(page.getByRole('button', { name: 'Add exam' })).toBeVisible()
  await fitsScreen(page)

  await page.getByRole('button', { name: 'Subjects' }).first().click()
  const dialog = page.getByRole('dialog')
  await expect(dialog.getByText('Mathematics').first()).toBeVisible()
  await page.keyboard.press('Escape')

  await page.getByRole('tab', { name: 'Grading' }).click()
  await expect(
    page.getByRole('heading', { name: /Standard \(A–E\)/ })
  ).toBeVisible()
  await expect(
    page.getByRole('heading', { name: /Words \(KG\)/ })
  ).toBeVisible()
  await fitsScreen(page)

  await page.getByRole('tab', { name: 'Setup' }).click()
  await expect(page.getByText('Total: 100% (must be 100%)')).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Pass rules' })).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('a teacher sees the exams but cannot change them', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.teacher1')
  await go(page, '/exams')
  await page.getByRole('tab', { name: 'Exams', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'CAT 1' })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Add exam' })).toHaveCount(0)
  await expect(
    page.getByRole('button', {
      name: /^(Change|Delete) (CAT|End of term|Term review)/,
    })
  ).toHaveCount(0)
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('the exams office corrects a mark, and the results show grades and positions', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await go(page, '/exams')
  await page.getByRole('tab', { name: 'Enter marks' }).click()
  // CAT 1 is closed: the office can still correct it.
  await page.getByRole('combobox', { name: 'Exam' }).click()
  await page.getByRole('option', { name: 'CAT 1 · Closed' }).click()
  await page.getByRole('button', { name: /^Mathematics Grade 1 A/ }).click()
  await expect(
    page.getByRole('heading', { name: 'Mathematics · Grade 1 A' })
  ).toBeVisible()
  await fitsScreen(page)

  const first = page.getByRole('textbox', { name: /^Mark for / }).first()
  const next = (await first.inputValue()) === '40' ? '41' : '40'
  await first.fill(next)
  await page.getByRole('button', { name: 'Save marks' }).click()
  await expect(page.getByText('Marks saved.')).toBeVisible()
  await page.reload()
  await page.getByRole('tab', { name: 'Enter marks' }).click()
  await page.getByRole('combobox', { name: 'Exam' }).click()
  await page.getByRole('option', { name: 'CAT 1 · Closed' }).click()
  await page.getByRole('button', { name: /^Mathematics Grade 1 A/ }).click()
  await expect(
    page.getByRole('textbox', { name: /^Mark for / }).first()
  ).toHaveValue(next)

  await page.getByRole('tab', { name: 'Results' }).click()
  await page.getByRole('combobox', { name: 'Class' }).click()
  await page.getByRole('option', { name: 'Grade 1 A' }).click()
  const table = page.getByRole('table', { name: /^Results of / })
  await expect(table.getByText(/^1 of \d+$/).first()).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('a teacher starts on her marks', async ({ page, consoleErrors }) => {
  await signIn(page, 'demo.teacher1')
  await go(page, '/exams')
  await expect(page.getByRole('tab', { name: 'Enter marks' })).toHaveAttribute(
    'aria-selected',
    'true'
  )
  await expect(
    page
      .getByText(/ entered$/)
      .first()
      .or(page.getByText('No exams are open for marks in this term.'))
  ).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('the office sees the exam timetable, admit cards and mark changes', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await go(page, '/exams')
  await page.getByRole('tab', { name: 'Exams', exact: true }).click()
  await page.getByRole('button', { name: 'Subjects' }).first().click()
  const subjects = page.getByRole('dialog')
  await expect(
    subjects.getByRole('button', { name: 'Save' }).first()
  ).toBeVisible()
  await page.keyboard.press('Escape')

  await page.getByRole('button', { name: 'Admit cards' }).first().click()
  const cards = page.getByRole('dialog')
  await expect(cards.getByText('Admit card · CAT 1').first()).toBeVisible()
  await expect(
    cards.getByRole('cell', { name: '08:00–09:30' }).first()
  ).toBeVisible()
  await fitsScreen(page)
  await page.keyboard.press('Escape')

  await page.getByRole('tab', { name: 'Mark changes' }).click()
  await expect(page.getByText('No mark changes here.')).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})
