import { type Page } from '@playwright/test'
import { expect, go, settle, signIn, test } from './fixtures'

type Sheet = {
  closed: string | null
  locked: string | null
  statuses: { id: string; key: string | null; name: string }[]
  students: { id: string; name: string; mark: { status: string } | null }[]
}

/** Asks the app's own API with the page's sign-in (same cookies, same school). */
async function api<T>(page: Page, path: string): Promise<T> {
  // The Referer makes the server treat this like a request from the app itself.
  const origin = new URL(page.url()).origin
  const res = await page.request.get(`/api/v1${path}`, {
    headers: { Accept: 'application/json', Referer: `${origin}/` },
  })
  expect(res.ok(), `${path}: ${res.status()}`).toBe(true)
  return (await res.json()) as T
}

/** The page never scrolls sideways (phones and tablets included). */
async function fitsScreen(page: Page) {
  await settle(page)
  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth - window.innerWidth
  )
  expect(overflow, 'page wider than the screen').toBeLessThanOrEqual(1)
}

async function sectionId(page: Page, label: string): Promise<string> {
  const { data } = await api<{ data: { id: string; label: string }[] }>(
    page,
    '/attendance/sections'
  )
  const found = data.find((s) => s.label === label)
  expect(found, `class ${label}`).toBeTruthy()
  return found!.id
}

/** The last school day before today (the demo has attendance on every one of them). */
async function lastSchoolDay(page: Page, section: string): Promise<string> {
  const { date: today } = await api<{ date: string }>(page, '/attendance/today')
  const day = new Date(`${today}T12:00:00Z`)
  for (let i = 0; i < 20; i++) {
    day.setUTCDate(day.getUTCDate() - 1)
    const date = day.toISOString().slice(0, 10)
    const sheet = await api<Sheet>(
      page,
      `/attendance/sheet?section=${section}&date=${date}`
    )
    if (sheet.closed === null && sheet.locked === null) return date
  }
  throw new Error('No school day in the last 20 days.')
}

/** The first student's row on the list, and a mark that is different from the saved one. */
async function firstStudentAndOtherMark(page: Page, path: string) {
  const sheet = await api<Sheet>(page, path)
  const student = sheet.students[0]!
  const absent = sheet.statuses.find((s) => s.key === 'absent')!
  const present = sheet.statuses.find((s) => s.key === 'present')!
  const next = student.mark?.status === absent.id ? present : absent
  return { student, next }
}

function markButton(page: Page, student: string, mark: string) {
  return page
    .getByRole('radiogroup', { name: `Mark for ${student}` })
    .getByRole('radio', { name: mark, exact: true })
}

test('a class teacher takes today’s attendance from the Today page', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.teacher1')
  const today = await api<{ closed: string | null }>(page, '/attendance/today')
  await go(page, '/today')
  await expect(
    page.getByRole('heading', { name: 'Today', exact: true })
  ).toBeVisible()

  if (today.closed !== null) {
    // Weekend or holiday: the page says so and offers nothing to take.
    await expect(
      page.getByText(/closed today|Holiday:|not in a school year/)
    ).toBeVisible()
    await fitsScreen(page)
    return
  }

  await expect(page.getByText('Attendance to take')).toBeVisible()
  await fitsScreen(page)
  await page
    .getByRole('link', { name: /^(Take attendance|See or change)$/ })
    .first()
    .click()
  await expect(page).toHaveURL(/\/attendance\?/)
  const url = new URL(page.url())
  const path = `/attendance/sheet?section=${url.searchParams.get('section')}&date=${url.searchParams.get('date')}`
  const { student, next } = await firstStudentAndOtherMark(page, path)

  await markButton(page, student.name, next.name).click()
  await expect(markButton(page, student.name, next.name)).toBeChecked()
  await fitsScreen(page)
  await page.getByRole('button', { name: 'Save attendance' }).click()
  await expect(page.getByText('Attendance saved.')).toBeVisible()

  // Still there after a reload: it was saved by the school, not just on screen.
  await page.reload()
  await expect(markButton(page, student.name, next.name)).toBeChecked()
  expect(consoleErrors).toEqual([])
})

