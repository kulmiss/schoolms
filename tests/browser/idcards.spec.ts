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

test('ID cards: the office picks a class and gets a real card PDF', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await go(page, '/id-cards')
  await expect(page.getByRole('heading', { name: 'ID cards' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Card design' })).toBeVisible()

  await page.getByRole('combobox', { name: 'Cards for' }).click()
  await expect(page.getByRole('option', { name: 'Staff' })).toBeVisible()
  await page.getByRole('option').nth(1).click()
  await expect(
    page.getByRole('button', { name: /^Print \d+ cards?$/ })
  ).toBeEnabled()
  await fitsScreen(page)

  // The PDF itself, with the page's sign-in (the Referer marks it as the app's own request).
  const setup = (await (
    await page.request.get('/api/v1/idcards/setup', {
      headers: {
        Accept: 'application/json',
        Referer: `${new URL(page.url()).origin}/`,
      },
    })
  ).json()) as { sections: { id: string }[] }
  const res = await page.request.get(
    `/api/v1/idcards/pdf?section=${setup.sections[0]!.id}&layout=A4`,
    { headers: { Referer: `${new URL(page.url()).origin}/` } }
  )
  expect(res.status()).toBe(200)
  expect(res.headers()['content-type']).toBe('application/pdf')
  expect((await res.body()).subarray(0, 4).toString()).toBe('%PDF')
  expect(consoleErrors).toEqual([])
})

test('ID cards: teachers cannot open the page', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.teacher1')
  const res = await page.request.get('/api/v1/idcards/setup', {
    headers: {
      Accept: 'application/json',
      Referer: `${new URL(page.url()).origin}/`,
    },
  })
  expect(res.status()).toBe(403)
  expect(consoleErrors).toEqual([])
})
