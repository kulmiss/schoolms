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
