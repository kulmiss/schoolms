import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'

const periods = [
  {
    id: 'p1',
    name: 'P1',
    starts_at: '08:00',
    ends_at: '08:40',
    is_break: false,
  },
  {
    id: 'br',
    name: 'Break',
    starts_at: '08:40',
    ends_at: '09:00',
    is_break: true,
  },
  {
    id: 'p2',
    name: 'P2',
    starts_at: '09:00',
    ends_at: '09:40',
    is_break: false,
  },
]

const week = {
  year: { id: 'y1', name: '2026/2027' },
  days: [
    { weekday: 1, schedule: 'b1' },
    { weekday: 2, schedule: 'b1' },
  ],
  schedules: [{ id: 'b1', name: 'Normal day', periods }],
  section: { id: 's1', name: 'Grade 1 A' },
  entries: [
    {
      id: 'e1',
      weekday: 1,
      period: { id: 'p1', name: 'P1', starts_at: '08:00', ends_at: '08:40' },
      section: { id: 's1', name: 'Grade 1 A' },
      subject: { id: 'math', name: 'Mathematics', code: 'MATH' },
      teacher: { id: 't1', name: 'Tigist' },
      warnings: ['Tigist is not assigned to teach this class.'],
    },
  ],
  subjects: [
    {
      id: 'math',
      name: 'Mathematics',
      is_elective: false,
      per_week: 5,
      planned: 1,
    },
    {
      id: 'eng',
      name: 'English',
      is_elective: false,
      per_week: null,
      planned: 0,
    },
  ],
  teachers: [{ id: 't1', name: 'Tigist', assigned: true }],
}

type Call = { path: string; method: string; body: Record<string, unknown> }

function person(permissions: string[]) {
  const base = me()
  return {
    ...base,
    modules: ['academic', 'timetable'],
    access: { ...base.access, is_owner: false, permissions },
  }
}

function api(
  p: unknown,
  extra: (c: Call) => { status: number; body: unknown } | null = () => null
) {
  const calls: Call[] = []
  mockApi((path, init) => {
    const call = {
      path,
      method: init.method ?? 'GET',
      body: init.body
        ? (JSON.parse(String(init.body)) as Record<string, unknown>)
        : {},
    }
    calls.push(call)
    const answer = extra(call)
    if (answer) return answer
    if (path === '/auth/session') return { status: 200, body: { me: p } }
    if (path === '/academic/classes')
      return {
        status: 200,
        body: {
          data: [
            { id: 'c1', name: 'Grade 1', sections: [{ id: 's1', name: 'A' }] },
          ],
        },
      }
    if (path === '/timetable/sections/s1') return { status: 200, body: week }
    if (path === '/timetable/teachers/me')
      return {
        status: 200,
        body: { ...week, teacher: { id: 't1', name: 'Tigist' } },
      }
    if (path === '/timetable/teachers')
      return {
        status: 200,
        body: { data: [{ id: 't1', name: 'Tigist', assigned: false }] },
      }
    return { status: 200, body: { data: [] } }
  })
  return calls
}

describe('timetable', () => {
  it('is not there on plans or for people without it', async () => {
    api(person([]))
    renderApp('/timetable')
    expect(await screen.findByText('Page not found')).toBeInTheDocument()
  })

  it('shows a section week with breaks, progress and warnings', async () => {
    api(person(['timetable.view', 'timetable.manage', 'academic.view']))
    renderApp('/timetable')
    expect((await screen.findAllByText('Mathematics')).length).toBeGreaterThan(
      0
    )
    expect(screen.getByText('Mathematics: 1/5')).toBeInTheDocument()
    expect(
      screen.getAllByRole('img', {
        name: 'Tigist is not assigned to teach this class.',
      }).length
    ).toBeGreaterThan(0)
    expect(screen.getAllByText(/Break · 08:40–09:00/).length).toBeGreaterThan(0)
  })

  it('adds a lesson and shows a clash under the right field', async () => {
    const user = userEvent.setup()
    const calls = api(
      person(['timetable.view', 'timetable.manage', 'academic.view']),
      (c) =>
        c.method === 'POST' && c.path === '/timetable/entries'
          ? c.body.teacher === 't1'
            ? {
                status: 422,
                body: {
                  message: 'Clash',
                  errors: {
                    teacher: ['Tigist already teaches Grade 2 A at this time.'],
                  },
                },
              }
            : { status: 201, body: { id: 'e2', warnings: [] } }
          : null
    )
    renderApp('/timetable')
    const addButtons = await screen.findAllByRole('button', {
      name: /Add a lesson on Tuesday, P2/,
    })
    await user.click(addButtons[0]!)

    const dialog = await screen.findByRole('dialog')
    await user.click(within(dialog).getByRole('combobox', { name: 'Subject' }))
    await user.click(await screen.findByRole('option', { name: /English/ }))
    await user.click(within(dialog).getByRole('combobox', { name: 'Teacher' }))
    await user.click(await screen.findByRole('option', { name: /Tigist/ }))
    await user.click(within(dialog).getByRole('button', { name: 'Save' }))
    expect(
      await within(dialog).findByText(
        'Tigist already teaches Grade 2 A at this time.'
      )
    ).toBeInTheDocument()

    await user.click(within(dialog).getByRole('combobox', { name: 'Teacher' }))
    await user.click(
      await screen.findByRole('option', { name: 'No teacher yet' })
    )
    await user.click(within(dialog).getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())

    const sent = calls.filter(
      (c) => c.method === 'POST' && c.path === '/timetable/entries'
    )
    expect(sent.at(-1)?.body).toEqual({
      weekday: 2,
      period: 'p2',
      subject: 'eng',
      teacher: null,
      section: 's1',
    })
  })

  it('teachers see their own week without editing', async () => {
    const user = userEvent.setup()
    api(person(['timetable.view']))
    renderApp('/timetable')
    await user.click(await screen.findByRole('tab', { name: 'My week' }))
    expect((await screen.findAllByText('Grade 1 A')).length).toBeGreaterThan(0)
    expect(screen.queryByRole('button', { name: /Add a lesson/ })).toBeNull()
  })
})