test('the office changes an earlier day, and the change stays', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  const section = await sectionId(page, 'Grade 1 A')
  const date = await lastSchoolDay(page, section)
  const { student, next } = await firstStudentAndOtherMark(
    page,
    `/attendance/sheet?section=${section}&date=${date}`
  )

  await go(page, `/attendance?section=${section}&date=${date}`)
  await expect(page.getByText(/^Saved /)).toBeVisible()
  await markButton(page, student.name, next.name).click()
  await page.getByRole('button', { name: 'Save attendance' }).click()
  await expect(page.getByText('Attendance saved.')).toBeVisible()

  await page.reload()
  await expect(markButton(page, student.name, next.name)).toBeChecked()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})

test('with no internet the list is kept on the phone and sent later', async ({
  page,
  context,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  const section = await sectionId(page, 'Grade 1 A')
  const date = await lastSchoolDay(page, section)
  const path = `/attendance/sheet?section=${section}&date=${date}`
  const { student, next } = await firstStudentAndOtherMark(page, path)
  await go(page, `/attendance?section=${section}&date=${date}`)
  await expect(page.getByText(/^Saved /)).toBeVisible()

  await context.setOffline(true)
  await markButton(page, student.name, next.name).click()
  await page.getByRole('button', { name: 'Save attendance' }).click()
  await expect(
    page.getByText(
      'No internet. Saved on this phone; it will be sent when you are online.'
    )
  ).toBeVisible()
  await expect(
    page.getByText('1 list is waiting to be sent.').first()
  ).toBeVisible()

  // Back online: the phone sends the list by itself.
  await context.setOffline(false)
  await expect(page.getByText('1 list is waiting to be sent.')).toHaveCount(0, {
    timeout: 15_000,
  })
  const saved = await api<Sheet>(page, path)
  expect(saved.students.find((s) => s.id === student.id)?.mark?.status).toBe(
    next.id
  )

  // The browser itself reports the failed requests while offline; nothing else may appear.
  const unexpected = consoleErrors.filter(
    (e) =>
      !/ERR_INTERNET_DISCONNECTED|Failed to fetch|NetworkError|Load failed|network connection was lost|internet connection appears to be offline|Failed to load resource/i.test(
        e
      )
  )
  expect(unexpected).toEqual([])
  consoleErrors.splice(0)
})

test('the gate kiosk marks a student present from a card code', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  const section = await sectionId(page, 'Grade 2 A')
  const { data } = await api<{ data: { name: string; qr: string }[] }>(
    page,
    `/attendance/cards?section=${section}`
  )
  const card = data[0]!
  const today = await api<{ closed: string | null }>(page, '/attendance/today')
  await go(page, '/attendance/kiosk')
  await expect(page.getByText('Ready to scan')).toBeVisible()
  await fitsScreen(page)

  // A USB card reader types the code and presses Enter.
  await page.getByLabel('Card code (for a card reader)').fill(card.qr)
  await page.getByLabel('Card code (for a card reader)').press('Enter')

  const result = page.getByRole('status').filter({ hasText: /\S/ }).first()
  if (today.closed !== null) {
    await expect(result).toContainText('The school is closed today.')
  } else {
    await expect(result).toContainText(card.name)
    await expect(result).toContainText(/Present|Late|Already here today/)
  }
  expect(consoleErrors).toEqual([])
})

test('reports show the class month and a student’s year', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await go(page, '/attendance')
  await page.getByRole('tab', { name: 'Reports' }).click()
  await expect(page.getByRole('heading', { name: 'Class month' })).toBeVisible()
  // Last month is complete in the demo: every cell has a mark.
  await page.getByRole('button', { name: 'Previous month' }).click()
  await expect(page.getByRole('img', { name: 'Present' }).first()).toBeVisible()
  await expect(
    page.getByRole('heading', { name: 'The school today' })
  ).toBeVisible()
  await fitsScreen(page)

  // A student's own tab: the rate and the days missed.
  const section = await sectionId(page, 'Grade 1 A')
  const date = await lastSchoolDay(page, section)
  const sheet = await api<Sheet>(
    page,
    `/attendance/sheet?section=${section}&date=${date}`
  )
  await go(page, `/students/${sheet.students[0]!.id}`)
  await page.getByRole('tab', { name: 'Attendance' }).click()
  await expect(
    page.getByText(/^\d+(\.\d)?% attendance · \d+ present/).first()
  ).toBeVisible()
  await expect(
    page.getByRole('heading', { name: 'Days not present' })
  ).toBeVisible()
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})
