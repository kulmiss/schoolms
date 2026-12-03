import type { Page } from '@playwright/test'
import { expect, fitsScreen, go, signIn, test } from './fixtures'

/** On /portal: chooses the demo parent's older child (the one with behaviour records and results). */
async function pickOlderChild(
  page: Page
): Promise<{ id: string; name: string }> {
  const headers = {
    Accept: 'application/json',
    Referer: `${new URL(page.url()).origin}/`,
  }
  const home = (await (
    await page.request.get('/api/v1/portal', { headers })
  ).json()) as { children: { id: string; name: string }[] }
  let older = home.children[0]
  for (const c of home.children) {
    const b = (await (
      await page.request.get(`/api/v1/behaviour/portal/${c.id}`, { headers })
    ).json()) as { data: unknown[] }
    if (b.data.length > 0) older = c
  }
  if (!older) throw new Error('The demo parent has no child.')
  await page.getByRole('button', { name: older.name }).click()
  return older
}

// Phase 6: notices, messages, portals, homework, quizzes, behaviour and surveys on the demo school.
// Several browsers share one demo database, so tests that change data accept "already done".

test('portal: the demo parent sees both children, cards and the detail pages', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.parent')
  await go(page, '/portal')
  await expect(page.getByRole('heading', { name: 'My children' })).toBeVisible()
  await fitsScreen(page)

  const older = await pickOlderChild(page)

  // Homework, quizzes and behaviour cards link to their pages.
  for (const card of ['Homework', 'Quizzes', 'Behaviour']) {
    await page
      .getByRole('region', { name: card })
      .getByRole('link', { name: 'See more' })
      .click()
    await expect(page.getByRole('heading', { name: card })).toBeVisible()
    await fitsScreen(page)
    await page.goBack()
    await page.getByRole('button', { name: older.name }).click()
  }
  await go(page, `/portal/behaviour/${older.id}`)
  await expect(page.getByText('Helping others')).toBeVisible()
  await expect(page.getByText('Late to class')).toHaveCount(0)
  expect(consoleErrors).toEqual([])
})

test('portal: results show the average chart', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.parent')
  await go(page, '/portal')
  await pickOlderChild(page)
  await page
    .getByRole('region', { name: 'Results' })
    .getByRole('link', { name: 'See more' })
    .click()
  await expect(page.getByRole('heading', { name: 'Results' })).toBeVisible()
  // The chart needs two published exams this year; early in the school year there may be fewer.
  const exams = await page
    .getByRole('region', { name: /^(CAT|End of term)/ })
    .count()
  if (exams >= 2) {
    await expect(
      page.getByRole('img', { name: 'Average, exam by exam' })
    ).toBeVisible()
  }
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('surveys: the parent answers the lunch survey once', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.parent')
  await go(page, '/portal/surveys')
  await expect(page.getByText('School lunch')).toBeVisible()
  const answer = page.getByRole('link', { name: 'Answer' })
  if (await answer.count()) {
    await answer.click()
    await page.getByRole('radio', { name: 'Some days' }).click()
    await page.getByRole('radio', { name: '4 of 5' }).click()
    await fitsScreen(page)
    await page.getByRole('button', { name: 'Send my answers' }).click()
  } else {
    await page.getByText('School lunch').click()
  }
  await go(page, '/portal/surveys')
  await expect(page.getByText('Answered — thank you')).toBeVisible()
  expect(consoleErrors).toEqual([])
})

test('quizzes: the student takes the open quiz', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.student')
  await go(page, '/portal/me')
  await page
    .getByRole('region', { name: 'Quizzes' })
    .getByRole('link', { name: 'See more' })
    .click()
  await expect(page.getByText('Quick number check')).toBeVisible()
  await fitsScreen(page)

  const start = page.getByRole('button', { name: /^(Start|Continue)$/ })
  if (await start.count()) {
    await start.click()
    await expect(page.getByText(/^Time left:/)).toBeVisible()
    await page
      .getByRole('radiogroup', { name: '7 × 8 = ?' })
      .getByRole('radio', { name: '56' })
      .click()
    await page.getByRole('textbox', { name: 'Half of 15?' }).fill('7,5')
    await fitsScreen(page)
    await page.getByRole('button', { name: 'Hand in' }).click()
    await page
      .getByRole('alertdialog')
      .getByRole('button', { name: 'Hand in' })
      .click()
    await expect(page.getByText(/^Score: \d+ \/ 6$/)).toBeVisible()
    await expect(
      page.getByText('The right answers show after the quiz closes.')
    ).toBeVisible()
  } else {
    await expect(page.getByText(/^Try 1: \d+ \/ 6$/)).toBeVisible()
  }
  expect(consoleErrors).toEqual([])
})

test('staff: homework, quizzes, behaviour, notices, messages and surveys open', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.principal')
  for (const [path, heading] of [
    ['/homework', 'Homework'],
    ['/quizzes', 'Quizzes'],
    ['/behaviour', 'Behaviour'],
    ['/notices', 'Notices'],
    ['/messages', 'Messages'],
    ['/surveys', 'Surveys'],
  ] as const) {
    await go(page, path)
    await expect(
      page.getByRole('heading', { name: heading, exact: true })
    ).toBeVisible()
    await fitsScreen(page)
  }

  // The new-quiz and new-record forms fit a phone too.
  await go(page, '/quizzes')
  await page.getByRole('button', { name: 'New quiz' }).click()
  await expect(page.getByRole('dialog')).toBeVisible()
  await fitsScreen(page)
  await page.keyboard.press('Escape')
  await go(page, '/behaviour')
  await page.getByRole('button', { name: 'New record' }).click()
  await expect(page.getByRole('dialog')).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('staff: a teacher may not open surveys', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.teacher1')
  const res = await page.request.get('/api/v1/surveys', {
    headers: {
      Accept: 'application/json',
      Referer: `${new URL(page.url()).origin}/`,
    },
  })
  expect(res.status()).toBe(403)
  expect(consoleErrors).toEqual([])
})
