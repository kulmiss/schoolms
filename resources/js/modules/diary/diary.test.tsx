import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'

type Call = { path: string; method: string; body: unknown }

const LESSON = '01cccccccccccccccccccccccc'

function server(
  permissions: string[],
  modules = ['diary', 'attendance', 'exams']
) {
  const who = me()
  const person = {
    ...who,
    modules: [...modules, 'notifications'],
    access: { ...who.access, is_owner: false, permissions },
  }
  const calls: Call[] = []
  let visible = false
  mockApi((path, init) => {
    const method = init.method ?? 'GET'
    const body = init.body ? (JSON.parse(String(init.body)) as unknown) : null
    calls.push({ path, method, body })
    if (path === '/auth/session') return { status: 200, body: { me: person } }
    if (path === '/notifications/unread')
      return { status: 200, body: { unread: 0 } }
    if (path === '/notifications/preferences')
      return {
        status: 200,
        body: { school_channels: ['app'], push_key: '', data: [] },
      }
    if (path === '/diary/options')
      return {
        status: 200,
        body: {
          manages: permissions.includes('diary.manage'),
          sections: [
            {
              id: 'a',
              name: 'Grade 7 A',
              subjects: [{ id: 'm', name: 'Mathematics' }],
            },
          ],
        },
      }
    if (path.startsWith('/diary?page='))
      return {
        status: 200,
        body: {
          more: false,
          data: [
            {
              id: 'e1',
              on_date: '2026-10-20',
              subject: 'Mathematics',
              lesson: 'P2 08:40–09:20',
              taught: 'Fractions',
              section: 'Grade 7 A',
              by: 'Tom Teacher',
              can_change: true,
            },
          ],
        },
      }
    if (path === '/diary' && method === 'POST')
      return { status: 201, body: { id: 'e2' } }
    if (path === '/diary/visibility' && method === 'PUT') {
      visible = (body as { classes: string[] }).classes.includes('c7')
      return {
        status: 200,
        body: { data: [{ id: 'c7', name: 'Grade 7', visible }] },
      }
    }
    if (path === '/diary/visibility')
      return {
        status: 200,
        body: { data: [{ id: 'c7', name: 'Grade 7', visible }] },
      }
    if (path === '/diary/portal/amina')
      return {
        status: 200,
        body: {
          shown: true,
          data: [
            {
              id: 'e1',
              on_date: '2026-10-20',
              subject: 'Mathematics',
              lesson: null,
              taught: 'Fractions',
            },
          ],
        },
      }
    if (path === '/attendance/today')
      return {
        status: 200,
        body: {
          date: '2026-10-21',
          mode: 'daily',
          closed: null,
          holiday: null,
          classes: [],
          lessons: [
            {
              id: LESSON,
              starts_at: '08:40',
              ends_at: '09:20',
              period: 'P2',
              subject: 'Mathematics',
              section: { id: 'a', label: 'Grade 7 A' },
              state: 'own',
              covered_by: null,
              attendance: false,
              taken: null,
            },
          ],
        },
      }
    return { status: 200, body: { ok: true } }
  })
  return calls
}

beforeEach(() => {
  vi.setSystemTime(new Date('2026-10-21T09:00:00Z'))
})

describe('class diary', () => {
  it('goes from Today to the diary of the lesson and saves it', async () => {
    const calls = server([
      'diary.write',
      'exams.enter',
      'attendance.view',
      'attendance.take',
      'timetable.view',
    ])
    renderApp('/today')
    await userEvent.click(await screen.findByRole('link', { name: 'Diary' }))
    expect(await screen.findByText("From today's lesson")).toBeVisible()
    await userEvent.type(
      screen.getByLabelText('What was taught'),
      'Fractions: halves'
    )
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/diary' && c.method === 'POST')?.body
      ).toEqual({
        lesson: LESSON,
        section: null,
        subject: null,
        on_date: '2026-10-21',
        taught: 'Fractions: halves',
      })
    )
    expect(screen.getByRole('list', { name: 'Class diary' })).toHaveTextContent(
      'Fractions'
    )
  })

  it('hides the diary link when the module is off', async () => {
    server(
      ['diary.write', 'attendance.view', 'attendance.take', 'timetable.view'],
      ['attendance', 'timetable']
    )
    renderApp('/today')
    expect(await screen.findByText(/Mathematics · Grade 7 A/)).toBeVisible()
    expect(screen.queryByRole('link', { name: 'Diary' })).toBeNull()
  })

  it('writes for a chosen class without a lesson', async () => {
    const calls = server(['diary.write'])
    renderApp('/diary')
    const form = await screen.findByRole('form', { name: 'Write' })
    await userEvent.click(within(form).getByRole('button', { name: 'Save' }))
    expect(within(form).getByRole('alert')).toHaveTextContent(
      'Choose the class and write what was taught.'
    )
    await userEvent.click(within(form).getByRole('combobox', { name: 'Class' }))
    await userEvent.click(
      await screen.findByRole('option', { name: 'Grade 7 A' })
    )
    await userEvent.click(
      within(form).getByRole('combobox', { name: 'Subject' })
    )
    await userEvent.click(
      await screen.findByRole('option', { name: 'Mathematics' })
    )
    await userEvent.type(
      within(form).getByLabelText('What was taught'),
      'Decimals'
    )
    await userEvent.click(within(form).getByRole('button', { name: 'Save' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/diary' && c.method === 'POST')?.body
      ).toEqual({
        lesson: null,
        section: 'a',
        subject: 'm',
        on_date: '2026-10-21',
        taught: 'Decimals',
      })
    )
  })

  it('lets leaders choose which classes families see, and families read it', async () => {
    const calls = server(['diary.write', 'diary.manage', 'portal.view'])
    renderApp('/diary')
    await userEvent.click(
      await screen.findByRole('tab', { name: 'What families see' })
    )
    await userEvent.click(
      await screen.findByRole('checkbox', { name: 'Grade 7' })
    )
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/diary/visibility' && c.method === 'PUT')
          ?.body
      ).toEqual({ classes: ['c7'] })
    )
  })

  it('shows the family page', async () => {
    server(['portal.view'], ['diary', 'portal'])
    renderApp('/portal/diary/amina')
    const list = await screen.findByRole('list', { name: 'Class diary' })
    expect(within(list).getByText('Fractions')).toBeVisible()
  })
})
